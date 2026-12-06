<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Translator class
 *
 * Translation system with JSON file loading, fallback chain,
 * and {placeholder} interpolation.
 */
class Translator
{
    public const SCOPE_SITE = 'site';
    public const SCOPE_PANEL = 'panel';
    public const SCOPE_BOTH = 'both';

    private static ?array $strings = [];
    private static ?string $locale = null;

    /**
     * Which catalog the current request reads.
     *
     * 'site'   -> site/translations/{locale}.json   (front-end templates)
     * 'panel'  -> panel/translations/{locale}.json  (admin panel + core API)
     * 'both'   -> both files, site first (CLI, tests, anything undeclared)
     *
     * The split answers a measured fact, not a style preference: the single
     * catalog held 716 keys, of which 444 were panel UI strings and 45 site
     * strings. Every site template looked its words up in a table of admin
     * labels, and the panel shipped the whole mixed catalog to the browser as
     * its UI payload.
     */
    private static string $scope = self::SCOPE_BOTH;

    public static function scope(): string
    {
        return self::$scope;
    }

    /**
     * Declare which catalog this request reads. Run it before the first
     * translate(): a lazily loaded locale is loaded from the active catalog,
     * and switching afterwards would throw away what was already loaded.
     */
    public static function setScope(string $scope): void
    {
        if ($scope === self::$scope) {
            return;
        }
        self::$scope = $scope;
        self::$strings = [];
    }

    /**
     * Catalog directories of the active scope, in load order.
     *
     * @return string[]
     */
    public static function catalogFiles(): array
    {
        $files = [];
        if (self::$scope === self::SCOPE_SITE || self::$scope === self::SCOPE_BOTH) {
            $files[] = SITE_DIR . '/translations/';
        }
        if (self::$scope === self::SCOPE_PANEL || self::$scope === self::SCOPE_BOTH) {
            $files[] = (defined('PANEL_DIR') ? PANEL_DIR : BASE_PATH . '/panel') . '/translations/';
        }
        return $files;
    }

    /**
     * Load translation strings for a given locale.
     *
     * Reads every catalog file of the active scope. A missing file is not an
     * error - it contributes nothing.
     *
     * @param string $locale The locale code to load.
     */
    public static function load(string $locale): void
    {
        self::$locale = $locale;
        self::$strings[$locale] = self::readCatalogs(self::catalogFiles(), $locale);
    }

    /**
     * Read the given catalog directories for a locale without touching the
     * active scope.
     *
     * Tooling that reports coverage over a catalog pair (the translation diff)
     * does not ask "which catalog owns this string" but "is it translated" -
     * so it reads the directories it is given, whatever the current request
     * scope is. The directories are parameters, not constants, so the callers
     * can point at fixture roots (PILLAR-07 wave 2: this generalises the
     * removed readLocaleCatalogs(), whose only caller was api/locales/diff.php).
     *
     * @param string[] $dirs Catalog directories, each ending in a slash.
     * @return array<string, string>
     */
    public static function readCatalogsIn(array $dirs, string $locale): array
    {
        return self::readCatalogs($dirs, $locale);
    }

    /**
     * The catalog for $locale with the fallback chain applied (PILLAR-07 wave 2).
     *
     * This is the chain api/locales/ui.php carried itself before the move: keys
     * the requested locale does not have are filled from the fallback catalog,
     * and the fallback catalog travels back alongside so the endpoint can ship
     * it and label what it filled (the panel's using_fallback_for). The
     * requested locale wins its own keys; a missing file contributes nothing.
     *
     * @param string $dir Catalog directory, ending in a slash.
     * @return array{catalog: array<string, string>, fallback: array<string, string>, from_fallback: string[]}
     */
    public static function catalogWithFallback(string $dir, string $locale, string $fallbackLocale): array
    {
        $catalog = self::readCatalogs([$dir], $locale);

        if ($locale === $fallbackLocale) {
            return ['catalog' => $catalog, 'fallback' => [], 'from_fallback' => []];
        }

        $fallback = self::readCatalogs([$dir], $fallbackLocale);
        $fromFallback = [];
        foreach ($fallback as $key => $value) {
            if (!isset($catalog[$key])) {
                $catalog[$key] = $value;
                $fromFallback[] = $key;
            }
        }

        return ['catalog' => $catalog, 'fallback' => $fallback, 'from_fallback' => $fromFallback];
    }

    /**
     * @param string[] $dirs
     * @return array<string, string>
     */
    private static function readCatalogs(array $dirs, string $locale): array
    {
        $merged = [];
        foreach ($dirs as $dir) {
            $file = $dir . $locale . '.json';
            if (!file_exists($file)) {
                continue;
            }
            $content = file_get_contents($file);
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $merged = array_merge($merged, $decoded);
            }
        }
        return $merged;
    }

    /**
     * Translate a key to the current locale.
     *
     * Falls back through: requested locale → fallback locale → raw key.
     * Supports {placeholder} interpolation from the params array.
     *
     * @param string $key The translation key.
     * @param array $params Optional key-value pairs for placeholder substitution.
     * @param string|null $locale Optional locale override. Defaults to current locale.
     * @return string The translated string, or the key if not found.
     */
    public static function translate(string $key, array $params = [], ?string $locale = null): string
    {
        $locale = $locale ?? self::$locale ?? Locale::current();

        // Lazy load if not yet loaded
        if (!isset(self::$strings[$locale])) {
            self::load($locale);
        }

        // Try requested locale
        if (isset(self::$strings[$locale][$key])) {
            $str = self::$strings[$locale][$key];
        } else {
            // Try fallback locale
            $fallback = Locale::fallback();
            if ($fallback !== $locale && isset(self::$strings[$fallback][$key])) {
                $str = self::$strings[$fallback][$key];
            } else {
                // Lazy load fallback if not yet loaded
                if ($fallback !== $locale && !isset(self::$strings[$fallback])) {
                    self::load($fallback);
                    if (isset(self::$strings[$fallback][$key])) {
                        $str = self::$strings[$fallback][$key];
                    } else {
                        return $key; // Return key as fallback
                    }
                } else {
                    return $key; // Return key as fallback
                }
            }
        }

        // Interpolate {placeholders}
        foreach ($params as $k => $v) {
            $str = str_replace('{' . $k . '}', (string)$v, $str);
        }

        return $str;
    }


}