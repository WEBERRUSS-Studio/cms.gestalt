<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\LocaleConfig;
use gestalt\Log;
use gestalt\Request;
use gestalt\Response;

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
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Require authentication (Admin only for translation management)
Auth::requirePermission('site.settings');

try {
    $request = Request::create();

    // Get source locale (reference) and target locale to compare
    $sourceLocale = $request->get('source', null);
    $targetLocale = $request->get('target', null);

    // Load configuration
    $config = (include site_config_file());

    Response::json(LocaleConfig::diff(
        $config,
        is_string($sourceLocale) ? $sourceLocale : null,
        is_string($targetLocale) ? $targetLocale : null
    ))->send();

} catch (Exception $e) {
    // Log error internally, return generic message externally
    Log::error('Translation Diff API Error: ' . $e->getMessage());

    Response::json([
        'success' => false,
        'error' => 'Failed to compare translations.',
    ], 500)->send();
}
