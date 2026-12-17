<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - collection create / write path
 *
 * GODFILE-06 split: the create policy — create (sanitize, locale suffix,
 * collision counter, throw on save failure), ensureSingleton (the globals
 * shell), createDirectory (the _config.yml write) and defaultFieldType.
 * Reason: these change when the create policy changes; the collection's
 * identity and read path do not.
 *
 * The trait is the seam that moves instance-state code with ZERO
 * substitution: the write path reads $directory and $config. GODFILE-05
 * EntryWrite precedent. Bodies verbatim (the tab-indented blocks of the
 * original were normalised — whitespace only, no line-count change).
 */
trait CollectionCreate
{
    public function create(array $data = []): Entry
    {
        $data = Entry::sanitizeFields($data, $this->blueprint());
        if (empty($data['title'])) throw new \Exception('Title is required for entries.');
        $date = $data['date'] ?? date('Y-m-d');
        $slug = preg_replace('/[^a-z0-9_-]/', '-', strtolower($data['slug'] ?? $data['title']));
        $slug = trim($slug, '-');

        // QUALITY-92 (issue #574): the identity claim becomes a gate HERE.
        // Revisions key on (collection, slug), so a slug may name ONE entry
        // in a collection — the de-collision that used to look only at the
        // same-day FILENAME now asks the SLUG across the whole collection
        // (every date, every locale variant), and a slug whose revision
        // family outlived its entry (the recorded delete posture) is taken
        // too: a new entry must never inherit a dead entry's history. The
        // counter mechanism is the one this method already had — the scope
        // of what it asks is what the identity decision changes.
        // Translation shares its slug by design (Entry::cloneToLocale), and
        // does not pass through this door.
        $candidate = $slug;
        $counter = 1;
        while ($this->entrySlugTaken($candidate)) {
            $candidate = $slug . '-' . $counter;
            $counter++;
        }
        $slug = $candidate;

        $locale = $data['locale'] ?? null;
        $defaultLocale = config('locale.default_locale', 'en');
        $availableLocales = config('locale.available_locales', ['en']);
        $localeSuffix = '';
        if ($locale !== null && in_array($locale, $availableLocales) && $locale !== $defaultLocale) {
            $localeSuffix = ".{$locale}";
        }

        $filename = "{$date}.{$slug}{$localeSuffix}.md";
        if (file_exists($this->directory . '/' . $filename)) {
            $counter = 1;
            while (file_exists($this->directory . "/" . $date . "." . $slug . "-" . $counter . $localeSuffix . ".md")) $counter++;
            $filename = "{$date}.{$slug}-{$counter}{$localeSuffix}.md";
        }

        $entry = new Entry($this->directory, $filename, $this);
        $result = $entry->save($data);

        if ($result !== true) {
            // Entry::save() returns a validation array on failure — truthy, but no
            // file was written. Returning the entry anyway made every caller
            // (api/entries/duplicate.php among them) report a successful create
            // for an entry that does not exist.
            $errors = is_array($result) ? ($result['errors'] ?? []) : [];
            throw new \Exception(
                'Entry could not be created: ' . ($errors ? implode('; ', (array) $errors) : 'write failed')
            );
        }
        return $entry;
    }

    /**
     * Is this entry slug claimed in this collection? Two answers, one rule
     * (QUALITY-92, issue #574): an entry carries it — any date, any locale
     * variant (findBySlug matches the parsed slug, which is what revisions
     * key on); or its revision FAMILY outlives it — the delete posture keeps
     * snapshots, and a new entry created onto that slug would be served the
     * dead entry's history as its own.
     */
    private function entrySlugTaken(string $slug): bool
    {
        if ($this->entries()->findBySlug($slug) !== null) {
            return true;
        }

        // The family question goes through the Revision surface, not a raw
        // path: the StorageBoundaryTest rule (this file names no storage
        // constant) and Revision::count IS the question — a family with
        // snapshots can be inherited, an empty stale directory carries
        // nothing to inherit.
        return Revision::count($this, $slug) > 0;
    }

    /**
     * Ensure the globals singleton entry exists and return it.
     *
     * A globals collection has exactly one entry (the singleton). When none
     * exists yet (freshly created globals collection), create it idempotently
     * with a stable filename so the panel can edit it in place. For a normal
     * collection this throws -- use create() there.
     *
     * @return Entry The singleton entry.
     */
    public function ensureSingleton(): Entry
    {
        if (!$this->isGlobals()) {
            throw new \LogicException('ensureSingleton() is only for globals collections.');
        }
        $entries = $this->entries();
        if ($entries->count() >= 1) {
            return $entries->first();
        }
        if (!is_dir($this->directory)) {
            $this->createDirectory();
        }
        $filename = 'globals.md';
        $entry = new Entry($this->directory, $filename, $this);
        // Skip validation: the singleton is created as an empty draft shell.
        // Required fields are filled in via the panel form and enforced on
        // save (Entry::save validates there) — validating here would make the
        // first open of a globals collection with required fields impossible.
        $result = $entry->save(['title' => $this->name()], true);
        if ($result !== true) {
            $errors = is_array($result) ? ($result['errors'] ?? []) : [];
            throw new \Exception(
                'Globals singleton could not be created: ' . implode('; ', (array) $errors)
            );
        }
        return $entry;
    }

    public function createDirectory(): bool
    {
        if (!is_dir($this->directory)) {
            if (!mkdir($this->directory, 0755, true)) {
                return false;
            }
        }
        $configFile = $this->directory . '/_config.yml';
        if (!file_exists($configFile)) {
            $fields = $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
            $yaml = "name: {$this->name()}\n";
            $yaml .= "template: {$this->template()}\n";
            $yaml .= "entryTemplate: {$this->entryTemplate()}\n";
            if ($this->isGlobals()) {
                $yaml .= "type: globals\n";
            }
            // The trash behavior is declared in this file (softDeletesEnabled()
            // reads it), so a collection created with it declared must keep it.
            // Without this line the wizard/endpoint could only ever create a
            // collection that deletes entries beyond recovery.
            if (!empty($this->config['softDeletes'])) {
                $yaml .= "softDeletes: true\n";
            }
            // Field schemas belong under blueprint: fields: — that is what
            // Blueprint reads and what hand-authored collections look like.
            // Writing them at the top level made the next reader attach them
            // to the preceding key instead.
            $yaml .= "blueprint:\n  fields:\n";
            foreach ($fields as $field) {
                $yaml .= "    {$field}:\n      type: " . $this->defaultFieldType((string) $field) . "\n";
            }
            atomicFilePutContents($configFile, $yaml);
        }
        return true;
    }

    /**
     * Field type a freshly created collection starts a blueprint field with.
     * Only the input type is chosen here; labels and options are the blueprint
     * editor's job.
     */
    protected function defaultFieldType(string $field): string
    {
        return match ($field) {
            'date' => 'date',
            'excerpt', 'content' => 'textarea',
            default => 'text',
        };
    }
}
