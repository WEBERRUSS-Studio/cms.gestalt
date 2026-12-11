<?php

declare(strict_types=1);

namespace gestalt;

use InvalidArgumentException;

/**
 * Legacy-TXT importer (v1.3 TASK-16).
 *
 * Format per the row: a source directory of page directories, each holding
 * a `txt` file of `key: value` lines (title, content, status). The page
 * directory name is the slug. Anything not matching the shape is left
 * alone — this imports a legacy tree, it does not police it.
 */
class TxtImporter extends ImporterBase
{
    public function getName(): string
    {
        return 'txt';
    }

    public function getDescription(): string
    {
        return 'Import a legacy tree of page directories, each with a `txt` file of key: value lines';
    }

    public function validateConfig(array $config): array
    {
        $errors = parent::validateConfig($config);
        $source = (string) ($config['source_dir'] ?? '');
        if ($source === '' || !is_dir($source)) {
            $errors[] = 'A source directory is required (--dir=path/to/legacy/tree).';
        }

        return $errors;
    }

    public function import(array $config): array
    {
        $source = (string) ($config['source_dir'] ?? '');
        if (!is_dir($source)) {
            throw new InvalidArgumentException("Source directory not found: {$source}");
        }
        $collection = $this->resolveCollection($config);

        $report = [];
        foreach (scandir($source) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $file = $source . '/' . $name . '/txt';
            if (!is_file($file)) {
                continue;
            }

            $fields = $this->parseTxt((string) file_get_contents($file));
            $slug = strtolower(preg_replace('/[^a-z0-9_-]/i', '-', $name) ?? $name);
            $title = (string) ($fields['title'] ?? $name);

            $report[] = $this->importEntry($collection, $slug, $title, [
                'title' => $title,
                'content' => (string) ($fields['content'] ?? ''),
                'status' => (string) ($fields['status'] ?? 'published'),
            ]);
        }

        return $report;
    }

    /**
     * `key: value` lines, first separator wins (a content line may
     * contain ": ").
     *
     * @return array<string,string>
     */
    private function parseTxt(string $contents): array
    {
        $fields = [];
        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            $at = strpos($line, ': ');
            if ($at === false) {
                continue;
            }
            $key = strtolower(trim(substr($line, 0, $at)));
            if ($key !== '' && !isset($fields[$key])) {
                $fields[$key] = trim(substr($line, $at + 2));
            }
        }

        return $fields;
    }
}
