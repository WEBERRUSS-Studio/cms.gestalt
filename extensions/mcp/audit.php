<?php

declare(strict_types=1);

/**
 * mcp — the audit mechanism (MCP-05, catalog §8).
 *
 * Every tools/call that reaches dispatch is recorded: the actor (the token's
 * user id), the tool, the target (names and ids only), the result (success
 * or the refusal name) and the timestamp. Never content bodies, never field
 * values, never token material (catalog §8 — the shape is normed there, the
 * mechanism is this row's).
 *
 * The store is an append-only JSONL file under CONTENT_DIR — the operational-
 * store precedent (content/api_tokens.json): confidential by the shipped
 * deny rules, gitignored like its neighbour. JSONL because an audit history
 * appends; it is never rewritten.
 *
 * The recorder is a shutdown function: jsonApiResponse/jsonApiError are
 * `never` (they exit), so the outcome is final by shutdown. The result
 * defaults to 'permission' — the surface gates refuse before any handler
 * names one — and every handler that exits or returns names its own outcome
 * (mcp_audit_set_result). Calls refused before dispatch (the protocol, the
 * rate bucket) are not tool calls yet and stay with the rate limiter and
 * the logs — named in the PR.
 */

use gestalt\Auth;

/**
 * The audit store path: CONTENT_DIR/mcp_audit.jsonl — the neighbour of the
 * token store (the same confidential, gitignored home).
 */
function mcp_audit_store_path(): string
{
    $base = defined('CONTENT_DIR') ? CONTENT_DIR : (defined('BASE_PATH') ? BASE_PATH : '');

    return $base . '/mcp_audit.jsonl';
}

/**
 * The actor of the current call (catalog §8: the token's user id; a
 * session-authenticated call names its username — the endpoint serves both).
 */
function mcp_audit_actor(): string
{
    if (Auth::isApiTokenAuth()) {
        $token = Auth::apiToken();
        if ($token !== null && $token->getUserId() !== '') {
            return $token->getUserId();
        }
    }
    $user = Auth::user();

    return (string) ($user['username'] ?? 'anonymous');
}

/**
 * The current call's audit state. Patched by mcp_audit_set_result at the
 * known outcome points; read by the shutdown recorder.
 *
 * @param array<string, mixed>|null $patch
 * @return array<string, mixed>
 */
function mcp_audit_state(?array $patch = null): array
{
    static $state = [];
    if ($patch !== null) {
        $state = array_merge($state, $patch);
    }

    return $state;
}

/**
 * Name the current call's result. Handlers name their outcomes ('ok',
 * 'validation', 'published_target', 'not_found', ...); a result left at the
 * default falls back to the HTTP status at shutdown.
 */
function mcp_audit_set_result(string $result): void
{
    mcp_audit_state(['result' => $result]);
}

/**
 * Begin the audit of one tools/call: the state defaults to 'permission'
 * (the surface gates refuse before anything names one) and the shutdown
 * recorder writes the record whatever the response did.
 *
 * @param array<string, mixed> $target
 */
function mcp_audit_begin(string $actor, string $tool, array $target): void
{
    mcp_audit_state(['actor' => $actor, 'tool' => $tool, 'target' => $target, 'result' => 'permission']);
    register_shutdown_function(static function (): void {
        $state = mcp_audit_state();
        $result = (string) ($state['result'] ?? 'permission');
        if ($result === 'permission') {
            // Unnamed: a gate refusal (403) keeps its name; any other exit
            // without a named outcome is an unnamed refusal of its status.
            $status = http_response_code() ?: 403;
            $result = $status === 403 ? 'permission' : 'refused:' . $status;
        }
        mcp_audit_record(
            (string) ($state['actor'] ?? 'anonymous'),
            (string) ($state['tool'] ?? ''),
            is_array($state['target'] ?? null) ? $state['target'] : [],
            $result
        );
    });
}

/**
 * The audit target (catalog §8: names and ids — collection, slug, locale,
 * file). Never field values, never bodies: the identity keys the arguments
 * carry, nothing else, capped at a sane length.
 *
 * @param array<string, mixed> $args
 * @return array<string, string>
 */
function mcp_audit_target(array $args): array
{
    $target = [];
    foreach (['collection', 'slug', 'locale', 'file'] as $key) {
        if (isset($args[$key]) && is_scalar($args[$key])) {
            $target[$key] = mb_substr((string) $args[$key], 0, 128);
        }
    }

    return $target;
}

/**
 * Append one record. The audit never breaks a call: a store it cannot write
 * is logged, not thrown.
 *
 * @param array<string, string> $target
 */
function mcp_audit_record(string $actor, string $tool, array $target, string $result): void
{
    $record = [
        'ts' => date('c'),
        'actor' => $actor,
        'tool' => $tool,
        'target' => $target,
        'result' => $result,
    ];
    $line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($line === false) {
        error_log('[gestalt] MCP audit: record could not be encoded');

        return;
    }
    $path = mcp_audit_store_path();
    $handle = @fopen($path, 'a');
    if ($handle === false) {
        error_log('[gestalt] MCP audit: cannot open ' . $path . ' for append');

        return;
    }
    if (flock($handle, LOCK_EX)) {
        fwrite($handle, $line . "\n");
        flock($handle, LOCK_UN);
    }
    fclose($handle);
    @chmod($path, 0600);
}

/**
 * The recorded history, in append order — the store's truth; a reader orders
 * it for its own surface (MCP-06's panel read answers newest first). A line
 * that is not a record is skipped: the store is append-only and a hand-edit
 * or a truncated write must not take the review surface down (the token
 * store's own stance on a disagreeing file).
 *
 * @return list<array<string, mixed>>
 */
function mcp_audit_records(): array
{
    $path = mcp_audit_store_path();
    if (!is_file($path)) {
        return [];
    }
    $raw = (string) file_get_contents($path);
    $records = [];
    foreach (preg_split('/\R/', trim($raw)) ?: [] as $line) {
        if (trim($line) === '') {
            continue;
        }
        $decoded = json_decode($line, true);
        if (is_array($decoded)) {
            $records[] = $decoded;
        }
    }

    return $records;
}