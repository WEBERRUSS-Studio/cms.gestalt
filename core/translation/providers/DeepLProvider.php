<?php

declare(strict_types=1);

namespace gestalt\translation\providers;

use gestalt\translation\TranslationProvider;

/**
 * DeepL API translation provider.
 * Requires a DeepL API key in site config: translation.api_key
 */
class DeepLProvider implements TranslationProvider
{
    private string $apiKey;
    private string $apiUrl;

    public function __construct(string $apiKey, bool $free = false)
    {
        $this->apiKey = $apiKey;
        $this->apiUrl = $free
            ? 'https://api-free.deepl.com/v2/translate'
            : 'https://api.deepl.com/v2/translate';
    }

    public function isAvailable(): bool
    {
        return $this->apiKey !== '';
    }

    public function translate(array $texts, string $targetLocale, string $sourceLocale): array
    {
        if (empty($texts)) {
            return [];
        }

        $params = [
            'auth_key' => $this->apiKey,
            'target_lang' => strtoupper($targetLocale),
            'source_lang' => strtoupper($sourceLocale),
            'preserve_formatting' => '1',
        ];

        $postFields = http_build_query($params);
        foreach ($texts as $text) {
            $postFields .= '&text=' . urlencode($text);
        }

        $ch = curl_init($this->apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || $response === false) {
            throw new \RuntimeException("DeepL API error (HTTP {$httpCode})");
        }

        $data = json_decode($response, true);
        if (!isset($data['translations'])) {
            throw new \RuntimeException('Unexpected DeepL response format');
        }

        return array_column($data['translations'], 'text');
    }
}
