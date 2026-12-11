<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\LocaleConfig;
use gestalt\Log;
use gestalt\Request;

/**
 * gestalt - API Translation Diff
 *
 * Compares translation files between locales to identify missing keys.
 * Used by the translation dashboard to track coverage and completeness.
 *
 * The comparison and coverage rules live in core/i18n/locale-config.php
 * (PILLAR-07 wave 2). This endpoint keeps the URL, the gate, the request
 * reading and the response envelope. A non-string source/target is normalized
 * to absent here: in the rules an unusable value behaves exactly like a
 * missing one (it fails the availability check and falls back), and that
 * equivalence is this endpoint's, kept.
 *
 * Emission: Decision 0052's single path (jsonApi* helpers) — status, headers
 * and encoding in one call; the manual cache headers are gone (the session
 * limiter and the helpers cover every path, gate refusals included).
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

// Require authentication (Admin only for translation management)
Auth::requirePermission('site.settings');

try {
    $request = Request::create();

    // Get source locale (reference) and target locale to compare
    $sourceLocale = $request->get('source', null);
    $targetLocale = $request->get('target', null);

    // Load configuration
    $config = (include site_config_file());

    jsonApiResponse(LocaleConfig::diff(
        $config,
        is_string($sourceLocale) ? $sourceLocale : null,
        is_string($targetLocale) ? $targetLocale : null
    ));

} catch (Exception $e) {
    // Log error internally, return generic message externally
    Log::error('Translation Diff API Error: ' . $e->getMessage());

    jsonApiResponse([
        'success' => false,
        'error' => 'Failed to compare translations.',
    ], 500);
}
