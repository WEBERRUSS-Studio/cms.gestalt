<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The locale domain behind api/locales/* (PILLAR-07 subtask 2, wave 2).
 *
 * The endpoints keep their URLs, permission checks, CSRF validation, the
 * site-config lock and the request reading; the rules that used to live in
 * the endpoint files — validation, the config mutations, the translation
 * diff — live here. Every write operation answers the shape its endpoint
 * answered before the move: ['success' => bool, 'message' => string,
 * 'status' => int, 'data' => array] — status on refusals only, because the
 * endpoint's http_response_code($result['status'] ?? 200) is the wire.
 *
 * Split of responsibilities with the endpoints (the wave-1 FileService rule):
 * the endpoint reads and sanitizes the request (Sanitizer::string on every
 * scalar it lifts), this class validates and mutates. It never touches
 * $_SESSION — setUserLocale() validates the preference and answers; the
 * endpoint writes the session it owns.
 *
 * Pinned by tests/core/i18n/LocaleConfigTest.php. The canonical-key
 * discipline (locale.default_locale, never the legacy locale.default — E37)
 * is pinned by tests/core/LocaleConfigKeyTest.php, which follows this file
 * as the writer since the wave moved it out of the endpoint.
 */
final class LocaleConfig
{
    /** A locale code as the panel writes them: en, de, fr-CA. */
    private const LOCALE_CODE_PATTERN = '/^[a-z]{2}(-[a-zA-Z]{2,4})?$/';

    /**
     * Add a locale to the configuration, optionally as the new default.
     */
    public static function addLocale(array &$config, string $locale, string $name, bool $setDefault): array
    {
        if (!Validator::matches($locale, self::LOCALE_CODE_PATTERN)) {
            return self::failure(400, 'Invalid locale code. Must be a valid language code (e.g., en, de, fr-CA).');
        }

        $availableLocales = self::availableLocales($config);
        if (in_array($locale, $availableLocales, true)) {
            return self::failure(400, 'Locale already exists.');
        }

        $availableLocales[] = $locale;
        $config['locale']['available_locales'] = $availableLocales;

        if ($name) {
            $config['locale']['display_names'][$locale] = $name;
        }

        if ($setDefault) {
            $config['locale']['default_locale'] = $locale;
            $config['locale']['fallback_locale'] = $locale;
        }

        return self::success('Locale added successfully.', [
            'locale' => $locale,
            'name' => $name,
            'set_default' => $setDefault,
        ]);
    }

    /**
     * Remove a locale. The first in the list is the default and the list may
     * not run dry — both refusals predate the move and are the panel's rules.
     */
    public static function removeLocale(array &$config, string $locale): array
    {
        $availableLocales = self::availableLocales($config);

        $defaultLocale = !empty($availableLocales) ? $availableLocales[0] : 'en';
        if ($locale === $defaultLocale) {
            return self::failure(400, 'Cannot remove the default locale (first in list).');
        }

        if (count($availableLocales) <= 1) {
            return self::failure(400, 'Cannot remove the last locale.');
        }

        if (!in_array($locale, $availableLocales, true)) {
            return self::failure(404, 'Locale not found.');
        }

        $key = array_search($locale, $availableLocales, true);
        unset($availableLocales[$key]);
        $availableLocales = array_values($availableLocales);
        $config['locale']['available_locales'] = $availableLocales;

        unset($config['locale']['display_names'][$locale]);

        return self::success('Locale removed successfully.', [
            'locale' => $locale,
        ]);
    }

    /**
     * Apply a new locale order. The first entry becomes the default, and
     * default_locale/fallback_locale stay in sync with it — the panel's order
     * rule, which the GET payload reads back.
     *
     * $orderRaw is the request value verbatim: the decode and its refusals
     * are the rule, not the transport.
     */
    public static function reorderLocales(array &$config, mixed $orderRaw): array
    {
        $order = json_decode($orderRaw, true);

        if (!is_array($order) || empty($order)) {
            return self::failure(400, 'Invalid order array.');
        }

        $current = $config['locale']['available_locales'] ?? [];
        if (count($order) !== count($current)) {
            return self::failure(400, 'Order array must contain all locales.');
        }

        foreach ($order as $code) {
            if (!in_array($code, $current, true)) {
                return self::failure(400, "Unknown locale: {$code}");
            }
        }

        $config['locale']['available_locales'] = $order;
        $config['locale']['default_locale'] = $order[0];
        $config['locale']['fallback_locale'] = $order[0];

        return self::success('Locale order updated.', [
            'order' => $order,
            'default_locale' => $order[0],
        ]);
    }

    /** Set the default locale — the first in the available list. */
    public static function setDefaultLocale(array &$config, string $locale): array
    {
        $availableLocales = self::availableLocales($config);

        if (!in_array($locale, $availableLocales, true)) {
            return self::failure(400, 'Locale not found. Add it first.');
        }

        $config['locale']['default_locale'] = $locale;

        return self::success('Default locale updated.', [
            'default_locale' => $locale,
        ]);
    }

    /** Set the fallback locale for missing translations. */
    public static function setFallbackLocale(array &$config, string $locale): array
    {
        $availableLocales = self::availableLocales($config);

        if (!in_array($locale, $availableLocales, true)) {
            return self::failure(400, 'Locale not found. Add it first.');
        }

        $config['locale']['fallback_locale'] = $locale;

        return self::success('Fallback locale updated.', [
            'fallback_locale' => $locale,
        ]);
    }

    /**
     * Replace the whole locale configuration in one write: codes, display
     * names, default and fallback. $localesRaw is the request value verbatim
     * (a JSON string in practice); entry sanitization happens here because the
     * entries only exist after the decode.
     */
    public static function updateAllLocales(array &$config, mixed $localesRaw, string $defaultLocale, string $fallbackLocale): array
    {
        $locales = json_decode($localesRaw, true);

        if (!is_array($locales) || empty($locales)) {
            return self::failure(400, 'At least one locale is required.');
        }

        $localeCodes = [];
        $displayNames = [];

        foreach ($locales as $entry) {
            if (!isset($entry['code']) || !isset($entry['name'])) {
                return self::failure(400, 'Each locale must have a code and name.');
            }

            $code = Sanitizer::string($entry['code']);
            $name = Sanitizer::string($entry['name']);

            if (!Validator::matches($code, self::LOCALE_CODE_PATTERN)) {
                return self::failure(400, "Invalid locale code: {$code}. Must be a valid language code (e.g., en, de, fr-CA).");
            }

            $localeCodes[] = $code;
            $displayNames[$code] = $name;
        }

        if (!in_array($defaultLocale, $localeCodes, true)) {
            return self::failure(400, 'Default locale must be one of the configured locales.');
        }

        if (!in_array($fallbackLocale, $localeCodes, true)) {
            return self::failure(400, 'Fallback locale must be one of the configured locales.');
        }

        $config['locale']['available_locales'] = $localeCodes;
        $config['locale']['display_names'] = $displayNames;
        $config['locale']['default_locale'] = $defaultLocale;
        $config['locale']['fallback_locale'] = $fallbackLocale;

        return self::success('Locale configuration updated.', [
            'locales' => $localeCodes,
            'default_locale' => $defaultLocale,
            'fallback_locale' => $fallbackLocale,
        ]);
    }

    /**
     * Validate the per-user locale preference. The session write belongs to
     * the endpoint (api/locales/index.php, action=set) — this method answers
     * whether the preference may be stored, it does not store it.
     */
    public static function setUserLocale(array $config, string $locale): array
    {
        if (!Validator::matches($locale, self::LOCALE_CODE_PATTERN)) {
            return self::failure(400, 'Invalid locale code.');
        }

        $availableLocales = self::availableLocales($config);

        if (!in_array($locale, $availableLocales, true)) {
            return self::failure(404, 'Locale not found in configuration.');
        }

        return self::success('Locale updated successfully.', [
            'locale' => $locale,
        ]);
    }

    /**
     * Translation coverage between locales (api/locales/diff.php).
     *
     * An unknown or absent source falls back to the configured default. With a
     * target the answer is the key-level diff plus coverage; without one it is
     * a per-locale coverage row for every other configured locale.
     *
     * $siteDir/$panelDir default to the installation's directories and exist
     * for the tests' fixtures (the wave-1 FileService rule: operations are
     * testable against a scratch root).
     */
    public static function diff(
        array $config,
        ?string $sourceLocale,
        ?string $targetLocale,
        ?string $siteDir = null,
        ?string $panelDir = null
    ): array {
        $availableLocales = $config['locale']['available_locales'] ?? ['en'];
        $defaultLocale = $config['locale']['default_locale'] ?? 'en';

        $siteDir ??= SITE_DIR;
        $panelDir ??= defined('PANEL_DIR') ? PANEL_DIR : BASE_PATH . '/panel';

        if ($sourceLocale === null || !in_array($sourceLocale, $availableLocales)) {
            $sourceLocale = $defaultLocale;
        }

        // Coverage is reported over BOTH catalogs: the panel maintains its own UI
        // strings and the site maintains its own; a locale that covers only one of
        // them is not complete.
        $catalogDirs = [$siteDir . '/translations/', $panelDir . '/translations/'];
        $sourceCatalog = Translator::readCatalogsIn($catalogDirs, $sourceLocale);

        if ($targetLocale !== null && in_array($targetLocale, $availableLocales, true)) {
            $targetCatalog = Translator::readCatalogsIn($catalogDirs, $targetLocale);
            return self::diffAgainstTarget($sourceLocale, $targetLocale, $sourceCatalog, $targetCatalog);
        }

        return self::diffAllLocales($sourceLocale, $availableLocales, $sourceCatalog, $siteDir);
    }

    /**
     * Key-level diff of one target against the source: missing keys, extra
     * keys, coverage. The response shape is the endpoint's, verbatim.
     */
    private static function diffAgainstTarget(
        string $sourceLocale,
        string $targetLocale,
        array $sourceCatalog,
        array $targetCatalog
    ): array {
        $missingKeys = [];
        foreach ($sourceCatalog as $key => $value) {
            if (!isset($targetCatalog[$key])) {
                $missingKeys[] = [
                    'key' => $key,
                    'source_value' => $value,
                ];
            }
        }

        $extraKeys = [];
        foreach ($targetCatalog as $key => $value) {
            if (!isset($sourceCatalog[$key])) {
                $extraKeys[] = [
                    'key' => $key,
                    'target_value' => $value,
                ];
            }
        }

        $totalKeys = count($sourceCatalog);
        $translatedKeys = count($targetCatalog) - count($extraKeys);
        $coveragePercent = $totalKeys > 0 ? round(($translatedKeys / $totalKeys) * 100, 1) : 0;

        return ['success' => true, 'data' => [
            'source_locale' => $sourceLocale,
            'target_locale' => $targetLocale,
            'total_keys' => $totalKeys,
            'translated_keys' => max(0, $translatedKeys),
            'missing_count' => count($missingKeys),
            'extra_count' => count($extraKeys),
            'coverage_percent' => $coveragePercent,
            'missing' => $missingKeys,
            'extra' => $extraKeys,
        ]];
    }

    /**
     * Per-locale coverage rows for every configured locale but the source.
     *
     * This branch reads the SITE catalog only — the asymmetry to
     * diffAgainstTarget(), which reads both, is preserved from the endpoint it
     * moved out of, pinned by LocaleConfigTest, and recorded as a follow-up in
     * the PILLAR-07 task file: unifying it is a behaviour change, not a move.
     */
    private static function diffAllLocales(
        string $sourceLocale,
        array $availableLocales,
        array $sourceCatalog,
        string $siteDir
    ): array {
        $allDiffs = [];

        foreach ($availableLocales as $locale) {
            if ($locale === $sourceLocale) {
                continue;
            }

            $targetCatalog = Translator::readCatalogsIn([$siteDir . '/translations/'], $locale);

            $missingCount = 0;
            foreach ($sourceCatalog as $key => $value) {
                if (!isset($targetCatalog[$key])) {
                    $missingCount++;
                }
            }

            $totalKeys = count($sourceCatalog);
            $translatedKeys = count(array_intersect_key($sourceCatalog, $targetCatalog));
            $coveragePercent = $totalKeys > 0 ? round(($translatedKeys / $totalKeys) * 100, 1) : 0;

            $allDiffs[] = [
                'locale' => $locale,
                'total_keys' => $totalKeys,
                'translated_keys' => max(0, $translatedKeys),
                'missing_count' => $missingCount,
                'coverage_percent' => $coveragePercent,
            ];
        }

        return ['success' => true, 'data' => [
            'source_locale' => $sourceLocale,
            'locales' => $allDiffs,
        ]];
    }

    /** @return list<string> */
    private static function availableLocales(array $config): array
    {
        return $config['locale']['available_locales'] ?? ['en'];
    }

    /** @return array{success: false, message: string, status: int} */
    private static function failure(int $status, string $message): array
    {
        return ['success' => false, 'message' => $message, 'status' => $status];
    }

    /** @return array{success: true, message: string, data: array} */
    private static function success(string $message, array $data): array
    {
        return ['success' => true, 'message' => $message, 'data' => $data];
    }
}
