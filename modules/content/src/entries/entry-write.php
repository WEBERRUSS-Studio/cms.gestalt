<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;
use gestalt\utils\FieldVersion;

/**
 * gestalt - entry write path
 *
 * GODFILE-05 split: the write semantics — recordRevision, save (the C55
 * read-modify-write), fieldsOnDisk, renderFields, saveAs. Reason: these
 * change when the write policy changes (locking, merge, identity,
 * revisions); the entry's identity and read path do not.
 *
 * The trait is the seam that moves instance-state code with ZERO
 * substitution: the write path reads and writes five protected properties
 * (fields, dirty, exists, filename, collection); a class seam would need
 * a public-surface change, which this campaign forbids. Bodies verbatim —
 * the C55 merge comments travel with the code they explain.
 */
trait EntryWrite
{
    public function recordRevision(string $by = 'admin', string $summary = ''): ?Revision
    {
        if ($this->collection === null || !$this->collection->revisionsEnabled()) {
            return null;
        }

        try {
            return Revision::save($this->collection, $this, $by, $summary);
        } catch (\Exception $e) {
            error_log('[gestalt] Failed to record entry revision: ' . $e->getMessage());
            return null;
        }
    }

    public function save(array $data = [], bool $skipValidation = false, ?array $precondition = null): bool|array
    {
        $filePath = $this->getFilePath();
        // FORMAT-08's third door: an existing ambiguous file is not a valid
        // read-modify-write base. Refuse before identity, revision, or bytes move.
        if ($this->refuseBrokenFenceWrite($filePath)) {
            return false;
        }

        // Ensure a stable identity exists for i18n stability
        if (!$this->has('___id')) {
            $this->set('___id', bin2hex(random_bytes(16)));
        }

        // Validate data if provided (callers that pre-validate can pass $skipValidation = true)
        if (!$skipValidation && !empty($data)) {
            $validation = $this->validateFields($data);
            if (!$validation['valid']) {
                return $validation;
            }
        }

        // Server-side conditional field filtering: strip values for fields
        // whose 'if' conditions evaluate to false. This prevents clients from
        // saving data for conditionally-hidden fields via direct API calls.
        if ($this->collection !== null && !empty($data)) {
            $blueprint = $this->collection->blueprint();
            $data = $blueprint->filterConditionalFields($data);
        }

        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            try {
                if (!mkdir($dir, 0755, true)) {
                    return false;
                }
            } catch (\Throwable $e) {
                Log::error('Failed to create entry directory', ['dir' => $dir, 'error' => $e->getMessage()]);
                return false;
            }
        }

        // Read-modify-write under one lock (C55). The file is re-read HERE, at
        // the moment of the write, and only what this instance changed is
        // applied. Before this, a save carried the field set of a copy loaded
        // earlier and wrote all of it back - so a concurrent save of a
        // different field was reverted, with a success response. The lock that
        // wrapped only the write serialised torn files, never concurrent edits.
        //
        // Decision 0063: a wire writer that carries a version precondition is
        // checked HERE, against this fresh read, before the revision and before
        // the merge. A stale same-field claim returns a conflict answer with the
        // disk state — no write, no revision. Token-less writers (imports,
        // restore, CLI) carry no claim and keep C55/0036 semantics unchanged.
        // The revision moved inside the lock for every writer: same snapshot,
        // same order relative to the merge, now serialized with the write.
        $bytes = withContentWriteLock($filePath, function () use ($filePath, $data, $precondition) {
            // The file may have changed between the first check and this lock.
            // Recheck the fresh bytes before a revision or a write can occur.
            if ($this->refuseBrokenFenceWrite($filePath)) {
                return false;
            }
            $onDisk = $this->fieldsOnDisk($filePath);

            if ($precondition !== null) {
                $declared = FieldVersion::declaredForEntry(
                    $this->collection !== null ? $this->collection->blueprint()->fields() : []
                );
                $resolution = FieldVersion::resolve(
                    $data,
                    $precondition['fields'],
                    $onDisk,
                    $declared
                );
                if ($resolution['conflicting'] !== []) {
                    return ['conflict' => ['fields' => $resolution['conflicting'], 'disk' => $onDisk]];
                }
                // Only the fields this call actually changed against its own
                // claim are written: a full-form save that carries someone
                // else's newer field untouched merges it through (C55, made
                // claim-aware).
                $data = $resolution['changed'];
            }

            if ($this->collection !== null && $this->collection->revisionsEnabled() && $this->exists) {
                $revision = $this->recordRevision();
                if ($revision === null) {
                    // Revision save failed - log but continue
                    error_log('[gestalt] Failed to record revision for entry: ' . $this->filename);
                }
            }

            // The instance takes this call's values only after the revision
            // recorded the state it replaces (the recovery leg of 0036, kept
            // whole by 0063) and after any precondition check.
            foreach ($data as $key => $value) {
                $this->fields[$key] = $value;
                $this->dirty[$key] = true;
            }

            // A target that does not exist yet - first save, rename, duplicate, the first
            // locale copy - has nothing to merge onto: the whole loaded field set IS
            // the new file, exactly as before this change (saveAs depends on it).
            $merged = $onDisk === [] ? $this->fields : $onDisk;
            foreach ($this->dirty as $name => $wasSet) {
                if (array_key_exists($name, $this->fields)) {
                    // The format lowercases every field name on read
                    // (parseContentFile), so the merged key follows suit.
                    $merged[strtolower($name)] = $this->fields[$name];
                }
            }

            // The identity belongs to the file, not to whichever writer is
            // second: two first saves of a new entry must not mint two ids.
            if (isset($onDisk['___id'])) {
                $merged['___id'] = $onDisk['___id'];
            }

            if (!isset($merged['status'])) {
                $merged['status'] = 'published';
            }

            $this->fields = $merged;

            $written = atomicFilePutContents($filePath, rtrim($this->renderFields($merged)) . "\n");

            // QUALITY-58: the instance reflects what was WRITTEN — the wire
            // shape, not the submitted shape. The grammar encodes a flat array
            // as a comma-separated list (encodeBlockFieldValue), so a submitted
            // ['a','b'] and the stored 'a, b' are two shapes of one value. A
            // claim read from the instance must fingerprint-match the disk or a
            // no-op save self-conflicts (0063's no-self-conflict rule); and the
            // view's parsers (tags()) expect the wire shape, not the submitted
            // array they were handed on the way in.
            if ($written !== false) {
                $this->fields = $this->fieldsOnDisk($filePath);
            }

            return $written;
        });
        if (is_array($bytes) && isset($bytes['conflict'])) {
            // Decision 0063: the lock answered a collision — nothing was
            // written, so nothing about this instance's state may move.
            return $bytes;
        }
        $result = $bytes !== false;
        if ($result) {
            // What this call changed is on disk now; a later save of the same
            // instance must not push it over a newer edit by someone else (C55).
            $this->dirty = [];
            $this->exists = true;
            $this->invalidateCache();
        }

        return $result;
    }

    /**
     * The fields as they are on this entry's file right now — the unparsed,
     * disk-canonical view the version precondition hashes (Decision 0063).
     * Every door that mints or checks a claim reads through this, so a claim
     * minted at one door can never disagree byte-wise with a check at another.
     *
     * @return array<string,string> (empty when the file does not exist yet)
     */
    public function storedFields(): array
    {
        return $this->fieldsOnDisk($this->getFilePath());
    }

    /**
     * The entry's fields as they are on disk at this moment.
     *
     * @param string $filePath The entry file.
     * @return array<string,string> (empty when the file does not exist yet)
     */
    protected function fieldsOnDisk(string $filePath): array
    {
        // A writer that waited on the lock must not see the previous stat cache.
        clearstatcache(true, $filePath);
        $raw = @file_get_contents($filePath);

        return $raw === false ? [] : ContentReader::read($raw, $filePath);
    }

    /**
     * Refuse a write whose existing file is the FORMAT-08 ambiguous shape.
     * The shape test stays in ContentReader; this seam owns only the refusal
     * and its file-named alarm. A missing file is a normal first save.
     */
    private function refuseBrokenFenceWrite(?string $filePath): bool
    {
        if ($filePath === null || !is_file($filePath)) {
            return false;
        }
        clearstatcache(true, $filePath);
        $raw = @file_get_contents($filePath);
        if ($raw === false || !ContentReader::openerWithoutCloser($raw)) {
            return false;
        }

        Log::warning(sprintf(
            'Entry write refused %s — the frontmatter fence opens but never closes; alarm + skip, never reinterpret',
            $filePath
        ));
        return true;
    }

    /**
     * Render the frontmatter file shape.
     *
     * The grammar lives in `renderBlockFields()` (core/helpers.php), shared with
     * `Content` — the two copies used to disagree about arrays, and only the JSON
     * half round-trips a structure field (E32, QUALITY-25).
     *
     * @param array<string,mixed> $fields Field name => value.
     * @return string File body without the final newline.
     */
    protected function renderFields(array $fields): string
    {
        return renderBlockFields($fields);
    }

    public function saveAs(string $newFilename, array $data = []): bool|array
    {
        // Validate BEFORE any file operation to prevent data loss
        if (!empty($data)) {
            $validation = $this->validateFields($data);
            if (!$validation['valid']) {
                return $validation;
            }
        }

        $oldPath = $this->exists ? $this->getFilePath() : null;
        $newFilename = basename($newFilename);
        $nameChanges = $oldPath !== null && $oldPath !== ($this->directory . '/' . $newFilename);

        if ($nameChanges && $this->collection !== null) {
            // Occupancy, the target write and removal of the source are one
            // collection-level critical section. Otherwise a create can take
            // the target between the check and the rename.
            $result = $this->collection->withEntryWriteLock(
                fn() => $this->saveAsAt($newFilename, $data, $oldPath, true)
            );
            return $result === false ? false : $result;
        }

        return $this->saveAsAt($newFilename, $data, $oldPath, false);
    }

    private function saveAsAt(string $newFilename, array $data, ?string $oldPath, bool $checkIdentity): bool|array
    {
        // save() checks its target after the filename has changed. Check a
        // different source now too, before that rename can expose a new file.
        $newPath = $this->directory . '/' . $newFilename;
        if ($oldPath !== null && $oldPath !== $newPath && $this->refuseBrokenFenceWrite($oldPath)) {
            return false;
        }

        $newSlug = EntryFilename::parse($newFilename)['slug'];
        if ($checkIdentity && $this->collection !== null) {
            $taken = $this->collection->entrySlugTaken(
                $newSlug,
                $oldPath !== null ? basename($oldPath) : null,
                $newSlug !== $this->slug
            );
            if ($taken) {
                return ['conflict' => ['slug' => $newSlug]];
            }
        }

        $oldFilename = $this->filename;
        $oldSlug = $this->slug;
        $this->filename = $newFilename;
        $this->slug = $newSlug;
        $result = $this->save($data, true); // already validated above

        if ($result !== true) {
            // A refused write must not leave the in-memory entry pointing at
            // the target while its source is still on disk.
            $this->filename = $oldFilename;
            $this->slug = $oldSlug;
            return $result;
        }

        // The old file is removed only after the new file was written. A
        // failed save (disk full, permissions, identity conflict) loses no
        // entry and leaves the occupant untouched.
        if ($oldPath !== null && $oldPath !== ($this->directory . '/' . $this->filename) && file_exists($oldPath)) {
            if (!@unlink($oldPath)) {
                Log::warning('saveAs: failed to remove old entry file', ['old' => $oldPath]);
            } else {
                // save() invalidated before this final source removal; a warm
                // in between may have cached both the old discovery body and
                // the old entry list. Repeat the complete invalidation seam.
                $this->invalidateCache();
            }
        }

        return true;
    }
}
