<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;

/**
 * make:entry — Entry::create through the collection's own save path
 * (same as api/entries/create.php rides): frontmatter, slug, revisions and
 * cache consistency are the content module's, never re-implemented here.
 */
class MakeEntryCommand extends Command
{
    public function getName(): string
    {
        return 'make:entry';
    }

    public function getDescription(): string
    {
        return 'Create an entry (make:entry <collection> --title=)';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);

        $collectionName = (string) ($positional[0] ?? self::flag($flags, 'collection'));
        $collection = $collectionName === '' ? null : Collection::findByName($collectionName);
        if ($collection === null) {
            $console->error("Collection '$collectionName' not found. Create it first: make:collection --name=$collectionName");
            return 1;
        }

        $title = self::flag($flags, 'title');
        if ($title === '') {
            $title = (string) $console->ask('Entry title:');
        }
        if ($title === '') {
            $console->error('Missing --title (make:entry ' . $collectionName . ' --title="First Word").');
            return 1;
        }

        $data = ['title' => $title];
        $status = self::flag($flags, 'status');
        if ($status !== '') {
            $data['status'] = $status;
        }

        $entry = $collection->create($data);
        $console->info("Entry '$title' created in '$collectionName' (" . $entry->id() . ').');
        return 0;
    }
}
