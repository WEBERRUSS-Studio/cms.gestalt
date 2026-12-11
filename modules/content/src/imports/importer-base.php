<?php

declare(strict_types=1);

namespace gestalt;

use InvalidArgumentException;
use Throwable;

/**
 * Shared mechanics for content importers (v1.3 TASK-16).
 *
 * One collection per run, the shipped creation path only, and one rule no
 * importer may skip: an entry that already exists is SKIPPED, never
 * overwritten. Migrations collide with reality — an operator's edited page
 * outranks the foreign copy, and a silent duplicate or overwrite would make
 * the safe drill (import twice, check) destructive.
 */
abstract class ImporterBase implements ContentImporter
{
    /**
     * @param array<string,mixed> $config
     */
    protected function resolveCollection(array $config): Collection
    {
        $name = (string) ($config['collection'] ?? '');
        $collection = $name !== '' ? Collection::findByName($name) : null;
        if ($collection === null) {
            throw new InvalidArgumentException(
                "Unknown collection '$name' — create it first (cli/gestalt make:collection --name={$name})."
            );
        }

        return $collection;
    }

    /**
     * @param array<string,mixed> $data entry data (title, content, ...)
     * @return array{slug:string,title:string,status:string}
     */
    protected function importEntry(Collection $collection, string $slug, string $title, array $data): array
    {
        if ($collection->find($slug) !== null) {
            return ['slug' => $slug, 'title' => $title, 'status' => 'skipped (already exists)'];
        }

        try {
            $collection->create($data + ['slug' => $slug]);
        } catch (Throwable $error) {
            // Iron Loop at item level: one broken source page must not
            // abandon the rest of the run.
            return ['slug' => $slug, 'title' => $title, 'status' => 'failed: ' . $error->getMessage()];
        }

        return ['slug' => $slug, 'title' => $title, 'status' => 'imported'];
    }

    /**
     * @param array<string,mixed> $config
     * @return array<int,string>
     */
    public function validateConfig(array $config): array
    {
        $errors = [];
        $name = (string) ($config['collection'] ?? '');
        if ($name === '') {
            $errors[] = 'A target collection is required.';
        } elseif (Collection::findByName($name) === null) {
            $errors[] = "Unknown collection '$name' — create it first (cli/gestalt make:collection --name={$name}).";
        }

        return $errors;
    }
}
