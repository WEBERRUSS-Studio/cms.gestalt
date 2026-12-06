<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\YamlParser;

/**
 * gestalt - Blueprint Fields
 *
 * The collection blueprint file (`<collection>/_fields.yml`): the field map
 * the panel's blueprint editor writes, and the cache invalidation a blueprint
 * change requires.
 *
 * PILLAR-07 wave 3 moved this out of api/blueprints/update.php. The endpoint
 * keeps the URL, the gate, the CSRF/rate-limit pair and the response envelope;
 * the file format and its cache consequences belong to the content module.
 *
 * Why a separate file from `_config.yml`: Collection::loadConfig() reads this
 * one after the config and lets it win for `blueprint.fields`, so editor
 * changes are always reflected and a config save never overwrites them.
 */
class BlueprintFields
{
    /**
     * Write the field map and invalidate the entry-list caches.
     *
     * @param array<string,mixed> $blueprint the decoded blueprint (its `fields` key is stored)
     * @return bool false when the file could not be written
     */
    public static function save(Collection $collection, array $blueprint): bool
    {
        // Serialize via the shared dumper (round-trip-safe quoting). A
        // blueprint without a usable `fields` key empties the map — the panel
        // sent an explicit empty blueprint, and writing nothing would leave the
        // old fields in place while reporting success.
        $fieldsMap = (isset($blueprint['fields']) && is_array($blueprint['fields']))
            ? $blueprint['fields']
            : [];

        $yaml = YamlParser::dumpFields($fieldsMap);
        $fieldsFile = $collection->directory() . '/_fields.yml';

        if (!is_dir($collection->directory())) {
            mkdir($collection->directory(), 0755, true);
        }

        if (atomicFilePutContents($fieldsFile, $yaml) === false) {
            return false;
        }

        // Entry lists are cached per locale — Collection::clearCache() is the
        // module's own invalidator and knows every locale key.
        Collection::clearCache($collection->slug());

        return true;
    }
}