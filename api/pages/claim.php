<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\utils\EditClaims;

/**
 * gestalt - API Pages Claim (EDT-01, Decision 0074)
 *
 * The page-side twin of api/entries/claim.php: advisory presence with the
 * page editor's own gate (page.edit + the page resource + CSRF). Presence
 * informs; it never gates a save (Decision 0063 stays the authority).
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

Auth::requirePermission('page.edit');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiError('Method not allowed.', 405);
}

Csrf::require();

$slug = Sanitizer::slug($request->post('slug', ''));
if ($slug === '') {
    jsonApiError('Invalid claim target.', 400);
}

Auth::requireResourcePermission('page', $slug);

if (!RateLimiter::attempt('page-claim', 120, 60)) {
    jsonApiError('Too many requests.', 429);
}

$user = (string) (Auth::username() ?? '');
$action = (string) $request->post('action', 'claim');

$claims = $action === 'release'
    ? EditClaims::release('page', $slug, $user)
    : EditClaims::claim('page', $slug, $user, $action === 'takeover');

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
