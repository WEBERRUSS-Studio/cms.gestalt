<?php

declare(strict_types=1);

/**
 * mcp — the panel's audit read surface (MCP-06, catalog §8).
 *
 * URL: extensions/mcp/panel-audit.php (a real file — no rewrite involved,
 * the password extension's api.php precedent). Single GET endpoint; every
 * other method is 405.
 *
 * The MCP-05 audit records — actor, tool, target, result, timestamp, the
 * catalog §8 shape verbatim — answered newest first, filterable by actor
 * (exact) and tool (case-insensitive substring), paginated under the house
 * cap. This is the review record a human holds before publishing an agent's
 * draft: who called what, against what, and what the surface decided.
 *
 * The gate is user.manage: MCP access administration is user management,
 * and the audit is the review record of that access (named in the PR).
 * The switch contract holds: deactivated = inert (404), as the protocol
 * endpoint answers it.
 *
 * Never content bodies, never field values, never token material — the
 * records carry names and ids only (catalog §8); the reader shapes, it does
 * not widen.
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/audit.php';

use gestalt\Auth;
use gestalt\ExtensionManager;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Switch contract (Decision 0019): deactivated = inert.
if (!ExtensionManager::instance()->isExtensionActiveForUser('mcp')) {
    jsonApiResponse(['success' => false, 'message' => 'Not found.'], 404);
}

Auth::requirePermission('user.manage');

$records = mcp_audit_records();

// Filters: both case-insensitive substrings — the reviewer remembers
// "entry", not "create_entry_draft", and types a username fragment, not
// always the full id. The records carry names and ids only (catalog §8);
// the filter narrows, it does not reinterpret.
$actor = trim((string) ($_GET['actor'] ?? ''));
$tool = trim((string) ($_GET['tool'] ?? ''));
if ($actor !== '') {
    $needleActor = mb_strtolower($actor);
    $records = array_values(array_filter(
        $records,
        static fn (array $record): bool => str_contains(
            mb_strtolower((string) ($record['actor'] ?? '')),
            $needleActor
        )
    ));
}
if ($tool !== '') {
    $needleTool = mb_strtolower($tool);
    $records = array_values(array_filter(
        $records,
        static fn (array $record): bool => str_contains(
            mb_strtolower((string) ($record['tool'] ?? '')),
            $needleTool
        )
    ));
}

// Newest first: the store answers in append order; the review surface
// inverts it (the last append leads).
$records = array_reverse($records);

// Pagination under the house cap: default 50, hard ceiling 100.
$total = count($records);
$perPage = (int) ($_GET['limit'] ?? 50);
$perPage = max(1, min(100, $perPage));
$pageCount = max(1, (int) ceil($total / $perPage));
$page = max(1, min($pageCount, (int) ($_GET['page'] ?? 1)));
$records = array_slice($records, ($page - 1) * $perPage, $perPage);

jsonApiResponse([
    'success' => true,
    'records' => $records,
    'pagination' => [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $pageCount,
    ],
]);
