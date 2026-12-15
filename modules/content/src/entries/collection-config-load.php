<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - collection config assembly
 *
 * GODFILE-06 split: the config precedence — `_config.yml`, then `_fields.yml`
 * (the blueprint editor's file, which always wins), then the site-config
 * merge, then the injected defaults — plus the C45 half-installed state.
 * Reason: these change when a config's precedence rules change; the
 * collection's identity and read path do not.
 *
 * The trait is the seam that moves instance-state code with ZERO
 * substitution: loadConfig writes three protected properties (config,
 * fileConfig, siteConfig); a class seam would need a public-surface change,
 * which this campaign forbids. GODFILE-04 trait precedent. Bodies verbatim.
 */
trait CollectionConfigLoad
{
    protected function loadConfig(): void
    {
        $configFile = $this->directory . '/_config.yml';
        if (file_exists($configFile)) {
            $raw = @file_get_contents($configFile);
            if ($raw !== false) {
                $parsed = $this->parseYaml($raw, $configFile);
                $this->config = $parsed;
                $this->fileConfig = $parsed;
            } else {
                Log::warning('Cannot read collection config file', ['file' => $configFile]);
            }
        }

        // Load standalone blueprint from _fields.yml (written by the blueprint editor).
        // This takes precedence over any inline blueprint in _config.yml so that
        // editor changes are always reflected.
        $fieldsFile = $this->directory . '/_fields.yml';
        if (file_exists($fieldsFile)) {
            $raw = @file_get_contents($fieldsFile);
            if ($raw !== false) {
                $fieldsConfig = $this->parseYaml($raw, $fieldsFile);
                if (isset($fieldsConfig['fields']) && is_array($fieldsConfig['fields'])) {
                    $this->config['blueprint']['fields'] = $fieldsConfig['fields'];
                }
            } else {
                Log::warning('Cannot read collection fields file', ['file' => $fieldsFile]);
            }
        }

        $siteCollections = $this->getSiteCollections();
        if (isset($siteCollections[$this->name])) {
            $this->config = array_merge($this->config, $siteCollections[$this->name]);
        }
        $this->config['name'] = $this->config['name'] ?? ucfirst($this->name);
        $this->config['template'] = $this->config['template'] ?? $this->name;
        $this->config['entryTemplate'] = $this->entryTemplate();
        $this->config['fields'] = $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
    }

    protected function getSiteCollections(): array
    {
        if ($this->siteConfig === null) {
            $configFile = site_config_file();
            $this->siteConfig = file_exists($configFile) ? include $configFile : [];
        }
        return $this->siteConfig['collections'] ?? [];
    }

    /**
     * The directory is there, its `_config.yml` is not: a half-installed
     * collection (C45).
     *
     * Such a directory stays a collection and stays listed — dropping it from
     * Collection::all() would make content that exists on disk unreachable in the
     * panel and on the frontend. What is lost is the contract that file carries,
     * and it was lost silently. Measured on the E2E stack with `news/_config.yml`
     * deleted and its entries kept (1 513 B file, 12 declared fields):
     *
     *   - the blueprint falls back to title/date/excerpt/content: 12 fields -> 4.
     *     Every value in a field the fallback does not declare stops being
     *     returned by the API and disappears from the entry editor; the file on
     *     disk keeps it, only every reader loses it.
     *   - the fallback `date` is a plain text field without `default: today`, so
     *     the panel's own form can no longer create an entry there: 400 with
     *     {"date": ["The date format is invalid."]} or "The date is required.".
     *   - `type: globals` becomes "collection": the singleton rule and the Site
     *     Settings surface are gone.
     *   - `softDeletes` becomes false: a delete unlinks the file instead of
     *     moving it to content/trash/ — beyond recovery.
     *   - entryTemplate falls back to <name>.php (news-item.php -> news.php).
     *
     * Nothing logged and no field said so, so an unconfigured collection looked
     * exactly like a configured one. This method names the state: the panel
     * surfaces it, api/collections/create.php can complete the collection, and a
     * caller that needs the schema (the E2E seed) stops guessing from the name.
     */
    public function hasMissingConfig(): bool
    {
        return is_dir($this->directory) && !file_exists($this->directory . '/_config.yml');
    }
}
