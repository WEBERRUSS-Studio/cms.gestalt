<?php

declare(strict_types=1);

/**
 * gestalt - API Translation Diff
 *
 * Compares translation files between locales to identify missing keys.
 * Used by the translation dashboard to track coverage and completeness.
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
    $config = (include SITE_DIR . '/config.php');
    $availableLocales = $config['locale']['available_locales'] ?? ['en'];
    $defaultLocale = $config['locale']['default_locale'] ?? 'en';

    // Default source to default locale if not specified
    if ($sourceLocale === null || !in_array($sourceLocale, $availableLocales)) {
        $sourceLocale = $defaultLocale;
    }

    // Load source translations (reference)
    $sourceFile = SITE_DIR . '/translations/' . $sourceLocale . '.json';
    $sourceTranslations = [];
    
    if (file_exists($sourceFile)) {
        $content = file_get_contents($sourceFile);
        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            $sourceTranslations = $decoded;
        }
    }

    // If target specified, compare against it
    if ($targetLocale !== null && in_array($targetLocale, $availableLocales)) {
        $targetFile = SITE_DIR . '/translations/' . $targetLocale . '.json';
        $targetTranslations = [];
        
        if (file_exists($targetFile)) {
            $content = file_get_contents($targetFile);
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $targetTranslations = $decoded;
            }
        }

        // Find missing keys in target
        $missingKeys = [];
        foreach ($sourceTranslations as $key => $value) {
            if (!isset($targetTranslations[$key])) {
                $missingKeys[] = [
                    'key' => $key,
                    'source_value' => $value,
                ];
            }
        }

        // Find extra keys in target (not in source)
        $extraKeys = [];
        foreach ($targetTranslations as $key => $value) {
            if (!isset($sourceTranslations[$key])) {
                $extraKeys[] = [
                    'key' => $key,
                    'target_value' => $value,
                ];
            }
        }

        // Calculate coverage
        $totalKeys = count($sourceTranslations);
        $translatedKeys = count($targetTranslations) - count($extraKeys);
        $coveragePercent = $totalKeys > 0 ? round(($translatedKeys / $totalKeys) * 100, 1) : 0;

        Response::json([
            'success' => true,
            'data' => [
                'source_locale' => $sourceLocale,
                'target_locale' => $targetLocale,
                'total_keys' => $totalKeys,
                'translated_keys' => max(0, $translatedKeys),
                'missing_count' => count($missingKeys),
                'extra_count' => count($extraKeys),
                'coverage_percent' => $coveragePercent,
                'missing' => $missingKeys,
                'extra' => $extraKeys,
            ],
        ])->send();
    } else {
        // No target specified - return diff for all locales against source
        $allDiffs = [];
        
        foreach ($availableLocales as $locale) {
            if ($locale === $sourceLocale) continue;

            $targetFile = SITE_DIR . '/translations/' . $locale . '.json';
            $targetTranslations = [];
            
            if (file_exists($targetFile)) {
                $content = file_get_contents($targetFile);
                $decoded = json_decode($content, true);
                if (is_array($decoded)) {
                    $targetTranslations = $decoded;
                }
            }

            // Find missing keys
            $missingCount = 0;
            foreach ($sourceTranslations as $key => $value) {
                if (!isset($targetTranslations[$key])) {
                    $missingCount++;
                }
            }

            $totalKeys = count($sourceTranslations);
            $translatedKeys = count(array_intersect_key($sourceTranslations, $targetTranslations));
            $coveragePercent = $totalKeys > 0 ? round(($translatedKeys / $totalKeys) * 100, 1) : 0;

            $allDiffs[] = [
                'locale' => $locale,
                'total_keys' => $totalKeys,
                'translated_keys' => max(0, $translatedKeys),
                'missing_count' => $missingCount,
                'coverage_percent' => $coveragePercent,
            ];
        }

        Response::json([
            'success' => true,
            'data' => [
                'source_locale' => $sourceLocale,
                'locales' => $allDiffs,
            ],
        ])->send();
    }

} catch (Exception $e) {
    // Log error internally, return generic message externally
    Log::error('Translation Diff API Error: ' . $e->getMessage());

    Response::json([
        'success' => false,
        'error' => 'Failed to compare translations.',
    ], 500)->send();
}
