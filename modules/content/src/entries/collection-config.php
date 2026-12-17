<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\YamlParser;

/**
 * gestalt - Collection Config
 *
 * The write side of a collection's `_config.yml`: what a panel save may
 * change, what it must carry over, and how the file is written.
 *
 * PILLAR-07 wave 3 moved this out of api/collections/update.php. The endpoint
 * keeps the URL, the gate, the CSRF/rate-limit pair and the response envelope;
 * the merge rules below are the collection domain.
 */
class CollectionConfig
{
    /**
     * The config keys a write door carries as length-capped strings — ONE rule
     * for every door (QUALITY-100, issue #566): the trio used to be restated
     * at api/collections/update.php and at the CLI's collection:config, the
     * sharing kept only as a comment. A cap changed at one door then silently
     * weakens the other; here the (key, cap) pair has one home, next to the
     * merge() and save() this class already owns. Sanitizer::string is the
     * single sink (trim, tag-strip, mb_substr).
     *
     * Presence semantics belong to each door's transport — a key the door did
     * not send stays unsent, it is never invented here (C44's lesson).
     *
     * @param array<string,mixed> $input raw door input
     * @return array<string,mixed> the same input with the trio sanitized
     */
    public static function sanitizeStrings(array $input): array
    {
        foreach (['name', 'template', 'entryTemplate'] as $key) {
            if (array_key_exists($key, $input)) {
                $input[$key] = Sanitizer::string((string) $input[$key], 255);
            }
        }

        return $input;
    }

    /**
     * Merge a save onto the config the file already holds.
     *
     * The config the file holds is the base of this write (C44). What sat here
     * before built the file from the six keys the endpoint knew, so one click
     * on Save in the panel's Collection Settings modal rewrote _config.yml from
     * scratch. On the shipped news collection that measured 1513 B -> 196 B: the
     * 12-field blueprint (its labels, types, select options, required flags)
     * collapsed into a bare name list, and `softDeletes: true` and
     * `revisions: false` were gone. softDeletes is not cosmetics — with it gone
     * the next delete stops going to the trash, and the entry file is beyond
     * recovery. Only keys the request carries are replaced; everything else the
     * collection declares is carried over.
     *
     * @param array<string,mixed> $input sanitized request values
     * @return array<string,mixed> the config to write
     */
    public static function merge(Collection $collection, array $input): array
    {
        $config = $collection->fileConfig();

        $config['name'] = $input['name'] ?: ($config['name'] ?? $collection->name());
        $config['template'] = $input['template'] ?: ($config['template'] ?? $collection->template());
        $config['entryTemplate'] = $input['entryTemplate'] ?: ($config['entryTemplate'] ?? $collection->entryTemplate());

        $fields = $input['fields'] ?? null;
        if (is_array($fields)) {
            $config['fields'] = $fields;
        } elseif (is_string($fields)) {
            $config['fields'] = array_filter(array_map('trim', explode(',', $fields)));
        }

        // The trash flag is a managed value: create.php takes it since C31, and
        // a save sets it when the request declares it instead of losing it when
        // the request does not mention it.
        if (array_key_exists('softDeletes', $input)) {
            $config['softDeletes'] = filter_var($input['softDeletes'], FILTER_VALIDATE_BOOLEAN);
        }

        // Structured field schemas arrive as JSON.
        $blueprintJson = $input['blueprint'] ?? null;
        if ($blueprintJson !== null && is_string($blueprintJson) && trim($blueprintJson) !== '') {
            $decoded = json_decode($blueprintJson, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $config['blueprint'] = $decoded;
            }
        }

        // A globals collection has to stay globals: the flag is what makes it
        // the singleton, and this file is rewritten here.
        if ($collection->isGlobals()) {
            $config['type'] = 'globals';
        }

        return $config;
    }

    /**
     * Write the config and invalidate the entry-list caches.
     *
     * The dumper is the pair of the parser that reads this file back, so the
     * config survives the round trip with every key it declares. The writer
     * this replaces escaped values by hand and re-emitted nested sections at
     * fixed indents that parse() then misread.
     */
    public static function save(Collection $collection, array $config): bool
    {
        $yaml = YamlParser::dumpConfig($config);

        if (!is_dir($collection->directory())) {
            mkdir($collection->directory(), 0755, true);
        }

        $configFile = $collection->directory() . '/_config.yml';
        if (atomicFilePutContents($configFile, $yaml) === false) {
            return false;
        }

        // Entry lists are cached per locale — Collection::clearCache() is the
        // module's own invalidator and knows every locale key. The list of
        // collections itself is cached under one bare key.
        Collection::clearCache($collection->slug());
        cache()->forget('collections:list');

        return true;
    }
}