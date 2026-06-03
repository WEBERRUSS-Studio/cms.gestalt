<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Locale utility class
 *
 * Manages locale detection, selection, and configuration.
 * Provides locale detection chain: URL path prefix → Session → Browser → Default.
 */
class Locale
{
    private static ?string $current = null;
    private static ?array $config = null;

    /**
     * Initialize the locale system with configuration.
     *
     * @param array $config Locale configuration array.
     */
    public static function init(array $config): void
    {
        self::$config = $config;
    }

    /**
     * Get the currently active locale.
     *
     * @return string The current locale code.
     */
    public static function current(): string
    {
        return self::$current ?? self::default();
    }

    /**
     * Set the active locale.
     *
     * @param string $locale The locale code to set.
     */
    public static function set(string $locale): void
    {
        self::$current = $locale;
        $GLOBALS['locale'] = $locale;
    }

    /**
     * Get the default locale.
     *
     * @return string The default locale code.
     */
    public static function default(): string
    {
        return self::$config['default_locale'] ?? 'en';
    }

    /**
     * Get the list of available locales.
     *
     * @return array List of available locale codes.
     */
    public static function available(): array
    {
        return self::$config['available_locales'] ?? ['en'];
    }

    /**
     * Check if a locale is available.
     *
     * @param string $locale The locale code to check.
     * @return bool True if the locale is available.
     */
    public static function isAvailable(string $locale): bool
    {
        return in_array($locale, self::available(), true);
    }

    /**
     * Get the fallback locale.
     *
     * @return string The fallback locale code.
     */
    public static function fallback(): string
    {
        return self::$config['fallback_locale'] ?? self::default();
    }

    /**
     * Detect locale from the URL path prefix.
     *
     * Checks if the first URL segment matches an available locale.
     *
     * @return string|null The detected locale, or null if not found.
     */
    public static function detectFromUrl(): ?string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $parts = explode('/', trim(parse_url($uri, PHP_URL_PATH), '/'));
        if (!empty($parts[0]) && self::isAvailable($parts[0])) {
            return $parts[0];
        }
        return null;
    }

    /**
     * Detect locale from the session.
     *
     * @return string|null The stored locale, or null if not set.
     */
    public static function detectFromSession(): ?string
    {
        return $_SESSION['locale'] ?? null;
    }

    /**
     * Detect locale from the browser's Accept-Language header.
     *
     * @return string|null The first matching locale, or null.
     */
    public static function detectFromBrowser(): ?string
    {
        if (!isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            return null;
        }
        $langs = explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE']);
        foreach ($langs as $lang) {
            $code = substr($lang, 0, 2);
            if (self::isAvailable($code)) {
                return $code;
            }
        }
        return null;
    }

    /**
     * Detect the best locale using the full detection chain.
     *
     * Order: URL path prefix → Session → Browser → Default.
     *
     * @return string The detected locale code.
     */
    public static function detect(): string
    {
        return self::detectFromUrl()
            ?? self::detectFromSession()
            ?? self::detectFromBrowser()
            ?? self::default();
    }

    /**
     * Strip the locale prefix from a URL path.
     *
     * @param string $url The URL path to process.
     * @return string The URL path without the locale prefix.
     */
    public static function stripFromUrl(string $url): string
    {
        $parts = explode('/', trim(parse_url($url, PHP_URL_PATH), '/'));
        if (!empty($parts[0]) && self::isAvailable($parts[0])) {
            array_shift($parts);
        }
        return '/' . implode('/', $parts);
    }

    /**
     * Check if a locale is right-to-left.
     *
     * @param string $locale The locale code to check.
     * @return bool True if the locale is RTL.
     */
    public static function isRtl(string $locale): bool
    {
        return in_array($locale, ['ar', 'he', 'fa', 'ur', 'yi'], true);
    }
}
