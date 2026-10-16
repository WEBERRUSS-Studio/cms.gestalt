<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Cache;
use gestalt\Csrf;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Validator;

/**
 * gestalt - API Locales
 *
 * Returns available locales and current locale configuration.
 * Supports POST to add, remove, set default/fallback, or update all locales.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Require authentication
Auth::requirePermission('page.view');

try {
    // Handle POST - update locale configuration
    $request = Request::create();
    if ($request->method() === 'POST') {
        $action = Sanitizer::string($request->post('action', ''));

        // Setting the UI locale is a per-user preference — only requires page.view
        if ($action === 'set') {
            Csrf::require();
            $config = (include site_config_file());
            $result = handleSetLocale($config, $request);
            http_response_code($result['status'] ?? 200);
            echo json_encode($result);
            exit;
        }

        // All other actions modify site config — require admin permission
        Auth::requirePermission('site.settings');
        Csrf::require();

        // C20 (the read-modify-write race C17 closed for the auth writers):
        // the config used to be read at the top of this file and the whole
        // document written back here — a user created by a concurrent request
        // in between was silently discarded. withSiteConfigLock() holds the
        // <config>.lock across read, edit and write; a mutator returning
        // false tells it to leave the file untouched.
        $result = null;
        $written = withSiteConfigLock(function (array &$config) use ($action, $request, &$result): mixed {
            switch ($action) {
                case 'add':
                    $result = handleAddLocale($config, $request);
                    break;

                case 'remove':
                    $result = handleRemoveLocale($config, $request);
                    break;

                case 'set-default':
                    $result = handleSetDefaultLocale($config, $request);
                    break;

                case 'set-fallback':
                    $result = handleSetFallbackLocale($config, $request);
                    break;

                case 'reorder':
                    $result = handleReorderLocales($config, $request);
                    break;

                case 'update-all':
                    $result = handleUpdateAllLocales($config, $request);
                    break;

                default:
                    // status 400 lives in the result: the http_response_code()
                    // call below is the only one that decides the response.
                    $result = [
                        'success' => false,
                        'message' => 'Invalid action. Must be: add, remove, set-default, set-fallback, update-all, set.',
                        'status' => 400
                    ];
            }

            return $result['success'] ? $result : false;
        });

        if ($result === null) {
            // withSiteConfigLock ran no mutator — the config file is gone.
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Failed to save locale configuration.'
            ]);
            exit;
        }

        if ($result['success'] && $written === false) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Failed to save locale configuration.'
            ]);
            exit;
        }

        if ($result['success']) {
            // Invalidate cache after config write to prevent stale data
            try {
                Cache::instance()->flush();
            } catch (\Throwable $e) {
                // Cache flush failure is non-fatal
            }

            // Reload locale configuration from the freshly written file
            $config = (include site_config_file());
            \gestalt\Locale::init($config['locale'] ?? []);
        }

        http_response_code($result['status'] ?? 200);
        echo json_encode($result);
        exit;
    }

    // GET - return locale configuration
    $config = (include site_config_file());
    $availableLocales = $config['locale']['available_locales'] ?? ['en'];
    $displayNames = $config['locale']['display_names'] ?? [];

    // First locale in the array is the default
    $defaultLocale = !empty($availableLocales) ? $availableLocales[0] : 'en';

    // The locale this user actually gets: URL prefix -> session -> browser -> default.
    // `handleSetLocale` writes the session, and api/locales/ui.php honours it when no
    // ?locale= is sent - but the panel boot always sent its own ?locale=, so this
    // answer existed and was never asked for (E36). It is part of the payload now so
    // the boot has one authoritative value instead of a client-side guess.
    \gestalt\Locale::init($config['locale'] ?? []);
    $detectedLocale = \gestalt\Locale::detect();

    $locales = [];
    foreach ($availableLocales as $index => $locale) {
        $locales[] = [
            'code' => $locale,
            'name' => $displayNames[$locale] ?? $locale,
            'is_default' => $index === 0,
        ];
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'locales' => $locales,
            'default_locale' => $defaultLocale,
            'locale' => $detectedLocale,
        ]
    ]);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}

/**
 * Handle adding a new locale.
 */
function handleAddLocale(array &$config, Request $request): array
{
    $locale = Sanitizer::string($request->post('locale', ''));
    $name = Sanitizer::string($request->post('name', ''));
    $setDefault = (bool) $request->post('set_default', false);

    // Validate locale code
    if (!Validator::matches($locale, '/^[a-z]{2}(-[a-zA-Z]{2,4})?$/')) {
        return [
            'success' => false,
            'message' => 'Invalid locale code. Must be a valid language code (e.g., en, de, fr-CA).',
            'status' => 400
        ];
    }

    // Check if locale already exists
    $availableLocales = $config['locale']['available_locales'] ?? ['en'];
    if (in_array($locale, $availableLocales, true)) {
        return [
            'success' => false,
            'message' => 'Locale already exists.',
            'status' => 400
        ];
    }

    // Add locale
    $availableLocales[] = $locale;
    $config['locale']['available_locales'] = $availableLocales;

    // Set display name if provided
    if ($name) {
        $config['locale']['display_names'][$locale] = $name;
    }

    // Optionally set as default locale
    if ($setDefault) {
        $config['locale']['default_locale'] = $locale;
        $config['locale']['fallback_locale'] = $locale;
    }

    return [
        'success' => true,
        'message' => 'Locale added successfully.',
        'data' => [
            'locale' => $locale,
            'name' => $name,
            'set_default' => $setDefault
        ]
    ];
}

/**
 * Handle removing a locale.
 */
function handleRemoveLocale(array &$config, Request $request): array
{
    $locale = Sanitizer::string($request->post('locale', ''));

    $availableLocales = $config['locale']['available_locales'] ?? ['en'];

    // First locale is the default - cannot remove it
    $defaultLocale = !empty($availableLocales) ? $availableLocales[0] : 'en';
    if ($locale === $defaultLocale) {
        return [
            'success' => false,
            'message' => 'Cannot remove the default locale (first in list).',
            'status' => 400
        ];
    }

    // Prevent removing the last locale
    if (count($availableLocales) <= 1) {
        return [
            'success' => false,
            'message' => 'Cannot remove the last locale.',
            'status' => 400
        ];
    }

    // Check if locale exists
    if (!in_array($locale, $availableLocales, true)) {
        return [
            'success' => false,
            'message' => 'Locale not found.',
            'status' => 404
        ];
    }

    // Remove locale
    $key = array_search($locale, $availableLocales, true);
    unset($availableLocales[$key]);
    $availableLocales = array_values($availableLocales);
    $config['locale']['available_locales'] = $availableLocales;

    // Remove display name if exists
    unset($config['locale']['display_names'][$locale]);

    return [
        'success' => true,
        'message' => 'Locale removed successfully.',
        'data' => [
            'locale' => $locale
        ]
    ];
}

/**
 * Handle reordering locales.
 */
function handleReorderLocales(array &$config, Request $request): array
{
    $orderRaw = $request->post('order', '[]');
    $order = json_decode($orderRaw, true);

    if (!is_array($order) || empty($order)) {
        return [
            'success' => false,
            'message' => 'Invalid order array.',
            'status' => 400
        ];
    }

    // Validate all codes exist in current config
    $current = $config['locale']['available_locales'] ?? [];
    if (count($order) !== count($current)) {
        return [
            'success' => false,
            'message' => 'Order array must contain all locales.',
            'status' => 400
        ];
    }

    foreach ($order as $code) {
        if (!in_array($code, $current, true)) {
            return [
                'success' => false,
                'message' => "Unknown locale: {$code}",
                'status' => 400
            ];
        }
    }

    // Apply new order - first becomes default; keep default_locale in sync
    $config['locale']['available_locales'] = $order;
    $config['locale']['default_locale'] = $order[0];
    $config['locale']['fallback_locale'] = $order[0];

    return [
        'success' => true,
        'message' => 'Locale order updated.',
        'data' => ['order' => $order, 'default_locale' => $order[0]]
    ];
}

/**
 * Handle setting the default locale.
 */
function handleSetDefaultLocale(array &$config, Request $request): array
{
    $locale = Sanitizer::string($request->post('locale', ''));

    $availableLocales = $config['locale']['available_locales'] ?? ['en'];

    // Check if locale exists
    if (!in_array($locale, $availableLocales, true)) {
        return [
            'success' => false,
            'message' => 'Locale not found. Add it first.',
            'status' => 400
        ];
    }

    $config['locale']['default_locale'] = $locale;

    return [
        'success' => true,
        'message' => 'Default locale updated.',
        'data' => [
            'default_locale' => $locale
        ]
    ];
}

/**
 * Handle setting the fallback locale.
 */
function handleSetFallbackLocale(array &$config, Request $request): array
{
    $locale = Sanitizer::string($request->post('locale', ''));

    $availableLocales = $config['locale']['available_locales'] ?? ['en'];

    // Check if locale exists
    if (!in_array($locale, $availableLocales, true)) {
        return [
            'success' => false,
            'message' => 'Locale not found. Add it first.',
            'status' => 400
        ];
    }

    $config['locale']['fallback_locale'] = $locale;

    return [
        'success' => true,
        'message' => 'Fallback locale updated.',
        'data' => [
            'fallback_locale' => $locale
        ]
    ];
}

/**
 * Handle updating all locales at once.
 */
function handleUpdateAllLocales(array &$config, Request $request): array
{
    $localesRaw = $request->post('locales', '[]');
    $locales = json_decode($localesRaw, true);
    $defaultLocale = Sanitizer::string($request->post('default_locale', 'en'));
    $fallbackLocale = Sanitizer::string($request->post('fallback_locale', 'en'));

    // Validate locales array
    if (!is_array($locales) || empty($locales)) {
        return [
            'success' => false,
            'message' => 'At least one locale is required.',
            'status' => 400
        ];
    }

    // Validate each locale entry
    $localeCodes = [];
    $displayNames = [];

    foreach ($locales as $entry) {
        if (!isset($entry['code']) || !isset($entry['name'])) {
            return [
                'success' => false,
                'message' => 'Each locale must have a code and name.',
                'status' => 400
            ];
        }

        $code = Sanitizer::string($entry['code']);
        $name = Sanitizer::string($entry['name']);

        // Validate locale code format
        if (!Validator::matches($code, '/^[a-z]{2}(-[a-zA-Z]{2,4})?$/')) {
            return [
                'success' => false,
                'message' => "Invalid locale code: {$code}. Must be a valid language code (e.g., en, de, fr-CA).",
                'status' => 400
            ];
        }

        $localeCodes[] = $code;
        $displayNames[$code] = $name;
    }

    // Validate default and fallback are in the list
    if (!in_array($defaultLocale, $localeCodes, true)) {
        return [
            'success' => false,
            'message' => 'Default locale must be one of the configured locales.',
            'status' => 400
        ];
    }

    if (!in_array($fallbackLocale, $localeCodes, true)) {
        return [
            'success' => false,
            'message' => 'Fallback locale must be one of the configured locales.',
            'status' => 400
        ];
    }

    // Update config
    $config['locale']['available_locales'] = $localeCodes;
    $config['locale']['display_names'] = $displayNames;
    $config['locale']['default_locale'] = $defaultLocale;
    $config['locale']['fallback_locale'] = $fallbackLocale;

    return [
        'success' => true,
        'message' => 'Locale configuration updated.',
        'data' => [
            'locales' => $localeCodes,
            'default_locale' => $defaultLocale,
            'fallback_locale' => $fallbackLocale
        ]
    ];
}

/**
 * Handle setting the user's preferred locale in the session.
 */
function handleSetLocale(array &$config, Request $request): array
{
    $locale = Sanitizer::string($request->post('locale', ''));

    $availableLocales = $config['locale']['available_locales'] ?? ['en'];

    // Validate locale code format and existence
    if (!Validator::matches($locale, '/^[a-z]{2}(-[a-zA-Z]{2,4})?$/')) {
        return [
            'success' => false,
            'message' => 'Invalid locale code.',
            'status' => 400
        ];
    }

    if (!in_array($locale, $availableLocales, true)) {
        return [
            'success' => false,
            'message' => 'Locale not found in configuration.',
            'status' => 404
        ];
    }

    // Set the locale in the session
    $_SESSION['locale'] = $locale;

    return [
        'success' => true,
        'message' => 'Locale updated successfully.',
        'data' => [
            'locale' => $locale
        ]
    ];
}
