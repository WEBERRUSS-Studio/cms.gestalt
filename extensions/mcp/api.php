<?php

declare(strict_types=1);

/**
 * mcp — the MCP editorial interface endpoint (MCP-02, Decision 0056).
 *
 * URL: extensions/mcp/api.php (a real file — no rewrite involved, the
 * webhooks precedent). Single POST endpoint; every other method is 405.
 *
 * Protocol: Streamable HTTP, revision 2026-07-28 pinned (the current MCP
 * revision — stateless: no initialize handshake, version per request).
 * Method subset: server/discover, tools/list, tools/call. The read-tool
 * registry (catalog §4) lives in tools.php: tools/list answers it filtered
 * by the caller's surface permission, tools/call dispatches it.
 *
 * Gate status (ship checklist rule 2), in order:
 *   1. POST only                                           → 405
 *   2. switch contract (Decision 0019): deactivated = inert → 404
 *   3. MCP-Protocol-Version header, refused by name        → 400
 *   4. Origin, when present, must be this server           → 403
 *   5. Auth + the MCP surface: the caller must hold at least
 *      one MCP permission (scope ∩ role, Decision 0056;
 *      MCP-03 widened the pair)                           → 401 / 403
 *   6. MCP tokens must carry a finite expiry (Decision 0056) —
 *      creation and rotation refuse it (ApiTokenManager); this
 *      gate covers tokens the store already holds         → 403
 *   7. the endpoint's own rate-limit bucket               → 429
 *   8. Mcp-Method / Mcp-Name headers, matching the body   → 400
 *   9. per tool (catalog §2/§4/§7): the tool's surface
 *      permission gates tools/call by name; the tool's
 *      domain permission (the bound user's role read
 *      permission) is checked before the handler runs    → 403
 *
 * Expired/revoked/unknown tokens fail at gate 5 — before any dispatch, in
 * the house error shape; a refusal at the HTTP layer never carries a
 * JSON-RPC envelope (docs/mcp-tool-catalog.md §7, the normed table).
 *
 * NOT listed in any public_paths — the Password Gate fronts frontend pages
 * only (panel and API carry their own logins, the password extension's own
 * words); this endpoint carries its own auth, and an anonymous request is
 * refused before any tool dispatch.
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/tools.php';
require_once __DIR__ . '/analysis.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/writes.php';
require_once __DIR__ . '/writes-entries.php';
require_once __DIR__ . '/writes-pages.php';

use gestalt\Auth;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;

/** The pinned protocol revision (catalog §3). */
const MCP_PROTOCOL_VERSION = '2026-07-28';

/** The permission namespace this endpoint owns (Decision 0056). */
const MCP_PERMISSION_NAMESPACE = 'mcp.';

/** The rate-limit bucket of this endpoint (the webhooks precedent's shape). */
const MCP_RATE_BUCKET = 'mcp:call';

/**
 * A JSON-RPC error envelope. `$withId` false answers the catalog's "error
 * without id" shape (a foreign Origin).
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function mcp_error_envelope(mixed $id, int $code, string $message, array $data = [], bool $withId = true): array
{
    $envelope = ['jsonrpc' => '2.0'];
    if ($withId) {
        $envelope['id'] = $id;
    }
    $envelope['error'] = ['code' => $code, 'message' => $message];
    if ($data !== []) {
        $envelope['error']['data'] = $data;
    }

    return $envelope;
}

/**
 * The JSON-RPC payload: the JSON request body (a real SAPI), or the parsed
 * form body. The CLI test harness delivers its body as $_POST — php://input
 * is not readable from a piped stdin under the CLI SAPI (measured) — and
 * the panel's FormData transport carries JSON the same way (the dual shape
 * ApiTokenManager::parsePermissions normalises). A JSON body on a real SAPI
 * never populates $_POST, so the two shapes cannot collide on one request.
 *
 * @return array<string, mixed>
 */
function mcp_payload(): array
{
    // json() returns the parsed JSON body or [] — its declared type is
    // array (Request::$jsonBody), so the check below is the emptiness
    // check, not a type check. The form fallback covers the CLI test
    // transport and FormData-style posts ($_POST is array by nature).
    $json = Request::create()->json();
    if ($json !== []) {
        return $json;
    }

    return $_POST;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// 2. Switch contract (Decision 0019): deactivated = inert. Discovery is the
// endpoint's own cost — API requests never run the frontend loader (the
// extension runtime is discovered by index.php only; measured).
$extensions = ExtensionManager::instance();
$extensions->discover();
if (!$extensions->isExtensionActiveForUser('mcp')) {
    jsonApiResponse(['success' => false, 'message' => 'Not found.'], 404);
}

// 3. Protocol version, by name (catalog §3): the header is required; a
// legacy handshake-era client is refused with the supported list.
$version = (string) ($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? '');
if ($version !== MCP_PROTOCOL_VERSION) {
    jsonApiResponse(
        mcp_error_envelope(null, -32600, 'UnsupportedProtocolVersionError', [
            'supported' => [MCP_PROTOCOL_VERSION],
            'received' => $version,
        ]),
        400
    );
}

// 4. Origin: server-to-server clients send none; a browser-shaped request's
// Origin must be this server (the DNS-rebinding guard).
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $self = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($origin !== $self) {
        jsonApiResponse(mcp_error_envelope(null, -32020, 'HeaderMismatch: Origin', [], false), 403);
    }
}

// 5. Auth + the MCP surface: the endpoint opens to any MCP scope — the
// caller must hold at least one MCP permission, token scope ∩ the bound
// user's role (Decision 0056; MCP-03 widened the pair to the role ladder).
// Refused before any dispatch — expired/revoked/unknown tokens answer the
// house 401, a caller holding no MCP name the house 403. The per-tool
// surface permission (catalog §2) gates tools/list and tools/call below.
Auth::require();
if (!Auth::hasPermission('mcp.read') && !Auth::hasPermission('mcp.draft.write')) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Access denied. This endpoint requires an MCP permission '
            . '(mcp.read or mcp.draft.write).',
    ], 403);
}

// 6. The namespace's own rule, at the surface: a token carrying an mcp.*
// permission must have a finite expiry (Decision 0056). Creation and
// rotation refuse it (ApiTokenManager); this gate covers the tokens the
// store already holds — an older build, a hand-edit.
if (Auth::isApiTokenAuth()) {
    $token = Auth::apiToken();
    if ($token !== null) {
        $carriesMcpScope = false;
        foreach ($token->getPermissions() as $permission) {
            if (str_starts_with((string) $permission, MCP_PERMISSION_NAMESPACE)) {
                $carriesMcpScope = true;
                break;
            }
        }
        if ($carriesMcpScope && $token->getExpiresAt() <= 0) {
            jsonApiResponse([
                'success' => false,
                'message' => 'MCP tokens must carry a finite expiry — '
                    . 'rotate this token with an expiry to use the endpoint.',
            ], 403);
        }
    }
}

// 7. The endpoint's own bucket (the bootstrap's global per-path limit stays
// on top of it — defense in depth, measured in the endpoint's pins).
// PRD-06 (issue #578): the house shape for real — the same headers every
// limiter answer carries and the ONE envelope body. checkBucket is the
// named-bucket twin of check(): the bucket (key, 30/60) is unchanged.
$mcpRate = RateLimiter::checkBucket(MCP_RATE_BUCKET, 30, 60);
RateLimiter::applyHeaders($mcpRate);
if (!$mcpRate['allowed']) {
    jsonApiError('Rate limited, slow down.', 429);
}

// 8. The body and the method headers (catalog §3): Mcp-Method must match
// the request method; the body's protocol version, when it carries one,
// must match the header.
$payload = mcp_payload();
if ($payload === []) {
    jsonApiResponse(mcp_error_envelope(null, -32600, 'Invalid Request'), 400);
}

$id = $payload['id'] ?? null;
$mcpMethod = (string) ($payload['method'] ?? '');
$methodHeader = (string) ($_SERVER['HTTP_MCP_METHOD'] ?? '');

if ($mcpMethod === '' || $methodHeader !== $mcpMethod) {
    jsonApiResponse(
        mcp_error_envelope($id, -32020, 'HeaderMismatch: Mcp-Method must match the request method'),
        400
    );
}

$bodyVersion = $payload['protocolVersion']
    ?? $payload['io.modelcontextprotocol/protocolVersion']
    ?? null;
if ($bodyVersion !== null && $bodyVersion !== MCP_PROTOCOL_VERSION) {
    jsonApiResponse(
        mcp_error_envelope($id, -32600, 'UnsupportedProtocolVersionError', [
            'supported' => [MCP_PROTOCOL_VERSION],
            'received' => $bodyVersion,
        ]),
        400
    );
}

// Dispatch — the registry arrives with MCP-03.
if ($mcpMethod === 'server/discover') {
    jsonApiResponse([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => [
            'protocolVersion' => MCP_PROTOCOL_VERSION,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => [
                'name' => 'cms.gestalt',
                'title' => 'cms.gestalt',
                'version' => defined('GESTALT_VERSION') ? GESTALT_VERSION : '',
            ],
        ],
    ]);
}

if ($mcpMethod === 'tools/list') {
    // Scope-filtered (criterion 4): a tool is listed only when the caller
    // holds its surface permission. A draft-write-only token sees no read
    // tools — and is refused if it calls one by name (below).
    $tools = [];
    foreach (mcp_registry() as $name => $tool) {
        if (!Auth::hasPermission((string) $tool['permission'])) {
            continue;
        }
        $tools[] = [
            'name' => $name,
            'description' => $tool['description'],
            'inputSchema' => $tool['inputSchema'],
        ];
    }
    jsonApiResponse([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => ['tools' => $tools, 'nextCursor' => null],
    ]);
}

if ($mcpMethod === 'tools/call') {
    $toolName = (string) ($payload['params']['name'] ?? '');
    $nameHeader = (string) ($_SERVER['HTTP_MCP_NAME'] ?? '');
    if ($toolName === '' || $nameHeader !== $toolName) {
        jsonApiResponse(
            mcp_error_envelope($id, -32020, 'HeaderMismatch: Mcp-Name must match the called tool'),
            400
        );
    }
    $tool = mcp_registry()[$toolName] ?? null;
    if ($tool === null) {
        // Catalog §7: a tool absent from the catalog answers -32602, by name.
        jsonApiResponse(mcp_error_envelope($id, -32602, 'Unknown tool: ' . $toolName), 400);
    }
    // 9a. The tool's surface permission (catalog §2): listed only with it,
    // called only with it — a draft-write-only token is refused by name.
    // The audit begins before the gates (criterion 4: every call, refusals
    // included): the default result 'permission' names a gate refusal; the
    // shutdown recorder writes whatever the response did.
    $arguments = $payload['params']['arguments'] ?? [];
    if (!is_array($arguments)) {
        $arguments = [];
    }
    mcp_audit_begin(mcp_audit_actor(), $toolName, mcp_audit_target($arguments));
    if (!Auth::hasPermission((string) $tool['permission'])) {
        mcp_refuse('Access denied. The tool ' . $toolName . ' requires the '
            . $tool['permission'] . ' permission.');
    }
    // 9b. The tool's domain permission: the bound user's role permission
    // through the same intersection (criterion 4) — MCP is not a weaker
    // gate than the panel.
    if (!Auth::hasPermission((string) $tool['domain'])) {
        mcp_refuse('Access denied. The tool ' . $toolName . ' requires the '
            . $tool['domain'] . ' permission.');
    }
    $result = ($tool['handler'])($arguments);
    // The audit result (catalog §8): a handler that named its outcome keeps
    // the name; an unnamed return is the call's answer — 'ok' when it went
    // through, 'refused' when the result carries isError.
    if ($result['isError'] ?? false) {
        if ((string) (mcp_audit_state()['result'] ?? '') === 'permission') {
            mcp_audit_set_result('refused');
        }
    } else {
        mcp_audit_set_result('ok');
    }
    jsonApiResponse([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => $result,
    ]);
}

jsonApiResponse(mcp_error_envelope($id, -32601, 'Method not found'), 404);