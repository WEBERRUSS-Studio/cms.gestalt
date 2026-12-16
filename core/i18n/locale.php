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
     * QUALITY-39: when the policy has never been initialised, the configuration *is*
     * the policy. `Locale::init()` runs on the frontend only (`index.php:119`,
     * `Application::initI18n()`); `api/bootstrap.php` imports this class and calls
     * `Locale::set()` but never initialises it, so on an API request the static config
     * is null and the old `?? ['en']` answered the default while the site was
     * configured for more — measured 2026-12-10: `Locale::isAvailable('de')` false
     * against a configuration of `["en","de"]`. Eleven endpoints therefore hand-read
     * `config('locale.available_locales')` instead, which is the same policy read from
     * the same place; this makes the home of the policy agree with it.
     *
     * An *initialised but empty* config (`Locale::init([])`, reached from
     * `api/locales/index.php:145`) still means "nothing configured" and answers the
     * documented default — pinned by `LocalePolicySourceTest`.
     *
     * @return array List of available locale codes.
     */
    public static function available(): array
    {
        if (self::$config === null) {
            return config('locale.available_locales', ['en']);
        }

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
        $path = parse_url($uri, PHP_URL_PATH) ?? '';
        // Bei Subdirectory-Installationen steht BASE_URL vor dem Locale-Präfix
        // (/gestalt-dev/de/...) — erst abschneiden, sonst wird nie erkannt.
        $base = defined('BASE_URL') ? BASE_URL : '';
        if ($base !== '' && strpos($path, $base) === 0) {
            $path = substr($path, strlen($base));
        }
        $parts = explode('/', trim($path, '/'));
        if (!empty($parts[0]) && self::isAvailable($parts[0])) {
            return $parts[0];
        }
        return null;
    }

    /**
     * Detect locale from the session.
     *
     * The stored value is only honoured when it is an available locale. URL and
     * browser detection both check availability; the session step did not, so a
     * session written while a locale existed kept winning after that locale was
     * removed from the configuration. Since E36 made this value the source of the
     * panel UI language, such a stale entry would ask the translations endpoint for
     * a catalog that does not exist.
     *
     * @return string|null The stored locale, or null if not set or not available.
     */
    public static function detectFromSession(): ?string
    {
        $stored = $_SESSION['locale'] ?? null;
        if (!is_string($stored) || $stored === '') {
            return null;
        }

        return self::isAvailable($stored) ? $stored : null;
    }

    /**
     * Detect locale from the browser's Accept-Language header.
     *
     * Parses quality values per RFC 2616 and matches against available locales.
     * Tries exact match first (e.g. 'de-AT'), then 2-letter prefix (e.g. 'de').
     *
     * @return string|null The highest-priority matching locale, or null.
     */
    public static function detectFromBrowser(): ?string
    {
        if (!isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            return null;
        }

        $available = self::available();
        $preferences = [];

        foreach (explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE']) as $part) {
            $part = trim($part);

            // Parse: lang-code;q=quality (quality is optional, defaults to 1.0)
            if (preg_match('/^([A-Za-z]{2}(?:-[A-Za-z0-9]+)*)(?:;q=([0-9.]+))?$/i', $part, $m)) {
                $lang = strtolower($m[1]);
                $q = isset($m[2]) ? (float)$m[2] : 1.0;

                // Try exact match first
                if (in_array($lang, $available, true)) {
                    $preferences[$lang] = max($preferences[$lang] ?? 0.0, $q);
                } else {
                    // Try 2-letter prefix (e.g. 'de-AT' -> 'de')
                    $prefix = substr($lang, 0, 2);
                    if (in_array($prefix, $available, true)) {
                        $preferences[$prefix] = max($preferences[$prefix] ?? 0.0, $q);
                    }
                }
            }
        }

        if (empty($preferences)) {
            return null;
        }

        // Sort by quality value descending, return highest
        arsort($preferences, SORT_NUMERIC);
        return key($preferences);
    }

    /**
     * Detect the best locale using the unified chain (v1.3 TASK-08).
     *
     * This IS LocaleDetector's chain — not a second order. The built-in
     * steps (URL prefix → session → browser → default) keep their shipped
     * sequence; packages join it with
     * `LocaleDetector::registerStrategy($name, $callable, $priority)`
     * instead of growing a parallel detector.
     *
     * @return string The detected locale code.
     */
    public static function detect(): string
    {
        return LocaleDetector::detect();
    }

    /**
     * Strip the locale prefix from a URL path.
     *
     * @param string $url The URL path to process.
     * @return string The URL path without the locale prefix.
     */
    public static function stripFromUrl(string $url): string
    {
        // parse_url() liefert für protocol-relative Pfade (z.B. "//index.php")
        // keinen PATH-Teil — in diesem Fall den rohen Wert verwenden.
        $path = parse_url($url, PHP_URL_PATH);
        $parts = explode('/', trim(is_string($path) ? $path : $url, '/'));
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

    /**
     * Generate a URL with locale prefix.
     *
     * Adds the locale prefix to the path if the locale is not the default.
     * E.g., /news/article with locale 'en' (default) → /news/article
     * E.g., /news/article with locale 'de' → /de/news/article
     * E.g., '' or '/' (the homepage) with locale 'de' → /de/ (DES-12: the
     * empty path normalizes to the root — one point decides the form).
     *
     * @param string $path The URL path (without locale prefix).
     * @param string|null $locale Optional locale. Defaults to current locale.
     * @return string The URL with locale prefix if applicable.
     */
    public static function urlFor(string $path, ?string $locale = null): string
    {
        $locale = $locale ?? self::current();
        $default = self::default();

        // DES-12 (issue #524): the empty path is the homepage — the sitemap
        // passes '' while the head passes '/'. One normalization point,
        // here: every consumer (sitemap loc, canonical, hreflang) agrees on
        // the form without each site re-deciding it, and the discovery seam
        // cannot split across two URLs.
        if ($path === '') {
            $path = '/';
        }

        // Only add prefix if locale differs from default
        if ($locale !== $default) {
            $path = '/' . $locale . $path;
        }

        return $path;
    }
}
