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
