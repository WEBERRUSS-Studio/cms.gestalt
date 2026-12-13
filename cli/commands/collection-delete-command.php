<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;
use gestalt\FileUtil;
use gestalt\Log;

/**
 * collection:delete — the removal door (Decision 0060, E5).
 *
 * The domain surface is a hard delete (measured: Collection::delete() walks
 * the directory and unlinks everything) — so the CLI archives the whole
 * collection directory to `.backups/collections/<name>/<ts>/` FIRST and only
 * then deletes: the operator channel must not be the most destructive path in
 * the product. The name is retyped unless `--yes`; a pipe gets the refusal
 * pointing at --yes, never silence (EXTUX E5/E6).
 */
class CollectionDeleteCommand extends Command
{
    public function getName(): string
    {
        return 'collection:delete';
    }

    public function getDescription(): string
    {
        return 'Delete a collection (--name=<name>) — archives to .backups/ first [--yes]';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);
        $name = self::flag($flags, 'name');

        if ($name === '') {
            $console->error('Usage: collection:delete --name=<name> [--yes].');
            return 1;
        }

        $collection = Collection::findByName($name);
        if ($collection === null) {
            $console->error("Collection '{$name}' not found.");
            return 1;
        }

        if (!isset($flags['yes'])) {
            $console->info(sprintf(
                "Deleting collection '%s' — %s — archives the whole directory first, then removes it.",
                $name,
                $this->entryCount($collection)
            ));
            $answer = $console->ask("Type the collection name '{$name}' to confirm deletion: ");
            if ($answer === null) {
                $console->error('Refused — nothing deleted. On a pipe, pass --yes to confirm non-interactively.');
                return 1;
            }
            if ($answer !== $name) {
                $console->error('Refused — the retyped name does not match. Nothing deleted.');
                return 1;
            }
        }

        // Archive FIRST — the state lives in .backups/ (the directory the
        // shipped server rules deny at the web level) before the tree goes.
        $archiveRoot = dirname(CONTENT_DIR) . '/.backups/collections/' . $name;
        $timestamp = date('Y-m-d_His');
        if (is_dir($archiveRoot . '/' . $timestamp)) {
            $timestamp .= '-' . substr(uniqid('', true), -4);
        }
        $archive = $archiveRoot . '/' . $timestamp;

        if (!is_dir(dirname($archive)) && !@mkdir(dirname($archive), 0755, true) && !is_dir(dirname($archive))) {
            $console->error('Could not create the archive directory — nothing deleted.');
            return 1;
        }
        if (!FileUtil::recursiveCopy($collection->directory(), $archive)) {
            $console->error('Archiving failed — nothing deleted. The collection is untouched.');
            return 1;
        }

        // The same surface the endpoint uses, plus its cache invalidation:
        // the module's own per-locale clearCache() and the collections list.
        $collection->delete();
        Collection::clearCache($name);
        cache()->forget('collections:list');

        Log::info('Collection deleted', ['name' => $name, 'archive' => $archive]);
        $console->info("Collection '{$name}' deleted.");
        $console->info("The archive lives in {$archive} — code and content come from there if you change your mind.");

        return 0;
    }

    private function entryCount(Collection $collection): string
    {
        try {
            $count = count($collection->entries());
        } catch (\Throwable) {
            return 'entries unknown';
        }
        return $count === 1 ? '1 entry' : "{$count} entries";
    }
}
