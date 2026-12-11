<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;

/**
 * make:collection — creation through the shipped path, not a hand-rolled file.
 *
 * The row's sketch wrote `content/collections/<name>.yml` with a field-list
 * format the product never reads; hand-rolled blueprint writers are exactly
 * what once turned eleven fields into three (v1.2 TASK-05 note on
 * collections/update.php). This command rides the same calls as
 * api/collections/create.php: Collection::setConfig() +
 * createDirectory() write the real `_config.yml`, and the same cache
 * invalidation follows. Field TYPES start at their default and are refined
 * in the blueprint editor — the command does not fake a blueprint UI.
 */
class MakeCollectionCommand extends Command
{
    public function getName(): string
    {
        return 'make:collection';
    }

    public function getDescription(): string
    {
        return 'Create a collection (--name= [--title=] [--fields=] [--soft-deletes])';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);

        $name = self::flag($flags, 'name');
        if ($name === '') {
            $name = (string) $console->ask('Collection name:');
        }
        $name = trim(preg_replace('/[^a-z0-9_-]/', '-', strtolower($name)) ?? '', '-');
        if ($name === '') {
            $console->error('Missing --name (make:collection --name=blog).');
            return 1;
        }

        $collection = new Collection($name);
        if ($collection->exists() && !$collection->hasMissingConfig()) {
            $console->error("Collection '$name' already exists.");
            return 1;
        }

        $fields = array_values(array_filter(array_map(
            static fn (string $field): string => trim($field),
            explode(',', self::flag($flags, 'fields'))
        ), static fn (string $field): bool => $field !== ''));
        if ($fields === []) {
            $fields = ['title', 'date', 'excerpt', 'content'];
        }

        $collection->setConfig([
            'name'          => self::flag($flags, 'title') ?: ucfirst($name),
            'template'      => $name,
            'entryTemplate' => '',
            'fields'        => $fields,
            'softDeletes'   => isset($flags['soft-deletes']),
        ]);

        if (!$collection->createDirectory()) {
            $console->error("Failed to create the collection directory. Check file permissions.");
            return 1;
        }

        foreach (config('locale.available_locales', ['en']) as $locale) {
            cache()->forget('collection:entries:' . $name . ':' . $locale);
            cache()->forget('collection:published:' . $name . ':' . $locale);
        }
        cache()->forget('collections:list');

        $console->info("Collection '$name' created at " . $collection->directory() . '.');
        return 0;
    }
}
