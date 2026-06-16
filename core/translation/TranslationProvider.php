<?php

declare(strict_types=1);

namespace gestalt\translation;

/**
 * Interface for AI translation providers.
 */
interface TranslationProvider
{
    /**
     * Translate an array of text strings.
     *
     * @param string[] $texts Texts to translate.
     * @param string $targetLocale Target language code (e.g. 'de', 'en').
     * @param string $sourceLocale Source language code.
     * @return string[] Translated texts in the same order.
     */
    public function translate(array $texts, string $targetLocale, string $sourceLocale): array;

    /**
     * Whether this provider is properly configured and usable.
     */
    public function isAvailable(): bool;
}
