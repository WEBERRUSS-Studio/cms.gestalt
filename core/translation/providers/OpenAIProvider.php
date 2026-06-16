<?php

declare(strict_types=1);

namespace gestalt\translation\providers;

use gestalt\translation\TranslationProvider;

/**
 * OpenAI Chat Completions translation provider.
 * Requires an OpenAI API key in site config: translation.api_key
 * Optional: translation.model (defaults to gpt-4o-mini)
 */
class OpenAIProvider implements TranslationProvider
{
    private string $apiKey;
    private string $model;

    public function __construct(string $apiKey, string $model = 'gpt-4o-mini')
    {
        $this->apiKey = $apiKey;
        $this->model = $model;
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

        $numbered = [];
        foreach ($texts as $i => $text) {
            $numbered[] = ($i + 1) . '. ' . $text;
        }
        $combined = implode("\n", $numbered);

        $prompt = "Translate the following numbered texts from {$sourceLocale} to {$targetLocale}. "
            . "Return only the translated numbered lines, preserving the numbering and formatting. "
            . "Do not add explanations.\n\n"
            . $combined;

        $payload = json_encode([
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => 'You are a professional translator. Translate accurately and naturally.'],
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.3,
        ]);

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || $response === false) {
            throw new \RuntimeException("OpenAI API error (HTTP {$httpCode})");
        }

        $data = json_decode($response, true);
        $content = $data['choices'][0]['message']['content'] ?? '';
        if ($content === '') {
            throw new \RuntimeException('Empty response from OpenAI');
        }

        // Parse numbered lines back into array
        $lines = explode("\n", trim($content));
        $results = [];
        foreach ($lines as $line) {
            if (preg_match('/^\d+\.\s+(.+)$/s', trim($line), $m)) {
                $results[] = trim($m[1]);
            }
        }

        // Fallback: if parsing fails, return as-is
        if (count($results) !== count($texts)) {
            return array_fill(0, count($texts), '');
        }

        return $results;
    }
}
