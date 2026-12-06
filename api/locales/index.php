<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Cache;
use gestalt\Csrf;
use gestalt\LocaleConfig;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Locales
 *
 * Returns available locales and current locale configuration.
 * Supports POST to add, remove, set default/fallback, or update all locales.
 *
 * The locale rules — validation, the config mutations, the user preference —
 * live in core/i18n/locale-config.php (PILLAR-07 wave 2). This endpoint keeps
 * the URL, the gates, the site-config lock, the request reading and the wire
 * shape: every result it encodes is the one LocaleConfig answered before the
 * move, message and status included.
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
            $locale = Sanitizer::string($request->post('locale', ''));
            $result = LocaleConfig::setUserLocale($config, $locale);
            // The session is the endpoint's to write — the service validates.
            if ($result['success']) {
                $_SESSION['locale'] = $locale;
            }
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
                    $result = LocaleConfig::addLocale(
                        $config,
                        Sanitizer::string($request->post('locale', '')),
                        Sanitizer::string($request->post('name', '')),
                        (bool) $request->post('set_default', false)
                    );
                    break;

                case 'remove':
                    $result = LocaleConfig::removeLocale($config, Sanitizer::string($request->post('locale', '')));
                    break;

                case 'set-default':
                    $result = LocaleConfig::setDefaultLocale($config, Sanitizer::string($request->post('locale', '')));
                    break;

                case 'set-fallback':
                    $result = LocaleConfig::setFallbackLocale($config, Sanitizer::string($request->post('locale', '')));
                    break;

                case 'reorder':
                    $result = LocaleConfig::reorderLocales($config, $request->post('order', '[]'));
                    break;

                case 'update-all':
                    $result = LocaleConfig::updateAllLocales(
                        $config,
                        $request->post('locales', '[]'),
                        Sanitizer::string($request->post('default_locale', 'en')),
                        Sanitizer::string($request->post('fallback_locale', 'en'))
                    );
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
    // The `set` action writes the session, and api/locales/ui.php honours it when no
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
