<?php

declare(strict_types=1);

namespace ProtectedMedia;

/**
 * protected-media — the endpoint's decision surface (MEDIA-04, Decision 0057).
 *
 * media.php is thin HTTP wiring; every decision lives here as a pure method
 * (the password gate's split pattern): decide() answers the status + facts,
 * headers() the full contract, serve() the stream. No header is sent from
 * this lib — the wiring owns the wire, the tests own the decisions.
 *
 * The verification order is the row's (criterion 1): the token/session
 * decision (MEDIA-03) first, then path resolution inside the protected root,
 * then existence, then the range. Every refusal carries the same no-index
 * header set, so a denied URL is unindexable too.
 */
final class MediaEndpoint
{
    /**
     * The whole request decision: status, reason, and — only on a success —
     * the resolved path, the file size and the honoured range. A refusal
     * never carries a path: no file bytes, no path disclosure.
     *
     * @param array<string, mixed> $query  the request query (f, e, s)
     * @param array<string, mixed> $server the request server facts (HTTP_RANGE)
     * @param array<string, mixed> $facts  activated, gateAuthed, authMode,
     *        protectedRoot, now (test seam)
     * @return array<string, mixed>
     */
    public static function decide(array $query, array $server, array $facts): array
    {
        // Criterion 6 — inert means inert: a deactivated extension answers
        // 404 before anything else; storage stays denied, nothing leaks.
        if (empty($facts['activated'])) {
            return ['status' => 404, 'reason' => 'inert'];
        }

        $raw = $query['f'] ?? '';
        if (!is_string($raw) || trim($raw) === '') {
            return ['status' => 400, 'reason' => 'missing-path'];
        }

        // 1. The token/session decision (MEDIA-03) — the door comes first.
        $mode = (string) ($facts['authMode'] ?? '');
        $gateAuthed = (bool) ($facts['gateAuthed'] ?? false);
        $needsSignature = $mode === TokenService::MODE_SIGNED || $mode === TokenService::MODE_EITHER;
        $signatureState = $needsSignature
            ? self::signatureState($query, $raw, (int) ($facts['now'] ?? time()))
            : 'absent';

        if (!TokenService::resolveAccess($mode, $signatureState === 'valid', $gateAuthed)) {
            // The 410 de-indexing signal is reserved for well-formed
            // expired signatures (verify()'s order pins that); everything
            // else the door refused is a flat 403.
            return $signatureState === 'expired'
                ? ['status' => 410, 'reason' => 'expired']
                : ['status' => 403, 'reason' => 'denied'];
        }

        // 2/3. Path resolution inside the protected root, then existence.
        $resolved = self::resolveInsideRoot($raw, (string) ($facts['protectedRoot'] ?? ''));
        if ($resolved['status'] !== 0) {
            return ['status' => $resolved['status'], 'reason' => $resolved['reason']];
        }

        // 4. The range — a representation decision, never a half slice.
        $range = self::applyRange($server, $resolved['total']);
        if ($range['status'] === 416) {
            return [
                'status' => 416,
                'reason' => 'range-unsatisfiable',
                'path' => $resolved['path'],
                'total' => $resolved['total'],
            ];
        }

        $decision = [
            'status' => $range['status'],
            'reason' => 'served',
            'path' => $resolved['path'],
            'total' => $resolved['total'],
        ];
        if ($range['range'] !== null) {
            $decision['range'] = $range['range'];
        }

        return $decision;
    }

    /**
     * The full header contract (criterion 3) — on EVERY response, a denial
     * included: the no-index set is what makes a denied URL unindexable, and
     * the serving headers ride on top of it.
     *
     * @param array<string, mixed> $decision a decide() result
     * @return array<string, string>
     */
    public static function headers(array $decision, ?string $contentType = null): array
    {
        $status = (int) ($decision['status'] ?? 500);
        $headers = [
            'X-Robots-Tag' => 'noindex, nosnippet, noarchive, noimageindex',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];

        if ($status === 200 || $status === 206) {
            $total = (int) ($decision['total'] ?? 0);
            if ($contentType !== null) {
                $headers['Content-Type'] = $contentType;
            }
            $headers['Content-Length'] = (string) ($status === 206
                ? (int) $decision['range']['end'] - (int) $decision['range']['start'] + 1
                : $total);
            $headers['Accept-Ranges'] = 'bytes';
            $headers['Content-Disposition'] = 'inline';
            if ($status === 206) {
                $headers['Content-Range'] = 'bytes ' . $decision['range']['start'] . '-'
                    . $decision['range']['end'] . '/' . $total;
            }
        } elseif ($status === 416) {
            $headers['Content-Range'] = 'bytes */' . (int) ($decision['total'] ?? 0);
        }

        return $headers;
    }

    /**
     * Stream the file (or the honoured slice) — fopen/fread chunks, never
     * readfile whole-file (the row's note: audio/video seeking is the new
     * surface; a whole-file read would break the memory ceiling). The $out
     * seam keeps tests off the harness's output buffering.
     *
     * @param array{start: int, end: int}|null $range
     * @param resource|null $out defaults to php://output
     * @return int bytes sent
     */
    public static function serve(string $path, ?array $range = null, $out = null): int
    {
        $own = $out === null;
        $out ??= fopen('php://output', 'wb');
        if (!is_resource($out)) {
            return 0;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $own && fclose($out);

            return 0;
        }

        if ($range !== null) {
            fseek($handle, (int) $range['start']);
        }

        $remaining = $range === null ? PHP_INT_MAX : (int) $range['end'] - (int) $range['start'] + 1;
        $sent = 0;
        while ($remaining > 0 && !feof($handle)) {
            $chunk = fread($handle, (int) min(65536, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $written = fwrite($out, $chunk);
            if ($written === false) {
                break;
            }
            $sent += $written;
            $remaining -= $written;
            fflush($out);
        }

        fclose($handle);
        $own && fclose($out);

        return $sent;
    }

    /**
     * The MIME type, finfo-sniffed (criterion 2) with a safe fallback.
     */
    public static function mime(string $path): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $type = finfo_file($finfo, $path);
                finfo_close($finfo);
                if (is_string($type) && $type !== '') {
                    return $type;
                }
            }
        }

        return 'application/octet-stream';
    }

    /**
     * The extension settings file, read C39-safe: "cannot read" and "broken"
     * are both "nothing activated" — the same shape the core state store uses.
     *
     * @return array<string, mixed>
     */
    public static function readSettings(string $settingsFile): array
    {
        $content = @file_get_contents($settingsFile);
        if ($content === false) {
            return [];
        }

        $settings = json_decode($content, true);

        return is_array($settings) ? $settings : [];
    }

    /**
     * Is THIS extension activated? Another extension's state says nothing
     * about it (the slug key is the pin).
     */
    public static function isActivated(string $settingsFile): bool
    {
        $record = self::readSettings($settingsFile)['protected-media'] ?? null;

        return is_array($record) && !empty($record['activated']);
    }

    /**
     * The travelling guard (criterion 5, the C23 lesson): a parent guard is
     * not final, so the protected tree carries its own deny layer. Written
     * at boot/install; idempotent; a guard that stopped denying is rewritten
     * — the guard must be the guard. nginx ignores .htaccess: there the
     * shipped core config (MEDIA-02) carries the deny half (README says so).
     *
     * @return array{ok: bool, message?: string}
     */
    public static function ensureProtectedGuard(string $root): array
    {
        if (!is_dir($root) && !mkdir($root, 0775, true) && !is_dir($root)) {
            return ['ok' => false, 'message' => 'Cannot create the protected tree: ' . $root];
        }

        $guard = $root . DIRECTORY_SEPARATOR . '.htaccess';
        if (is_file($guard)) {
            $content = (string) file_get_contents($guard);
            if (str_contains($content, 'Require all denied')) {
                return ['ok' => true];
            }
        }

        $written = file_put_contents($guard, self::guardBody(), LOCK_EX);

        return $written === false
            ? ['ok' => false, 'message' => 'Cannot write the guard into ' . $root]
            : ['ok' => true];
    }

    // ── internals ────────────────────────────────────────────────────────────

    /**
     * The signature state of the request: absent | valid | expired | invalid
     * (TokenService::verify()'s own three states, plus "no credentials").
     *
     * @param array<string, mixed> $query
     */
    private static function signatureState(array $query, string $path, int $now): string
    {
        $e = $query['e'] ?? '';
        $s = $query['s'] ?? '';
        if ((!is_string($e) && !is_numeric($e)) || (!is_string($s) && !is_numeric($s))) {
            return 'absent';
        }
        $e = (string) $e;
        $s = (string) $s;
        if ($e === '' || $s === '') {
            return 'absent';
        }

        return TokenService::verify($path, $e, $s, $now);
    }

    /**
     * Resolve the request path inside the protected root — the PathValidator
     * pattern (dangerous-pattern refusal + containment), mirrored here so the
     * lib stays dependency-free; PathValidator::isInsideRoot is used when the
     * core is loaded. status 0 = inside and a regular file; anything else is
     * a refusal (403) or a not-found (404).
     *
     * @return array{status: int, reason: string, path: ?string, total: int}
     */
    private static function resolveInsideRoot(string $rel, string $root): array
    {
        $refusal = ['status' => 0, 'reason' => '', 'path' => null, 'total' => 0];

        if (!self::shapeOk($rel)) {
            return ['status' => 403, 'reason' => 'traversal', 'path' => null, 'total' => 0];
        }

        $rootReal = realpath($root);
        if ($rootReal === false) {
            // No protected tree to serve from — refuse, never guess.
            return ['status' => 403, 'reason' => 'no-root', 'path' => null, 'total' => 0];
        }

        $candidate = $rootReal . DIRECTORY_SEPARATOR . $rel;
        $real = realpath($candidate);
        if ($real === false) {
            // Missing: 404 only when the parent sits inside the root; a
            // dangling symlink or an escaping parent is a refusal.
            $parent = realpath(dirname($candidate));
            if ($parent !== false && self::isInside($parent, $rootReal)) {
                return ['status' => 404, 'reason' => 'not-found', 'path' => null, 'total' => 0];
            }

            return ['status' => 403, 'reason' => 'outside-root', 'path' => null, 'total' => 0];
        }

        if (!self::isInside($real, $rootReal)) {
            return ['status' => 403, 'reason' => 'outside-root', 'path' => null, 'total' => 0];
        }

        if (!is_file($real)) {
            return ['status' => 403, 'reason' => 'not-a-file', 'path' => null, 'total' => 0];
        }

        $refusal['status'] = 0;
        $refusal['path'] = $real;
        $refusal['total'] = (int) filesize($real);

        return $refusal;
    }

    /**
     * The shape checks — the PathValidator checkDangerousPatterns lesson:
     * null bytes, '..' anywhere, '/./' segments, absolute paths, and
     * double-encoded shapes (decode once more, re-check).
     */
    private static function shapeOk(string $rel): bool
    {
        if ($rel === '' || str_contains($rel, "\0")) {
            return false;
        }
        if (str_contains($rel, '..') || str_starts_with($rel, '/') || str_starts_with($rel, '\\')) {
            return false;
        }
        if (str_contains($rel, '/./') || str_ends_with($rel, '/.')) {
            return false;
        }

        $decoded = rawurldecode($rel);

        return $decoded === $rel || (
            !str_contains($decoded, '..')
            && !str_contains($decoded, "\0")
            && !str_starts_with($decoded, '/')
        );
    }

    /**
     * Containment — the house tool when loaded, fail-closed prefix when not.
     */
    private static function isInside(string $path, string $root): bool
    {
        if (class_exists('\gestalt\PathValidator')) {
            return \gestalt\PathValidator::isInsideRoot($path, $root);
        }

        return $path !== $root && str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    /**
     * The range decision (criterion 4), RFC 9110: single ranges answer 206;
     * suffix ranges count from the end; an over-long range clamps to the
     * file. Malformed, multi-range and reversed specs are IGNORED — the full
     * 200 answers, never a half slice (the row's pinned behaviour).
     * Unsatisfiable (start past the file, zero-length suffix, empty file)
     * answers 416.
     *
     * @param array<string, mixed> $server
     * @return array{status: int, range: array{start: int, end: int}|null}
     */
    private static function applyRange(array $server, int $total): array
    {
        $header = isset($server['HTTP_RANGE']) && is_string($server['HTTP_RANGE'])
            ? $server['HTTP_RANGE']
            : '';

        if ($header === '' || !preg_match('/^bytes=(\d*)-(\d*)$/', $header, $m)) {
            return ['status' => 200, 'range' => null];
        }

        if ($total === 0) {
            return ['status' => 416, 'range' => null];
        }

        if ($m[1] === '') {
            // Suffix range: the last N bytes.
            if ($m[2] === '' || (int) $m[2] === 0) {
                return $m[2] === ''
                    ? ['status' => 200, 'range' => null]
                    : ['status' => 416, 'range' => null];
            }
            $suffix = (int) $m[2];

            return [
                'status' => 206,
                'range' => ['start' => max(0, $total - $suffix), 'end' => $total - 1],
            ];
        }

        $start = (int) $m[1];
        $end = $m[2] === '' ? $total - 1 : min((int) $m[2], $total - 1);
        if ($start > $end) {
            return $start >= $total
                ? ['status' => 416, 'range' => null]
                : ['status' => 200, 'range' => null];
        }

        return ['status' => 206, 'range' => ['start' => $start, 'end' => $end]];
    }

    /**
     * @return string
     */
    private static function guardBody(): string
    {
        return "# protected-media — travelling guard (the C23 lesson: a parent\n"
            . "# guard is not final). The shipped core configs deny this tree as\n"
            . "# defense in depth (MEDIA-02); this file is the layer that travels\n"
            . "# with the tree itself. nginx ignores .htaccess — there the shipped\n"
            . "# core config (nginx.conf) carries the deny half.\n"
            . "Require all denied\n";
    }
}
