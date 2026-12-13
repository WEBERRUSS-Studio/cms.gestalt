<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;
use gestalt\Site;

/**
 * blueprint:show — the structure read on the terminal (Decision 0060, E4/E5).
 *
 * The panel keeps the blueprint reads; this is the same view for the operator
 * channel: the stored fields of a page (--page=) or a collection
 * (--collection=) as JSON. The shapes mirror the panel's reads — a page's raw
 * stored fields, a collection's exported blueprint — so what the terminal
 * prints is what the editor shows.
 */
class BlueprintShowCommand extends Command
{
    public function getName(): string
    {
        return 'blueprint:show';
    }

    public function getDescription(): string
    {
        return 'Show a blueprint as JSON (--page=<slug> or --collection=<name>)';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);

        $page = self::flag($flags, 'page');
        $collection = self::flag($flags, 'collection');

        if (($page === '') === ($collection === '')) {
            $console->error('Usage: blueprint:show --page=<slug> | --collection=<name> (exactly one).');
            return 1;
        }

        if ($page !== '') {
            $site = new Site();
            $found = $site->find($page);
            if ($found === null) {
                $console->error("Page '{$page}' not found.");
                return 1;
            }
            $fields = $found->rawBlueprintFields();
        } else {
            $found = Collection::findByName($collection);
            if ($found === null) {
                $console->error("Collection '{$collection}' not found.");
                return 1;
            }
            $fields = $found->blueprint()->export();
        }

        $json = json_encode($fields, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $console->error('The stored blueprint could not be encoded as JSON.');
            return 1;
        }

        $console->info($json);
        return 0;
    }
}
