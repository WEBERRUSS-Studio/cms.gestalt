<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - application Container
 *
 * Central bootstrap and dependency container.
 * Provides singleton access to application-wide services,
 * configuration, and utility methods.
 */
class Application
{
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    protected static ?self $instance = null;

    /**
     * Dependency container storage.
     * Each entry is either ['instance' => $value] or ['factory' => $closure].
     *
     * @var array<string, array{instance?: mixed, factory?: callable}>
     */
    protected array $container = [];

    /**
     * application configuration.
     *
     * @var array<string, mixed>
     */
    protected array $config = [];

    /**
     * Constructor - loads site configuration.
     */
    protected function __construct()
    {
        // Load config
        $configFile = defined('SITE_DIR') ? SITE_DIR . '/config.php' : __DIR__ . '/../site/config.php';
        if (file_exists($configFile)) {
            $this->config = include $configFile;
        }
        $this->config = $this->normalizeLocaleConfig(is_array($this->config) ? $this->config : []);
    }

    /**
     * Resolve the legacy spelling of the default-locale key.
     *
     * The canonical key is `locale.default_locale`: every reader in core and the
     * locales API uses it (core/pages/page.php, core/entries/entry.php,
     * api/locales/index.php ...). `locale.default` was written by
     * site/config.example.php and by the test fixtures, and nothing read it - a
     * site could set a default locale with no effect at all (E37).
     *
     * The legacy key is accepted, never preferred: when both spellings exist,
     * `default_locale` wins, because that is the one the panel writes.
     * Nothing is removed from the loaded config, so a config file keeps its own
     * content when it is rewritten.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function normalizeLocaleConfig(array $config): array
    {
        if (!isset($config['locale']) || !is_array($config['locale'])) {
            return $config;
        }
        $locale = $config['locale'];
        $canonical = $locale['default_locale'] ?? null;
        $legacy = $locale['default'] ?? null;
        if ((!is_string($canonical) || $canonical === '') && is_string($legacy) && $legacy !== '') {
            $locale['default_locale'] = $legacy;
        }
        $config['locale'] = $locale;
        return $config;
    }

    /**
     * Get the singleton application instance.
     *
     * @return self
     */
    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Bind a value into the container.
     * If the value is a callable (closure), it will be stored as a factory
     * and resolved lazily on first access (PSR-11 style).
     *
     * @param string $key The container key.
     * @param mixed $value The value or factory closure to store.
     */
    public function set(string $key, mixed $value): void
    {
        // If it's a callable (closure), store as factory
        if ($value instanceof Closure || is_callable($value)) {
            $this->container[$key] = ['factory' => $value];
        } else {
            $this->container[$key] = ['instance' => $value];
        }
    }

    /**
     * Resolve a value from the container.
     * Resolves factory closures lazily and caches the resolved instance.
     *
     * @param string $key The container key.
     * @param mixed $default Default value if key is missing.
     * @return mixed The stored value or the default.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (!$this->has($key)) {
            return $default;
        }

        $service = $this->container[$key];
        // Resolve factory if needed
        if (isset($service['factory'])) {
            $result = ($service['factory'])();
            // cache the resolved instance
            $this->container[$key] = ['instance' => $result];
            return $result;
        }

        return $service['instance'];
    }

    /**
     * Check if a key exists in the container.
     *
     * @param string $key The container key.
     * @return bool True if the key exists.
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->container);
    }

    /**
     * Retrieve configuration values.
     *
     * @param string $key Dot-notation config key (e.g. "site.title"). Empty string returns all config.
     * @param mixed $default Default value if key is missing.
     * @return mixed The config value or the full config array.
     */
    public function config(string $key = '', mixed $default = null): mixed
    {
        if ($key === '') return $this->config;
        return Arr::get($this->config, $key, $default);
    }

    /**
     * Determine the current application environment.
     *
     * @return string "local" when debug is enabled, "production" otherwise.
     */
    public function environment(): string
    {
        return $this->config('site.debug', false) ? 'local' : 'production';
    }

    /**
     * Check if the application is running in a local environment.
     *
     * @return bool True when debug mode is enabled.
     */
    public function isLocal(): bool
    {
        return $this->environment() === 'local';
    }

    /**
     * Get the base filesystem path of the application.
     *
     * @return string The absolute base path.
     */
    public function path(): string
    {
        return defined('BASE_PATH') ? BASE_PATH : __DIR__ . '/..';
    }

    /**
     * Build a full URL from a relative path.
     *
     * @param string $path Relative path to append.
     * @return string The complete URL string.
     */
    public function url(string $path = ''): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        return $base . '/' . ltrim($path, '/');
    }

    /**
     * Boot the application. Override in subclasses for initialization hooks.
     */
    public function boot(): void
    {
        // Override in subclasses
    }

    // ============================================================
    // i18n Service Interface
    // ============================================================

    /**
     * Initialize i18n services with configuration.
     *
     * @param array $config Locale configuration array.
     */
    public function initI18n(array $config): void
    {
        Locale::init($config);
    }

    /**
     * Get the current locale.
     *
     * @return string The current locale code.
     */
    public function locale(): string
    {
        return Locale::current();
    }

    /**
     * Set the current locale and load translations.
     *
     * @param string $locale The locale code to set.
     */
    public function setLocale(string $locale): void
    {
        Locale::set($locale);
        Translator::load($locale);
    }

    /**
     * Translate a key.
     *
     * @param string $key The translation key.
     * @param array $params Optional key-value pairs for placeholder substitution.
     * @param string|null $locale Optional locale override.
     * @return string The translated string.
     */
    public function translate(string $key, array $params = [], ?string $locale = null): string
    {
        return Translator::translate($key, $params, $locale);
    }


}
