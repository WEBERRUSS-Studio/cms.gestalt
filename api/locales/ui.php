<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Locale;
use gestalt\Log;
use gestalt\Request;
use gestalt\Response;
use gestalt\Translator;

/**
 * gestalt - API UI Translations
 *
 * Returns translation strings for the admin panel UI.
 * Loads from panel/translations/{locale}.json with fallback support - the panel
 * catalog is the panel's own table, so the browser is not shipped the site copy
 * it never renders (and the site is not shipped the admin vocabulary).
 *
 * The fallback chain itself lives in Translator::catalogWithFallback()
 * (PILLAR-07 wave 2). This endpoint keeps the URL, the gate, the locale
 * validation against the configuration, the locale list, the cache-busting
 * version and the nesting i18n.js expects.
 *
 * Imported explicitly rather than relying on the api/bootstrap.php alias:
 * ext-intl occupies the global name `Locale`, which would have sent
 * Locale::detect() to the internal class.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Require authentication
Auth::requirePermission('page.view');

try {
    $request = Request::create();

    // Get requested locale from query parameter or use detected locale
    $locale = $request->get('locale', Locale::detect());

    // Fallback to default locale if invalid
    $availableLocales = config('locale.available_locales', ['en']);
    $defaultLocale = config('locale.default_locale', 'en');
    $fallbackLocale = config('locale.fallback_locale', $defaultLocale);

    if (!in_array($locale, $availableLocales, true)) {
        $locale = $defaultLocale;
    }

    // The catalog and its fallback chain: keys the requested locale does not
    // have are filled from the fallback catalog and reported back.
    $loaded = Translator::catalogWithFallback(PANEL_DIR . '/translations/', $locale, $fallbackLocale);
    $translations = $loaded['catalog'];
    $fallbackFullTranslations = $loaded['fallback'];

    // Get display names for locales
    $displayNames = config('locale.display_names', []);
    $locales = [];
    foreach ($availableLocales as $code) {
        $locales[] = [
            'code' => $code,
            'name' => $displayNames[$code] ?? $code,
            'is_default' => $code === $defaultLocale,
        ];
    }

    // Calculate version based on the latest modification time of any translation file
    $version = 0;
    $files = array_merge(
        glob(SITE_DIR . '/translations/*.json') ?: [],
        glob(PANEL_DIR . '/translations/*.json') ?: []
    );
    foreach ($files as $file) {
        $mtime = filemtime($file);
        if ($mtime > $version) {
            $version = $mtime;
        }
    }

    // Nest translations by locale code — i18n.js expects { locale: { key: value } }
    $nestedTranslations = [];
    $nestedTranslations[$locale] = $translations;
    if ($locale !== $fallbackLocale && !empty($fallbackFullTranslations)) {
        $nestedTranslations[$fallbackLocale] = $fallbackFullTranslations;
    }

    Response::json([
        'success' => true,
        'data' => [
            'locale' => $locale,
            'translations' => $nestedTranslations,
            'locales' => $locales,
            'default_locale' => $defaultLocale,
            'fallback_locale' => $fallbackLocale,
            'using_fallback_for' => $loaded['from_fallback'],
            'version' => $version,
        ],
    ])->send();

} catch (Exception $e) {
    // Log error internally, return generic message externally
    Log::error('UI Translations API Error: ' . $e->getMessage());

    Response::json([
        'success' => false,
        'error' => 'Failed to load translations.',
    ], 500)->send();
}
