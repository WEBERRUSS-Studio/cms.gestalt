<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\ApiToken;
use gestalt\ApiTokenManager;
use gestalt\tests\TestCase;

/**
 * ApiTokenManager-Tests.
 *
 * Testet Token-Erstellung, Validierung, Revocation, Rotation,
 * Ablauf, Permissions, Storage-Sicherheit und Events.
 *
 * Class under test: gestalt\ApiTokenManager (core/security/api-token-manager.php),
 * autoloaded via the composer classmap (composer dump-autoload).
 */
class ApiTokenManagerTest extends TestCase
{
    private string $storageFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storageFile = $this->env->getBaseDir() . '/api_tokens.json';
        ApiTokenManager::setStoragePath($this->storageFile);
    }

    protected function tearDown(): void
    {
        ApiTokenManager::setStoragePath(null);
        parent::tearDown();
    }

    private function createToken(string $name = 'CI Token', array $permissions = ['*'], ?int $days = null): array
    {
        return ApiTokenManager::create($name, $permissions, $days, 'admin');
    }

    public function testCreateReturnsPlaintextAndStoresHash(): void
    {
        $result = $this->createToken();

        // Plaintext: 64 hex chars, returned exactly once
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['plaintext']);

        // Stored file contains the hash, never the plaintext
        $stored = json_decode(file_get_contents($this->storageFile), true);
        $this->assertArrayNotHasKey('plaintext', $stored['tokens'][$result['token']->getId()] ?? []);
        $hash = $stored['tokens'][$result['token']->getId()]['token'] ?? '';
        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertStringNotContainsString($result['plaintext'], file_get_contents($this->storageFile));
        $this->assertSame('admin', $stored['tokens'][$result['token']->getId()]['user_id']);
        $this->assertSame('CI Token', $stored['tokens'][$result['token']->getId()]['name']);
    }

    public function testCreateWritesStorageFileWithRestrictedPermissions(): void
    {
        $this->createToken();

        $this->assertFileExists($this->storageFile);
        $perms = fileperms($this->storageFile) & 0777;
        $this->assertSame(0600, $perms);
    }

    public function testCreateRejectsEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('', ['*'], null, 'admin');
    }

    /**
     * A hand-corrupted storage file must not be carried forward. load() drops
     * non-array records at the boundary, so the next write saves the declared
     * shape only — the garbage a corrupted file carries was already unusable
     * (verify() and candidatesForToken() skipped it), and rotating its id
     * could never build an ApiToken from it (ARCH-13 batch 3).
     */
    public function testMalformedStorageRecordsAreCleanedOnTheNextWrite(): void
    {
        $this->createToken();

        $stored = json_decode(file_get_contents($this->storageFile), true);
        $stored['tokens']['broken-record'] = 'not-an-array';
        file_put_contents($this->storageFile, json_encode($stored));

        $this->createToken('Second Token');

        $stored = json_decode(file_get_contents($this->storageFile), true);
        $this->assertArrayNotHasKey(
            'broken-record',
            $stored['tokens'],
            'the boundary drops malformed records instead of carrying them'
        );
        $this->assertCount(2, $stored['tokens']);
    }

    public function testCreateRejectsNameOver128Chars(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create(str_repeat('a', 129), ['*'], null, 'admin');
    }

    /**
     * QUALITY-29: the name is display-only data, but the panel renders it inside
     * a quoted HTML attribute (panel/js/app.js renderTokenTable). Length alone is
     * not the invariant — the characters that close an attribute or start a tag
     * have to be refused where the token is created, not only escaped on output.
     *
     * Per-name try/catch, not expectException in a loop: expectException() ends
     * the test method at the first throw, so a loop would test one name only.
     */
    public function testCreateRejectsNameThatBreaksAnHtmlAttribute(): void
    {
        $this->assertNameRejected("ci'deploy");
        $this->assertNameRejected('ci"deploy');
        $this->assertNameRejected('ci<deploy>');
        $this->assertNameRejected('ci</strong>');
        $this->assertNameRejected("ci\x00deploy");
        $this->assertNameRejected("ci\ndeploy");
        $this->assertNameRejected("ci\tdeploy");
    }

    private function assertNameRejected(string $name): void
    {
        try {
            ApiTokenManager::create($name, ['*'], null, 'admin');
            $this->fail("name " . var_export($name, true) . " was accepted");
        } catch (\InvalidArgumentException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
    }

    /**
     * The rule is markup-breaking characters, not "no punctuation": an ampersand
     * is escaped by the renderer and stays valid, so existing names keep working.
     */
    public function testCreateAcceptsNamesThatOnlyNeedEscaping(): void
    {
        foreach (['Q&A deploy', 'Deploy — Abnahme', 'ci.deploy#1'] as $name) {
            $result = ApiTokenManager::create($name, ['*'], null, 'admin');
            $this->assertSame($name, $result['token']->getName());
        }
    }

    /**
     * The over-length message named the measured length instead of the limit
     * ("must be 1-129 characters" for a 129-char name). Pin the limit.
     */
    public function testNameErrorNamesTheLimitNotTheMeasuredLength(): void
    {
        try {
            ApiTokenManager::create(str_repeat('a', 129), ['*'], null, 'admin');
            $this->fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('1-128', $e->getMessage());
        }
    }

    public function testCreateRejectsInvalidPermissions(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('x', ['DROP TABLE users'], null, 'admin');
    }

    public function testCreateRejectsNegativeExpiry(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('x', ['*'], -1, 'admin');
    }

    public function testCreateRequiresUserId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('x', ['*'], null, '');
    }

    public function testValidateAcceptsPlaintextToken(): void
    {
        $result = $this->createToken('deploy', ['entry.view']);

        $validated = ApiTokenManager::validate($result['plaintext']);

        $this->assertInstanceOf(ApiToken::class, $validated);
        $this->assertSame($result['token']->getId(), $validated->getId());
        $this->assertSame('deploy', $validated->getName());
        $this->assertSame(['entry.view'], $validated->getPermissions());
        $this->assertSame('admin', $validated->getUserId());
    }

    public function testValidateRejectsUnknownToken(): void
    {
        $this->createToken();

        $this->assertNull(ApiTokenManager::validate(str_repeat('0', 64)));
        $this->assertNull(ApiTokenManager::validate(''));
        $this->assertNull(ApiTokenManager::validate('garbage'));
    }

    /**
     * Audit 2026-11-28 (finding 4): validate() ran password_verify() over every
     * stored record, so one request carrying a made-up token cost N Argon2id
     * verifications — N is whatever the operator happened to issue, the sweep
     * runs on the unauthenticated path (Auth::check() → apiToken()), and the
     * work is charged to the server for free. The lookup index decides which
     * record can possibly match, so the cost is one verification per request.
     */
    public function testAnUnknownTokenHasNoVerificationCandidateAmongIndexedTokens(): void
    {
        $known = $this->createToken('indexed-a');
        $this->createToken('indexed-b');

        $this->assertSame(
            [],
            ApiTokenManager::candidatesForToken(str_repeat('7', 64)),
            'a token matching no index must not be verified against any stored hash'
        );
        $this->assertSame(
            [$known['token']->getId()],
            ApiTokenManager::candidatesForToken($known['plaintext']),
            'exactly one record may need verification'
        );
    }

    public function testValidatingAnUnknownTokenDoesNotSweepEveryStoredHash(): void
    {
        // The suite runs Argon2 cheap (tests/bootstrap.php: m=2048, t=1 → 0.7 ms
        // per verification), which makes a relative timing assertion worthless.
        // This store therefore carries hashes at the parameters a real install
        // uses (m=65536, t=4, p=1 ≈ 240 ms), because the finding is about what a
        // request costs in production: 7 such records were 1.7 s of server work
        // bought with one bogus token.
        $expensive = password_hash(str_repeat('a', 64), PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 1,
        ]);

        $start = microtime(true);
        password_verify('not the token', $expensive);
        $oneVerification = microtime(true) - $start;
        if ($oneVerification < 0.05) {
            $this->markTestSkipped(sprintf(
                'a production-parameter verification took %.1f ms — the ceiling below would be meaningless',
                $oneVerification * 1000
            ));
        }

        $tokens = [];
        for ($i = 0; $i < 7; $i++) {
            $secret = str_pad(dechex($i), 64, '0', STR_PAD_LEFT);
            $tokens['tok_' . $i] = [
                'id' => 'tok_' . $i,
                'name' => 'stored ' . $i,
                'token' => $expensive,
                'lookup' => hash('sha256', $secret),
                'user_id' => 'admin',
                'permissions' => ['*'],
                'expires_at' => 0,
                'last_used_at' => 0,
                'created_at' => time(),
                'updated_at' => time(),
            ];
        }
        file_put_contents(
            $this->storageFile,
            json_encode(['version' => 1, 'tokens' => $tokens], JSON_PRETTY_PRINT)
        );

        $start = microtime(true);
        $this->assertNull(ApiTokenManager::validate(str_repeat('9', 64)));
        $elapsed = microtime(true) - $start;

        // With the index the work is one sha256 plus reading seven records. The
        // ceiling is ~10 ms of slack for a much slower machine; the sweep it
        // guards against would cost 7 x 240 ms here.
        $this->assertLessThan(
            0.1,
            $elapsed,
            sprintf(
                'a bogus token cost %.0f ms against 7 stored tokens (one verification is %.0f ms) — the sweep is back',
                $elapsed * 1000,
                $oneVerification * 1000
            )
        );
    }

    /**
     * A record written before the index existed has no lookup value, so it stays
     * reachable through the old path. Dropping it silently would revoke a
     * customer's working integration tokens.
     */
    public function testARecordWithoutAnIndexStillValidates(): void
    {
        $issued = $this->createToken('legacy');
        $id = $issued['token']->getId();

        $stored = json_decode((string) file_get_contents($this->storageFile), true);
        unset($stored['tokens'][$id]['lookup']);
        file_put_contents($this->storageFile, json_encode($stored, JSON_PRETTY_PRINT));

        $validated = ApiTokenManager::validate($issued['plaintext']);

        $this->assertInstanceOf(ApiToken::class, $validated);
        $this->assertSame($id, $validated->getId());
        $this->assertSame(
            [$id],
            ApiTokenManager::candidatesForToken($issued['plaintext']),
            'an un-indexed record must remain reachable'
        );
    }

    public function testCreateAndRotateWriteTheLookupIndex(): void
    {
        $issued = $this->createToken('indexed');
        $id = $issued['token']->getId();

        $stored = json_decode((string) file_get_contents($this->storageFile), true);
        $this->assertSame(
            hash('sha256', $issued['plaintext']),
            $stored['tokens'][$id]['lookup'] ?? null,
            'the stored index must be derived from the secret, not from the hash'
        );
        $this->assertStringNotContainsString(
            $issued['plaintext'],
            (string) file_get_contents($this->storageFile),
            'the index must not carry the secret'
        );
        // The public list must not expose the index either.
        $this->assertArrayNotHasKey('lookup', ApiTokenManager::listTokens('admin')[0]);

        $rotated = ApiTokenManager::rotate($id);
        $this->assertNotNull($rotated);

        $stored = json_decode((string) file_get_contents($this->storageFile), true);
        $this->assertSame(hash('sha256', $rotated['plaintext']), $stored['tokens'][$id]['lookup'] ?? null);
        $this->assertNotNull(ApiTokenManager::validate($rotated['plaintext']), 'the new secret must validate');
        $this->assertNull(ApiTokenManager::validate($issued['plaintext']), 'the old secret must stop validating');
    }

    public function testValidateRejectsExpiredToken(): void
    {
        $result = $this->createToken('short-lived', ['*'], 1);

        // Rewind the expiry into the past
        $stored = json_decode(file_get_contents($this->storageFile), true);
        $id = $result['token']->getId();
        $stored['tokens'][$id]['expires_at'] = time() - 10;
        file_put_contents($this->storageFile, json_encode($stored, JSON_PRETTY_PRINT));

        $this->assertNull(ApiTokenManager::validate($result['plaintext']));
    }

    public function testValidateNeverExpiringTokenStaysValid(): void
    {
        $result = $this->createToken('eternal');

        $this->assertNotNull(ApiTokenManager::validate($result['plaintext']));
    }

    public function testValidateUpdatesLastUsedAt(): void
    {
        $result = $this->createToken('touched');

        $this->assertNotNull(ApiTokenManager::validate($result['plaintext']));

        $stored = json_decode(file_get_contents($this->storageFile), true);
        $id = $result['token']->getId();
        $this->assertGreaterThanOrEqual(time() - 5, $stored['tokens'][$id]['last_used_at']);
    }

    public function testValidateThrottlesLastUsedWrites(): void
    {
        $result = $this->createToken('throttled');
        $first = ApiTokenManager::validate($result['plaintext']);
        $this->assertNotNull($first);

        clearstatcache();
        $mtimeBefore = filemtime($this->storageFile);
        sleep(1);

        // Second validate within the throttle window: last_used_at is
        // refreshed in memory but the file is NOT rewritten.
        $this->assertNotNull(ApiTokenManager::validate($result['plaintext']));

        clearstatcache();
        $this->assertSame($mtimeBefore, filemtime($this->storageFile));
    }

    public function testRevokeDeletesToken(): void
    {
        $result = $this->createToken('revocable');
        $id = $result['token']->getId();

        $this->assertTrue(ApiTokenManager::revoke($id));
        $this->assertNull(ApiTokenManager::validate($result['plaintext']));
        $this->assertFalse(ApiTokenManager::revoke($id));
    }

    public function testRotateReplacesTokenKeepingNameAndPermissions(): void
    {
        $result = $this->createToken('rotating', ['entry.view', 'entry.edit']);
        $id = $result['token']->getId();
        $oldPlaintext = $result['plaintext'];

        $rotated = ApiTokenManager::rotate($id);

        $this->assertNotNull($rotated);
        $this->assertNotSame($oldPlaintext, $rotated['plaintext']);
        // Old token is dead, new one works
        $this->assertNull(ApiTokenManager::validate($oldPlaintext));
        $newToken = ApiTokenManager::validate($rotated['plaintext']);
        $this->assertNotNull($newToken);
        $this->assertSame('rotating', $newToken->getName());
        $this->assertSame(['entry.view', 'entry.edit'], $newToken->getPermissions());

        // Rotation preserves the token ID (same record, new secret)
        $this->assertSame($id, $newToken->getId());
    }

    public function testRotateUnknownTokenReturnsNull(): void
    {
        $this->assertNull(ApiTokenManager::rotate('tok_unknown'));
    }

    /**
     * QUALITY-35: a name's life is not only its creation. `rotate()` copied
     * `$old['name']` and `assertValidName()` had exactly one call site — `create()`
     * — so a name stored before the character rule (by hand, by an older build, by
     * any writer that does not go through the manager) survived every rotation
     * forever. The reachable enforcement point is the rotation itself: the token
     * keeps working, but it cannot be rotated until its name is acceptable, which
     * is the one act an admin can take about it.
     */
    public function testRotateRefusesAStoredNameTheCreationRuleWouldRefuse(): void
    {
        $id = $this->createToken('ci-deploy')['token']->getId();
        $this->writeStoredName($id, '<script>ci');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must not contain');
        ApiTokenManager::rotate($id);
    }

    public function testRotateRefusesAStoredNameOverTheLimit(): void
    {
        $id = $this->createToken('ci-deploy')['token']->getId();
        $this->writeStoredName($id, str_repeat('x', 129));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('1-128');
        ApiTokenManager::rotate($id);
    }

    public function testRotateRefusesAnEmptyStoredName(): void
    {
        $id = $this->createToken('ci-deploy')['token']->getId();
        $this->writeStoredName($id, '   ');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('1-128');
        ApiTokenManager::rotate($id);
    }

    /** Writes a name straight into the store — as a hand-edit, an import or an older build would. */
    private function writeStoredName(string $id, string $name): void
    {
        $stored = json_decode((string) file_get_contents($this->storageFile), true);
        $this->assertIsArray($stored);
        $stored['tokens'][$id]['name'] = $name;
        file_put_contents($this->storageFile, json_encode($stored));
    }

    public function testGetUserTokensHidesHashAndFiltersByUser(): void
    {
        $this->createToken('mine');
        ApiTokenManager::create('others', ['*'], null, 'someone-else');

        $mine = ApiTokenManager::listTokens('admin');

        $this->assertCount(1, $mine);
        $this->assertSame('mine', $mine[0]['name']);
        $this->assertArrayNotHasKey('token', $mine[0]);
        $this->assertSame('admin', $mine[0]['user_id']);
    }

    public function testGetUserTokensReturnsEmptyArrayWhenNone(): void
    {
        $this->assertSame([], ApiTokenManager::listTokens('nobody'));
    }

    /**
     * The panel's transport (panel/js/api.js, E32) posts every non-scalar as a
     * JSON string in FormData, so a permission list reaches the endpoint as
     * '["page.view"]'. Decoding it is what made the token modal work again -
     * since d3db1ff (2026-10-04) every creation answered "Invalid permission
     * name", the default '*' included.
     */
    public function testParsePermissionsDecodesThePanelJsonTransport(): void
    {
        $this->assertSame(['page.view'], ApiTokenManager::parsePermissions('["page.view"]'));
        $this->assertSame(['*'], ApiTokenManager::parsePermissions('["*"]'));
    }

    public function testParsePermissionsKeepsThePlainFormAndJsonBodyShapes(): void
    {
        // JSON body (curl, API clients): already an array.
        $this->assertSame(['page.view', 'page.edit'], ApiTokenManager::parsePermissions(['page.view', 'page.edit']));
        // Plain form post / curl -d: comma separated string.
        $this->assertSame(['page.view', 'page.edit'], ApiTokenManager::parsePermissions('page.view, page.edit'));
        $this->assertSame(['*'], ApiTokenManager::parsePermissions('*'));
    }

    public function testParsePermissionsOfNothingIsAnEmptyList(): void
    {
        $this->assertSame([], ApiTokenManager::parsePermissions(''));
        $this->assertSame([], ApiTokenManager::parsePermissions(null));
        $this->assertSame([], ApiTokenManager::parsePermissions([]));
    }

    public function testCreateAndRotateDispatchEvents(): void
    {
        $dispatched = [];
        \gestalt\Events::listen(\gestalt\HookNames::API_TOKEN_CREATED, function ($token) use (&$dispatched) {
            $dispatched[] = 'created:' . get_class($token);
        });
        \gestalt\Events::listen(\gestalt\HookNames::API_TOKEN_REVOKED, function ($id) use (&$dispatched) {
            $dispatched[] = 'revoked:' . $id;
        });
        \gestalt\Events::listen(\gestalt\HookNames::API_TOKEN_ROTATED, function ($id) use (&$dispatched) {
            $dispatched[] = 'rotated:' . $id;
        });

        $result = $this->createToken('events');
        $id = $result['token']->getId();
        ApiTokenManager::rotate($id);
        ApiTokenManager::revoke($id);

        $this->assertContains('created:' . ApiToken::class, $dispatched);
        $this->assertContains('rotated:' . $id, $dispatched);
        $this->assertContains('revoked:' . $id, $dispatched);
    }

    // ── MCP-02: the expiry-required namespace (Decision 0056) ──
    //
    // An MCP token is a machine-held credential: the editorial interface's
    // contract is that none lives forever. The rule is enforced where the
    // credential is born (create) and renewed (rotate), so an indefinite
    // mcp.* token cannot exist through any path — and the check is
    // namespace-gated, so every other token keeps its old behaviour exactly.

    public function testCreateRecognisesTheMcpPermissionNames(): void
    {
        // PERMISSION_PATTERN accepts the normed names; with a finite expiry
        // the create succeeds and the scope is stored verbatim.
        $result = ApiTokenManager::create(
            'mcp-editor',
            ['mcp.read', 'mcp.draft.write'],
            30,
            'admin'
        );

        $this->assertSame(
            ['mcp.read', 'mcp.draft.write'],
            $result['token']->getPermissions()
        );
        $this->assertGreaterThan(time(), $result['token']->getExpiresAt());
    }

    /**
     * @return array<string, array{string[], int|null}>
     */
    public static function indefiniteMcpShapes(): array
    {
        return [
            'read-only scope, no expiry' => [['mcp.read'], null],
            'draft-write scope, no expiry' => [['mcp.draft.write'], null],
            'mixed scope, no expiry' => [['entry.view', 'mcp.read'], null],
            'read-only scope, zero expiry' => [['mcp.read'], 0],
            'draft-write scope, zero expiry' => [['mcp.draft.write'], 0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('indefiniteMcpShapes')]
    public function testCreateRefusesAnMcpTokenWithoutFiniteExpiry(array $permissions, ?int $days): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // The refusal names the offending permission and the rule.
        $this->expectExceptionMessageMatches('/mcp\.(read|draft\.write).*finite expiry/');
        ApiTokenManager::create('mcp-scopeless', $permissions, $days, 'admin');
    }

    public function testCreateDoesNotRequireExpiryOutsideTheMcpNamespace(): void
    {
        // The rule is namespace-gated: an ordinary token keeps the old
        // behaviour exactly (MCP-02 acceptance criterion 4).
        $ordinary = ApiTokenManager::create('ci-deploy', ['entry.view'], null, 'admin');
        $this->assertSame(0, $ordinary['token']->getExpiresAt());

        $wildcard = ApiTokenManager::create('god-mode', ['*'], null, 'admin');
        $this->assertSame(0, $wildcard['token']->getExpiresAt());
    }

    public function testTheExpiryRuleMatchesTheNamespacePrefixNotTheWord(): void
    {
        // 'mcpfoo' is not in the 'mcp.' namespace — the prefix is the dot.
        $result = ApiTokenManager::create('mcpfoo', ['mcpfoo'], null, 'admin');
        $this->assertSame(0, $result['token']->getExpiresAt());
    }

    public function testRotateRefusesToExtendAnIndefiniteTokenIntoTheMcpNamespace(): void
    {
        // The hole the rotate check closes: an indefinite token gains an
        // mcp.* permission on rotation — the resulting state is still
        // indefinite, so the rotation is refused.
        $id = $this->createToken('legacy')['token']->getId();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/mcp\.read.*finite expiry/');
        ApiTokenManager::rotate($id, ['entry.view', 'mcp.read'], null);
    }

    public function testRotateRefusesAnIndefiniteMcpTokenWithZeroExpiry(): void
    {
        // expiresInDays = 0 means "keep" on rotation — the stored state is
        // indefinite (a hand-edit or an older build), so the refusal stands.
        $id = $this->createToken('legacy-mcp', ['mcp.read'], 30)['token']->getId();
        $this->writeStoredExpiresAt($id, 0);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/finite expiry/');
        ApiTokenManager::rotate($id, ['mcp.read'], 0);
    }

    public function testRotateCanGiveAnMcpTokenAFiniteExpiry(): void
    {
        // The repair path: a legacy indefinite mcp token (hand-edited store,
        // an older build) can be rotated INTO compliance — the rotation sets
        // the expiry and succeeds.
        $id = $this->createToken('legacy-mcp', ['mcp.read'], 30)['token']->getId();
        $this->writeStoredExpiresAt($id, 0);

        $result = ApiTokenManager::rotate($id, [], 30);
        $this->assertNotNull($result);
        $this->assertGreaterThan(time(), $result['token']->getExpiresAt());
        $this->assertSame(['mcp.read'], $result['token']->getPermissions());
    }

    public function testRotateKeepsAFiniteMcpTokenWorking(): void
    {
        // Rotation of a compliant mcp token keeps permissions and expiry.
        $id = $this->createToken('mcp-finite', ['mcp.read', 'mcp.draft.write'], 30)['token']->getId();
        $before = $this->storedToken($id);

        $result = ApiTokenManager::rotate($id, [], null);
        $this->assertNotNull($result);
        $this->assertSame($before['expires_at'], $result['token']->getExpiresAt());
        $this->assertSame(['mcp.read', 'mcp.draft.write'], $result['token']->getPermissions());
    }

    // ── MCP-06: the exact expiry instant (the panel's date convention) ──

    public function testCreateHonoursAnExactExpiryInstant(): void
    {
        // The panel's date input yields an exact instant (end of the chosen
        // day). The manager keeps it — a day-count conversion would let the
        // token outlive the date the admin chose.
        $at = time() + 86400 + 3600;
        $result = ApiTokenManager::create('mcp-exact', ['mcp.read'], null, 'admin', $at);
        $this->assertSame($at, $result['token']->getExpiresAt());
    }

    public function testCreateRefusesAnExpiryInstantInThePast(): void
    {
        // A token born expired is dead weight — the refusal names the rule.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/future/');
        ApiTokenManager::create('mcp-past', ['mcp.read'], null, 'admin', time() - 10);
    }

    public function testTheExactInstantWinsOverTheDayCount(): void
    {
        // Both shapes arrive (the legacy API client sends days, the panel
        // sends the instant): the instant is the deliberate choice.
        $at = time() + 3600;
        $result = ApiTokenManager::create('mcp-both', ['mcp.read'], 30, 'admin', $at);
        $this->assertSame($at, $result['token']->getExpiresAt());
    }

    public function testTheExactInstantSatisfiesTheMcpNamespaceRule(): void
    {
        // The namespace rule checks the RESOLVED expiry — a future instant
        // is the resolution the rule accepts.
        $result = ApiTokenManager::create(
            'mcp-instant-rule',
            ['mcp.read', 'mcp.draft.write'],
            null,
            'admin',
            time() + 86400
        );
        $this->assertGreaterThan(time(), $result['token']->getExpiresAt());
    }

    public function testAnExactZeroInstantIsNotAnExpiry(): void
    {
        // 0 = "unspecified" — the day-count model's default. A zero instant
        // must not read as "expired now".
        $result = ApiTokenManager::create('ordinary-zero', ['entry.view'], null, 'admin', 0);
        $this->assertSame(0, $result['token']->getExpiresAt());
    }

    /** Reads one stored record straight from the file. */
    private function storedToken(string $id): array
    {
        $stored = json_decode(file_get_contents($this->storageFile), true);
        return $stored['tokens'][$id] ?? [];
    }

    /** Writes an expires_at straight into the store — as a hand-edit or an older build would. */
    private function writeStoredExpiresAt(string $id, int $expiresAt): void
    {
        $stored = json_decode(file_get_contents($this->storageFile), true);
        $stored['tokens'][$id]['expires_at'] = $expiresAt;
        file_put_contents($this->storageFile, json_encode($stored));
    }
}
