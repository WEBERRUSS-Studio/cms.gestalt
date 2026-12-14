<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - API Token Manager
 *
 * Creates, validates, rotates, and revokes stateless API tokens.
 *
 * Storage: JSON file (default: CONTENT_DIR/api_tokens.json), mode 0600.
 * Tokens are stored as ARGON2ID hashes — the plaintext exists only at
 * creation/rotation time and is returned to the caller exactly once.
 *
 * The manager is deliberately decoupled from Auth: it never calls back
 * into the Auth class (Auth::apiToken() validates through this class).
 * Events are dispatched via the Events system (API_TOKEN_* hooks).
 */
class ApiTokenManager
{
    /** Storage format version */
    private const STORAGE_VERSION = 1;

    /** Minimum seconds between last_used_at writes (throttle) */
    private const TOUCH_THROTTLE = 3600;

    /** Maximum token name length */
    private const MAX_NAME_LENGTH = 128;

    /**
     * Explicit storage path override (null = default resolution).
     * Public so tests can point the manager at a temp file.
     */
    private static ?string $storagePath = null;

    /**
     * Set or reset the storage path override.
     */
    public static function setStoragePath(?string $path): void
    {
        self::$storagePath = $path;
    }

    /**
     * Resolve the storage file path.
     *
     * Order: explicit override (setStoragePath) → CONTENT_DIR → BASE_PATH.
     */
    private static function storagePath(): string
    {
        if (self::$storagePath !== null) {
            return self::$storagePath;
        }
        $base = defined('CONTENT_DIR')
            ? CONTENT_DIR
            : (defined('BASE_PATH') ? BASE_PATH . '/content' : __DIR__ . '/../../content');
        return $base . '/api_tokens.json';
    }

    /**
     * Create a new API token.
     *
     * @param string $name Token name (1-128 chars, for display only; no < > " '
     *                     or control characters — see assertValidName())
     * @param string[] $permissions Permission names, or ['*'] for all
     * @param int|null $expiresInDays Expiry in days; null/0 = never expires
     * @param string $userId Username the token is bound to
     * @param int|null $expiresAt Exact expiry instant (unix ts) — the panel's
     *                     date convention; > 0 wins over the day count and
     *                     must lie in the future. MCP-06: a day-count
     *                     conversion would let the token outlive the date
     *                     the admin chose.
     * @return array{token: ApiToken, plaintext: string} The stored token
     *             (with hash) and the one-time plaintext secret.
     * @throws \InvalidArgumentException On invalid name/permissions/expiry/user
     */
    public static function create(
        string $name,
        array $permissions = ['*'],
        ?int $expiresInDays = null,
        string $userId = '',
        ?int $expiresAt = null
    ): array {
        $name = trim($name);
        self::assertValidName($name);
        self::assertValidUserId($userId);
        $permissions = ApiTokenScope::normalize($permissions);

        if ($expiresInDays !== null && $expiresInDays < 0) {
            throw new \InvalidArgumentException(
                'Token expiry must be zero, null, or a positive number of days.'
            );
        }

        $now = time();
        if ($expiresAt !== null && $expiresAt > 0) {
            // The exact instant is the deliberate choice (MCP-06): a token
            // born expired is dead weight, so the future is the rule.
            if ($expiresAt <= $now) {
                throw new \InvalidArgumentException(
                    'Token expiry must be in the future.'
                );
            }
            $resolvedExpiresAt = $expiresAt;
        } else {
            $resolvedExpiresAt = ($expiresInDays ?? 0) > 0 ? $now + ($expiresInDays * 86400) : 0;
        }
        ApiTokenScope::assertExpiryForRequiredNamespace($permissions, $resolvedExpiresAt);

        $plaintext = bin2hex(random_bytes(32));

        $data = [
            'id' => uniqid('tok_', true),
            'name' => $name,
            'token' => Auth::hash($plaintext),
            'lookup' => self::lookupIndex($plaintext),
            'user_id' => $userId,
            'permissions' => $permissions,
            'expires_at' => $resolvedExpiresAt,
            'last_used_at' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $tokens = self::load();
        $tokens[$data['id']] = $data;
        self::save($tokens);

        $apiToken = new ApiToken($data);
        Events::dispatch(HookNames::API_TOKEN_CREATED, $apiToken);

        return ['token' => $apiToken, 'plaintext' => $plaintext];
    }

    /** The record a rotation writes: the new credential over the kept fields. */
    private static function rotatedRecord(
        array $old,
        string $tokenId,
        array $newPermissions,
        int $newExpiresAt,
        string $plaintext,
        int $now
    ): array {
        return [
            'name' => $old['name'],
            'token' => Auth::hash($plaintext),
            'lookup' => self::lookupIndex($plaintext),
            'user_id' => $old['user_id'],
            'permissions' => $newPermissions,
            'expires_at' => $newExpiresAt,
            'last_used_at' => 0,
            'created_at' => $old['created_at'] ?? $now,
            'updated_at' => $now,
        ] + ['id' => $tokenId];
    }

    /**
     * Validate a plaintext token.
     *
     * @return ApiToken|null The token, or null if unknown/expired.
     *             last_used_at is refreshed (throttled: at most one
     *             file write per hour).
     */
    public static function validate(string $token): ?ApiToken
    {
        if ($token === '') {
            return null;
        }

        $tokens = self::load();
        // One hash of the presented secret, then only the records that index can
        // possibly match reach password_verify(). Before this, every stored token
        // was verified per request — unauthenticated, and charged to the server
        // (audit 2026-11-28, finding 4).
        $index = self::lookupIndex($token);
        $dirty = false;

        foreach ($tokens as $id => $data) {
            if (!self::isCandidate($data, $index)) {
                continue;
            }
            if (!password_verify($token, (string) $data['token'])) {
                continue;
            }

            $apiToken = new ApiToken($data);
            if ($apiToken->isExpired()) {
                return null;
            }

            // Refresh usage timestamp (throttled)
            $apiToken->touch();
            if ($data['last_used_at'] < $apiToken->getLastUsedAt() - self::TOUCH_THROTTLE) {
                $tokens[$id] = [
                    'last_used_at' => $apiToken->getLastUsedAt(),
                    'updated_at' => $apiToken->getUpdatedAt(),
                ] + $data;
                $dirty = true;
            }

            if ($dirty) {
                self::save($tokens);
            }

            return $apiToken;
        }

        return null;
    }

    /**
     * Fast filter value for a plaintext token.
     *
     * Not a credential and not a replacement for the Argon2id hash — the hash
     * still decides whether a token is valid. This is a lookup index over a
     * 256-bit random secret: finding a token from its index would mean guessing
     * the secret itself (2^128), which is a harder problem than the offline
     * attack the stored hash already resists. Unlike the login path there is no
     * cost parity to preserve here either — an "unknown token" answer reveals
     * nothing an attacker could enumerate, because the secret is random.
     */
    private static function lookupIndex(string $plaintext): string
    {
        return hash('sha256', $plaintext);
    }

    /**
     * Whether a stored record can still be the presented token.
     *
     * An indexed record only ever matches its own index. A record written before
     * the index existed has no lookup value and stays reachable through the old
     * path — dropping it silently would revoke a customer's working tokens.
     *
     * @param array<string,mixed> $data
     */
    private static function isCandidate(array $data, string $index): bool
    {
        if (!is_string($data['token'] ?? null)) {
            return false;
        }

        $lookup = $data['lookup'] ?? null;
        if (is_string($lookup) && $lookup !== '') {
            return hash_equals($lookup, $index);
        }

        return true;
    }

    /**
     * The stored ids a plaintext token may need a verification for.
     *
     * @internal testable seam for the lookup index — this is the assertion that
     *             the sweep is gone, without timing the Argon2 cost of a run.
     *
     * @return list<string>
     */
    public static function candidatesForToken(string $token): array
    {
        if ($token === '') {
            return [];
        }

        $index = self::lookupIndex($token);
        $ids = [];

        foreach (self::load() as $id => $data) {
            if (self::isCandidate($data, $index)) {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }

    /**
     * Revoke (delete) a token by ID.
     *
     * @return bool True if the token existed and was removed.
     */
    public static function revoke(string $tokenId): bool
    {
        $tokens = self::load();
        if (!isset($tokens[$tokenId])) {
            return false;
        }

        unset($tokens[$tokenId]);
        self::save($tokens);

        Events::dispatch(HookNames::API_TOKEN_REVOKED, $tokenId);
        return true;
    }

    /**
     * Remove every token bound to one user (Decision 0069 D3: tokens die by
     * removal at password rotation — the list stays the truth, "revoked"
     * never means "listed but 401"). Returns the dropped names so the
     * rotation's answer can name them, as the row demands.
     *
     * @return list<string>
     */
    public static function dropForUser(string $username): array
    {
        $tokens = self::load();
        $kept = [];
        $dropped = [];

        foreach ($tokens as $id => $data) {
            if (($data['user_id'] ?? null) === $username) {
                $dropped[] = (string) ($data['name'] ?? $id);
                continue;
            }
            $kept[$id] = $data;
        }

        if ($dropped !== []) {
            self::save($kept);
        }

        return $dropped;
    }

    /**
     * Rotate a token: replace its secret, keep id/name/user/permissions.
     *
     * @param string $tokenId ID of the token to rotate
     * @param string[] $permissions Optional new permissions (default: keep)
     * @param int|null $expiresInDays Optional new expiry in days (default: keep)
     * @return array{token: ApiToken, plaintext: string}|null
     */
    public static function rotate(
        string $tokenId,
        array $permissions = [],
        ?int $expiresInDays = null
    ): ?array {
        $tokens = self::load();
        if (!isset($tokens[$tokenId])) {
            return null;
        }

        $old = $tokens[$tokenId];

        // QUALITY-35: the name has a rule, and the rule used to be checked exactly
        // once — at creation (`assertValidName()`'s only call site was `create()`).
        // A name stored before that rule, by hand, by an import or by an older build,
        // therefore survived every rotation untouched, because rotation copied
        // `$old['name']` verbatim. Rotation is the reachable enforcement point: the
        // token keeps working, it just cannot be rotated until its name is
        // acceptable — which is the one act an admin can take about it, and the
        // endpoint answers it with 400 and the manager's own message.
        //
        // The rejected alternative was validating the store on load: one bad name
        // would then take every token in the file down, and a credential store is
        // not the place to be strict about availability.
        self::assertValidName(trim((string) ($old['name'] ?? '')));

        if ($expiresInDays !== null && $expiresInDays < 0) {
            throw new \InvalidArgumentException(
                'Token expiry must be zero, null, or a positive number of days.'
            );
        }

        $now = time();
        $newPermissions = $permissions === [] ? $old['permissions'] : ApiTokenScope::normalize($permissions);
        $newExpiresAt = ($expiresInDays ?? 0) > 0
            ? $now + ($expiresInDays * 86400)
            : (int) ($old['expires_at'] ?? 0);
        // The rotation rule closes the create rule's complement: the RESULTING
        // state decides. Rotating an indefinite token INTO the namespace is
        // refused; rotating one INTO compliance (a finite expiry) is the
        // repair path for a token the store already holds.
        ApiTokenScope::assertExpiryForRequiredNamespace($newPermissions, $newExpiresAt);

        $plaintext = bin2hex(random_bytes(32));

        $tokens[$tokenId] = self::rotatedRecord($old, $tokenId, $newPermissions, $newExpiresAt, $plaintext, $now);

        self::save($tokens);

        $apiToken = new ApiToken(['id' => $tokenId] + $tokens[$tokenId]);
        Events::dispatch(HookNames::API_TOKEN_ROTATED, $tokenId);

        return ['token' => $apiToken, 'plaintext' => $plaintext];
    }

    /**
     * The token list, newest first — metadata only, never hashes.
     *
     * A user id narrows the list to that user's tokens (the ownership
     * check revoke/rotate run against); null lists every credential the
     * store holds — the management surface's view, the bound user visible
     * at a glance (MCP-06). One read, one ordering: the two callers of
     * the same rows share the seam.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listTokens(?string $userId = null): array
    {
        $result = [];

        foreach (self::load() as $data) {
            if ($userId !== null && ($data['user_id'] ?? null) !== $userId) {
                continue;
            }
            $result[] = (new ApiToken($data))->toArray();
        }

        usort($result, static fn (array $a, array $b): int => ($b['created_at'] ?? 0) <=> ($a['created_at'] ?? 0));

        return $result;
    }

    // ── Validation helpers ────────────────────────────────

    /**
     * Normalize permission input from any transport into a name list.
     *
     * Three shapes reach an endpoint: a real array (JSON body), a JSON array
     * string (the panel's transport - panel/js/api.js E32 stringifies every
     * non-scalar into FormData, so the token modal posts '["page.view"]'), and
     * a comma-separated string (plain form post, curl). A string that is not
     * valid JSON falls back to the comma form, so a single `page.view` keeps
     * working. Decoding the JSON shape is the house pattern for array-valued
     * fields (api/locales/index.php, api/entries/update.php).
     *
     * @return array<int, mixed>
     */
    public static function parsePermissions(mixed $input): array
    {
        if (is_array($input)) {
            return array_values($input);
        }
        if (!is_string($input) || trim($input) === '') {
            return [];
        }
        $decoded = json_decode($input, true);
        if (is_array($decoded)) {
            return array_values($decoded);
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $input)),
            static fn (string $permission): bool => $permission !== ''
        ));
    }

    private static function assertValidName(string $name): void
    {
        $length = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        if ($length < 1 || $length > self::MAX_NAME_LENGTH) {
            throw new \InvalidArgumentException(
                'Token name must be 1-' . self::MAX_NAME_LENGTH . ' characters.'
            );
        }

        // QUALITY-29: the name is display data the panel renders inside a quoted
        // HTML attribute (panel/js/app.js, renderTokenTable) and the API hands it
        // back verbatim. Escaping on output is the renderer's job; refusing the
        // characters that close an attribute or open a tag at creation time is
        // what stops every other reader (CLI, extensions, export) from having to be
        // clever. `&` is deliberately allowed — it is escaped, not structural.
        if (preg_match('/[<>"\'\x00-\x1F\x7F]/', $name) === 1) {
            throw new \InvalidArgumentException(
                'Token name must not contain < > " \' or control characters.'
            );
        }
    }

    private static function assertValidUserId(string $userId): void
    {
        if (trim($userId) === '') {
            throw new \InvalidArgumentException('Token must be bound to a user.');
        }
    }

    // ── Storage ───────────────────────────────────────────

    /**
     * @return array<string, array<string, mixed>> id => token data
     */
    private static function load(): array
    {
        $file = self::storagePath();
        if (!is_file($file)) {
            return [];
        }

        $raw = file_get_contents($file);
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || !is_array($data['tokens'] ?? null)) {
            return [];
        }

        // The declared shape promises every record is an array; storage can
        // disagree (hand-edited or truncated file). Records that do not are
        // dropped here so all six callers can trust the shape — the
        // per-caller is_array guards this retires defended the same data at
        // their own call sites (ARCH-13 batch 3).
        return array_filter($data['tokens'], 'is_array');
    }

    /**
     * @param array<string, array<string, mixed>> $tokens
     */
    private static function save(array $tokens): void
    {
        $file = self::storagePath();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        $payload = [
            'version' => self::STORAGE_VERSION,
            'tokens' => $tokens,
        ];

        $content = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        self::atomicWrite($file, $content);
    }

    /**
     * Atomic write with 0600 permissions (file holds token hashes).
     */
    private static function atomicWrite(string $file, string $data): void
    {
        $tempFile = $file . '.tmp.' . uniqid('', true);

        try {
            if (file_put_contents($tempFile, $data) === false) {
                throw new \RuntimeException('Unable to write token store: ' . $tempFile);
            }
            if (!chmod($tempFile, 0600)) {
                // Non-fatal: the hash is not plaintext, but keep it tight
                @unlink($tempFile);
                throw new \RuntimeException('Unable to set 0600 permissions on token store.');
            }
            if (!rename($tempFile, $file)) {
                @unlink($tempFile);
                throw new \RuntimeException('Unable to replace token store: ' . $file);
            }
        } catch (\Throwable $e) {
            if (is_file($tempFile)) {
                @unlink($tempFile);
            }
            throw $e;
        }
    }
}
