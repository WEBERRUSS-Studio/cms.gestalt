<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\utils\EditClaims;

/**
 * gestalt - API Entries Claim (EDT-01, Decision 0074)
 *
 * Advisory presence for one entry: claim/heartbeat/takeover/release. The
 * gate is the save's gate (entry.edit + the collection resource + CSRF),
 * because a claim is only ever read through the editor door. It never
 * touches the save path: the 0063 merge stays the collision authority.
 * The answer carries the live claim list, so the banner and the heartbeat
 * share one round trip.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

Auth::requirePermission('entry.edit');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiError('Method not allowed.', 405);
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = validateEntryId((string) $request->post('entryId', ''));
if ($collectionName === '' || $entryId === null || $entryId === '') {
    jsonApiError('Invalid claim target.', 400);
}

Auth::requireResourcePermission('collection', $collectionName);

// Heartbeats are one POST per 30 s per open editor; this budget stays far
// above honest traffic while a scripted claim storm still hits a ceiling.
if (!RateLimiter::attempt('entry-claim', 120, 60)) {
    jsonApiError('Too many requests.', 429);
}

$user = (string) (Auth::username() ?? '');
$action = (string) $request->post('action', 'claim');

$claims = $action === 'release'
    ? EditClaims::release('entry', $entryId, $user)
    : EditClaims::claim('entry', $entryId, $user, $action === 'takeover');

jsonApiResponse([
    'success' => true,
    'self' => $user,
    'ttl' => EditClaims::ttl(),
    'claims' => array_map(
        static fn (string $who, array $claim): array => ['user' => $who] + $claim,
        array_keys($claims),
        $claims
    ),
]);
