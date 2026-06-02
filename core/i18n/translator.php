<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Translator class
 *
 * Translation system with JSON file loading, fallback chain,
 * placeholder interpolation, and CLDR-style plural support.
 */
class Translator
{
    private static ?array $strings = [];
    private static ?string $locale = null;

    /**
     * Load translation strings for a given locale.
     *
     * Reads from site/translations/{locale}.json.
     * Falls back gracefully to an empty array if the file does not exist.
     *
     * @param string $locale The locale code to load.
     */
    public static function load(string $locale): void
    {
        self::$locale = $locale;
        $file = SITE_DIR . '/translations/' . $locale . '.json';
        if (file_exists($file)) {
            $content = file_get_contents($file);
            self::$strings[$locale] = json_decode($content, true) ?? [];
        } else {
            self::$strings[$locale] = [];
        }
    }

    /**
     * Translate a key to the current locale.
     *
     * Falls back through: requested locale → fallback locale → raw key.
     * Supports :placeholder interpolation from the params array.
     *
     * @param string $key The translation key.
     * @param array $params Optional key-value pairs for placeholder substitution.
     * @param string|null $locale Optional locale override. Defaults to current locale.
     * @return string The translated string, or the key if not found.
     */
    public static function translate(string $key, array $params = [], ?string $locale = null): string
    {
        $locale = $locale ?? self::$locale ?? Locale::current();

        // Try requested locale
        if (isset(self::$strings[$locale][$key])) {
            $str = self::$strings[$locale][$key];
        } else {
            // Try fallback locale
            $fallback = Locale::fallback();
            if ($fallback !== $locale && isset(self::$strings[$fallback][$key])) {
                $str = self::$strings[$fallback][$key];
            } else {
                return $key; // Return key as fallback
            }
        }

        // Interpolate :placeholders
        foreach ($params as $k => $v) {
            $str = str_replace(':' . $k, (string)$v, $str);
        }

        return $str;
    }

    /**
     * Translate with plural support.
     *
     * Selects singular or plural form based on count.
     * The $singular and $plural parameters are translation keys.
     *
     * @param string $singular Translation key for singular form.
     * @param string $plural Translation key for plural form.
     * @param int $count The count to determine plurality.
     * @param array $params Optional params for placeholder substitution.
     * @return string The translated string.
     */
    public static function plural(string $singular, string $plural, int $count, array $params = []): string
    {
        $key = $count === 1 ? $singular : $plural;
        $params['count'] = $count;
        return self::translate($key, $params);
    }
}