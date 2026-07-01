<?php

declare(strict_types=1);

namespace gestalt\translation;

use gestalt\translation\providers\DeepLProvider;
use gestalt\translation\providers\OpenAIProvider;

/**
 * Factory and orchestrator for AI translation.
 *
 * Reads provider config from site config:
 *   translation.provider  = 'deepl' | 'openai'
 *   translation.api_key   = 'YOUR_KEY'
 *   translation.model     = 'gpt-4o-mini'  (OpenAI only)
 *   translation.deepl_free = true           (DeepL free tier)
 *
 * Translatable field types (text content worth translating):
 *   text, textarea, markdown, content, richtext, title, excerpt
 */
class TranslationService
{
    /** Field types whose values should be AI-translated. */
    private const TRANSLATABLE_TYPES = [
        'text', 'textarea', 'markdown', 'content', 'richtext', 'title', 'excerpt',
    ];

    /**
     * Field names that must never be translated, regardless of their type.
     * Slugs are URL identifiers shared across all locales (only the locale
     * suffix in the filename differs). Translating them would break URLs and
     * the locale-file-naming convention (date.slug.locale.md).
     */
    private const NON_TRANSLATABLE_NAMES = ['slug', 'date', 'status', 'template', 'image'];

    private static ?TranslationProvider $provider = null;

    public static function provider(): ?TranslationProvider
    {
        if (self::$provider !== null) {
            return self::$provider;
        }

        $providerName = config('translation.provider', '');
        $apiKey = config('translation.api_key', '');

        if ($providerName === '' || $apiKey === '') {
            return null;
        }

        self::$provider = match ($providerName) {
            'deepl' => new DeepLProvider($apiKey, (bool) config('translation.deepl_free', false)),
            'openai' => new OpenAIProvider($apiKey, config('translation.model', 'gpt-4o-mini')),
            default => null,
        };

        return self::$provider;
    }

    public static function isAvailable(): bool
    {
        $p = self::provider();
        return $p !== null && $p->isAvailable();
    }

    /**
     * Translate all translatable fields of an entry.
     *
     * @param array $fields Entry fields (name => value).
     * @param array $schema Blueprint field schema (name => ['type' => ...]).
     * @param string $targetLocale Target language code.
     * @param string $sourceLocale Source language code.
     * @return array Translated fields (only the translatable ones).
     */
    public static function translateFields(
        array $fields,
        array $schema,
        string $targetLocale,
        string $sourceLocale
    ): array {
        $provider = self::provider();
        if ($provider === null) {
            throw new \RuntimeException('No translation provider configured.');
        }

        // Collect translatable fields
        $translatableKeys = [];
        $textsToTranslate = [];

        foreach ($schema as $name => $fieldConfig) {
            $type = $fieldConfig['type'] ?? 'text';
            if (!in_array($type, self::TRANSLATABLE_TYPES, true)) {
                continue;
            }
            // Skip structural/identifier fields that must stay identical across locales
            if (in_array($name, self::NON_TRANSLATABLE_NAMES, true)) {
                continue;
            }
            $value = $fields[$name] ?? '';
            if ($value === '' || $value === null) {
                continue;
            }
            $translatableKeys[] = $name;
            $textsToTranslate[] = (string) $value;
        }

        if (empty($textsToTranslate)) {
            return [];
        }

        $translated = $provider->translate($textsToTranslate, $targetLocale, $sourceLocale);

        $result = [];
        foreach ($translatableKeys as $i => $key) {
            $result[$key] = $translated[$i] ?? '';
        }

        return $result;
    }
}
