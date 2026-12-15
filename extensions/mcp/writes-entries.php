<?php

declare(strict_types=1);

/**
 * mcp — the entry draft-write handlers (MCP-05, catalog §6).
 *
 * create_entry_draft, update_entry_draft, set_translation_draft — every one
 * of them riding the content module's own save seams and validation, with
 * the published-target rule enforced at the seam: only a draft is writable,
 * a published target refuses by name (catalog §6/§7). The shared policy
 * lives in writes.php; the registry entry for each handler rides there too.
 */

use gestalt\Collection;
use gestalt\Entry;
use gestalt\EntryFilename;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Locale;
use gestalt\Revision;
use gestalt\Sanitizer;
use gestalt\Validator;

/**
 * The locale variant of a base entry, loaded directly — the module's locale
 * view resolves listings to the base entry (pinned: MCP-03's read test,
 * CollectionSplitSeamsTest), so a variant target is built through the same
 * filename grammar the clone seam uses (EntryFilename::parse + withLocale,
 * the cloneTo pattern) and the Entry's own loader reads it from disk. A
 * variant lookup through the listing would answer the BASE — and a write
 * aimed at a variant would silently overwrite the base.
 */
function mcp_variant_entry(Collection $collection, Entry $base, string $locale): ?Entry
{
    $parsed = EntryFilename::parse($base->filename());
    $filename = EntryFilename::withLocale($parsed['date'], $parsed['slug'], $locale);
    $variant = new Entry($base->directory(), $filename, $collection, $locale);

    return $variant->exists() ? $variant : null;
}

/**
 * The entry projection every write result carries — the same slice get_entry
 * answers (the body rides under the catalog's "body" name, the panel's
 * "content" key feeding it; MCP-03 named the mapping).
 *
 * @return array<string, mixed>
 */
function mcp_entry_projection(Entry $entry): array
{
    $data = $entry->toArray();

    return [
        'slug' => $data['slug'],
        'status' => $data['status'],
        'locale' => $data['locale'],
        'title' => $data['title'],
        'fields' => $data['fields'] ?? [],
        'body' => $data['content'] ?? '',
    ];
}

/**
 * The revision head a write created (criterion 3): a human reviewer sees the
 * agent's pass in the panel's revision history. Null when the write created
 * none (a born-draft create records no revision — the entry did not exist).
 *
 * @return array<string, mixed>|null
 */
function mcp_revision_head(Collection $collection, string $slug): ?array
{
    $head = Revision::getHistory($collection, $slug);

    return $head === [] ? null : [
        'number' => $head[0]->version(),
        'date' => $head[0]->createdAtFormatted(),
    ];
}

/**
 * The update/translation field build, shared: the base fields from the
 * argument object (null keeps the stored value — the panel's partial-update
 * semantics), the body as the content channel, the custom fields through
 * the whitelist and the type policy. Null answers "a slug was submitted" —
 * the caller refuses the rename by name (a silent drop would orphan the
 * locale files, the update path's own warning).
 *
 * @param array<string, mixed> $fields
 * @param array<string, mixed> $args
 * @return array<string, mixed>|null
 */
function mcp_write_entry_fields(array $fields, array $args, Collection $collection): ?array
{
    $data = [];
    foreach (['title' => 255, 'excerpt' => 500, 'image' => 255, 'tags' => 255] as $key => $max) {
        if (array_key_exists($key, $fields)) {
            $data[$key] = Sanitizer::string((string) $fields[$key], $max);
        }
    }
    if (array_key_exists('date', $fields)) {
        $date = trim((string) $fields['date']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            mcp_audit_set_result('invalid_arguments');
            jsonApiError('Invalid date format.', 400, ['date' => 'Date must be in YYYY-MM-DD format.']);
        }
        $data['date'] = $date;
    }
    if (array_key_exists('slug', $fields)) {
        return null; // the rename refusal — named by the caller
    }
    $body = $args['body'] ?? null;
    if ($body !== null) {
        $data['content'] = substr((string) $body, 0, 1048576);
    }

    $blueprintFields = $collection->blueprint()->fields();
    foreach ($fields as $key => $value) {
        $key = (string) $key;
        if (in_array($key, MCP_WRITE_KNOWN_FIELDS, true) || str_starts_with($key, '_')) {
            continue;
        }
        if (mcp_write_is_sensitive($key)) {
            continue;
        }
        if (!empty($blueprintFields) && !in_array($key, array_keys($blueprintFields), true)) {
            continue;
        }
        $sanitised = mcp_write_field_value($key, $value, $blueprintFields);
        if ($sanitised !== null) {
            $data[$key] = $sanitised;
        }
    }

    return $data;
}

/**
 * create_entry_draft — creating is always born draft (catalog §6). The
 * panel's create path, seam for seam: the base-field Validator, the
 * blueprint whitelist, the sensitive-field rejection, the type-driven
 * markdown policy, the blueprint validation with the panel's 422 shape.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_create_entry_draft(array $args): array
{
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('collection', $name);
    }
    $fields = $args['fields'] ?? [];
    if (!is_array($fields)) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('fields must be an object.', 400, ['fields' => 'A fields object is required.']);
    }
    $locale = mcp_write_locale_arg($args);

    $validator = new Validator([
        'title'   => (string) ($fields['title'] ?? ''),
        'date'    => (string) ($fields['date'] ?? date('Y-m-d')),
        'slug'    => (string) ($fields['slug'] ?? ''),
        'excerpt' => (string) ($fields['excerpt'] ?? ''),
        'image'   => (string) ($fields['image'] ?? ''),
        'tags'    => (string) ($fields['tags'] ?? ''),
    ], [
        'title'   => ['required', 'minLength:1', 'maxLength:255'],
        'date'    => ['required', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
        'slug'    => ['maxLength:255'],
        'excerpt' => ['maxLength:500'],
        'image'   => ['url', 'maxLength:500'],
        'tags'    => ['maxLength:255'],
    ]);
    if ($validator->fails()) {
        mcp_audit_set_result('validation');
        jsonApiError('Validation failed.', 422, $validator->errors());
    }

    $title = Sanitizer::string((string) ($fields['title'] ?? ''), 255);
    $slug = Sanitizer::slug((string) ($fields['slug'] ?? ''));
    if ($title === '' && $slug !== '') {
        $title = ucfirst($slug);
    }
    if ($slug === '' && $title !== '') {
        $slug = Sanitizer::slug($title);
    }
    if ($title === '') {
        $title = 'Untitled';
        $slug = 'untitled';
    }

    $data = [
        'title'   => $title,
        'date'    => (string) ($fields['date'] ?? date('Y-m-d')),
        'slug'    => $slug ?: $title,
        'excerpt' => Sanitizer::string((string) ($fields['excerpt'] ?? ''), 500),
        // The body argument is the content channel (Decision 0035: stored as
        // typed — the renderer escapes).
        'content' => (string) ($args['body'] ?? ''),
        'image'   => Sanitizer::string((string) ($fields['image'] ?? ''), 255),
        'tags'    => Sanitizer::string((string) ($fields['tags'] ?? ''), 255),
        // Born draft — the invariant (catalog §6): a status field in the
        // arguments is stripped, never honoured.
        'status'  => 'draft',
    ];
    if ($locale !== null) {
        $data['locale'] = $locale;
    }

    $blueprint = $collection->blueprint();
    $blueprintFields = $blueprint->fields();
    foreach ($fields as $key => $value) {
        $key = (string) $key;
        if (in_array($key, MCP_WRITE_KNOWN_FIELDS, true) || str_starts_with($key, '_')) {
            continue;
        }
        if (mcp_write_is_sensitive($key)) {
            continue;
        }
        if (!empty($blueprintFields) && !in_array($key, array_keys($blueprintFields), true)) {
            continue;
        }
        $sanitised = mcp_write_field_value($key, $value, $blueprintFields);
        if ($sanitised !== null) {
            $data[$key] = $sanitised;
        }
    }

    $validationResult = $blueprint->validate($data);
    if (!array_key_exists('valid', $validationResult)) {
        jsonApiResponse(['success' => false, 'message' => 'Blueprint validation returned an unexpected format.'], 500);
    }
    if (!$validationResult['valid']) {
        mcp_audit_set_result('validation');
        jsonApiError(
            'Validation failed.',
            422,
            $validationResult['errors'] ?? ['general' => 'Validation failed.'],
            normalizeFieldErrors($validationResult['fieldErrors'] ?? [])
        );
    }

    try {
        $entry = $collection->create($data);
    } catch (\Throwable $e) {
        mcp_audit_set_result('save_failed');
        jsonApiResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_CREATED, $entry);
    mcp_audit_set_result('ok');

    return ['entry' => mcp_entry_projection($entry)];
}

/**
 * update_entry_draft — a draft stays draft; a published target refuses by
 * name and stays byte-identical (the test proves the bytes, not the claim).
 * The panel's update path, seam for seam: partial fields (absent keeps the
 * stored value), the merged blueprint validation, save() with the blueprint
 * already validated, the revision the write created reported.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_update_entry_draft(array $args): array
{
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('collection', $name);
    }
    $slug = Sanitizer::slug((string) ($args['slug'] ?? ''));
    if ($slug === '') {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Entry ID is required.', 400, ['slug' => 'An entry slug is required.']);
    }
    $fields = $args['fields'] ?? [];
    if (!is_array($fields)) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('fields must be an object.', 400, ['fields' => 'A fields object is required.']);
    }
    $locale = mcp_write_locale_arg($args);

    $entry = $collection->entries()->findById($slug) ?: $collection->find($slug);
    if ($entry === null) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('entry', $slug);
    }

    // A locale target names the variant — loaded directly, never through the
    // listing (which answers the base: a variant target would overwrite it).
    $defaultLocale = (string) config('locale.default_locale', 'en');
    if ($locale !== null && $locale !== $defaultLocale) {
        $variant = mcp_variant_entry($collection, $entry, $locale);
        if ($variant === null) {
            mcp_audit_set_result('not_found');

            return mcp_not_found('entry translation', $slug . '.' . $locale);
        }
        $entry = $variant;
    }

    // The published-target rule (catalog §6/§7): only a draft is writable.
    // Entry::status() defaults to 'published' — an entry without an explicit
    // draft status is a published target, refused like any other.
    $status = $entry->status();
    if ($status !== 'draft') {
        mcp_audit_set_result($status === 'published' ? 'published_target' : 'not_draft');

        return [
            'isError' => true,
            'message' => $status === 'published'
                ? 'Entry "' . $slug . '" is published — MCP writes never change published '
                    . 'content in place; publish in the panel.'
                : 'Entry "' . $slug . '" has status "' . $status . '" — only drafts are '
                    . 'writable through MCP; change the status in the panel.',
        ];
    }

    $data = mcp_write_entry_fields($fields, $args, $collection);
    if ($data === null) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Renaming is a panel act.', 400, [
            'slug' => 'An entry slug cannot change through MCP — rename in the panel.',
        ]);
    }

    $blueprint = $collection->blueprint();
    if (!empty($data)) {
        // Merged with the stored fields: a required field the update does
        // not touch must not fail the validation (the panel's move).
        $existingFields = $entry->toArray()['fields'] ?? [];
        $validationResult = $blueprint->validate(array_merge($existingFields, $data));
        if (!$validationResult['valid']) {
            mcp_audit_set_result('validation');
            jsonApiError(
                'Validation failed.',
                400,
                $validationResult['errors'],
                normalizeFieldErrors($validationResult['fieldErrors'] ?? [])
            );
        }
    }

    $result = $entry->save($data, true); // the blueprint validated above
    if (is_array($result)) {
        mcp_audit_set_result('validation');
        jsonApiError('Validation failed.', 422, $result['errors'] ?? [], normalizeFieldErrors($result['errors'] ?? []));
    }
    if (!$result) {
        mcp_audit_set_result('save_failed');
        jsonApiError('Failed to save entry to disk. Check file permissions.', 500);
    }
    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_UPDATED, $entry);
    mcp_audit_set_result('ok');

    return [
        'entry' => mcp_entry_projection($entry),
        'revision' => mcp_revision_head($collection, $entry->slug()),
    ];
}

/**
 * set_translation_draft — a locale variant as draft (catalog §6). A NEW
 * variant is born draft through the module's clone seam (the base — however
 * published — is never touched: the byte-identical proof rides the test);
 * an EXISTING draft variant is revised in place; an existing PUBLISHED
 * variant is a published target and refuses by name.
 *
 * The clone seam writes the variant before the forced-draft save lands —
 * the transient is the module's own (the panel's translate flow has the
 * same window, and keeps the source status permanently; MCP narrows it to
 * the request). The default locale carries the base entry: a translation
 * targets another locale (400 by name).
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_set_translation_draft(array $args): array
{
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('collection', $name);
    }
    $slug = Sanitizer::slug((string) ($args['slug'] ?? ''));
    if ($slug === '') {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Entry ID is required.', 400, ['slug' => 'An entry slug is required.']);
    }
    $locale = (string) ($args['locale'] ?? '');
    if ($locale === '') {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Target locale is required.', 400, ['locale' => 'A target locale is required.']);
    }
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }
    $defaultLocale = (string) config('locale.default_locale', 'en');
    if ($locale === $defaultLocale) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Invalid locale.', 400, [
            'locale' => 'The default locale carries the base entry — a translation targets another locale.',
        ]);
    }

    $entry = $collection->entries()->findById($slug) ?: $collection->find($slug);
    if ($entry === null) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('entry', $slug);
    }

    $fields = $args['fields'] ?? [];
    if (!is_array($fields)) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('fields must be an object.', 400, ['fields' => 'A fields object is required.']);
    }
    // The clone excludes date and slug by design — the variant's identity
    // rides the base; a status is never the variant's to set.
    foreach (['date', 'slug', 'status'] as $excluded) {
        unset($fields[$excluded]);
    }
    $data = mcp_write_entry_fields($fields, $args, $collection) ?? [];

    if ($entry->hasTranslation($locale)) {
        return mcp_translation_update($collection, $entry, $slug, $locale, $data);
    }

    // The new variant: validate BEFORE the clone seam writes (the clone
    // saves immediately — a refusal after it would leave a stray file).
    $blueprint = $collection->blueprint();
    $cloneSource = $entry->toArray()['fields'] ?? [];
    $validationResult = $blueprint->validate(array_merge($cloneSource, $data, ['status' => 'draft']));
    if (!array_key_exists('valid', $validationResult)) {
        jsonApiResponse(['success' => false, 'message' => 'Blueprint validation returned an unexpected format.'], 500);
    }
    if (!$validationResult['valid']) {
        mcp_audit_set_result('validation');
        jsonApiError(
            'Validation failed.',
            422,
            $validationResult['errors'] ?? ['general' => 'Validation failed.'],
            normalizeFieldErrors($validationResult['fieldErrors'] ?? [])
        );
    }

    $translation = $entry->cloneToLocale($locale);
    $result = $translation->save(array_merge($data, ['status' => 'draft']), true);
    if (is_array($result)) {
        mcp_audit_set_result('validation');
        jsonApiError('Validation failed.', 422, $result['errors'] ?? [], normalizeFieldErrors($result['errors'] ?? []));
    }
    if (!$result) {
        mcp_audit_set_result('save_failed');
        jsonApiError('Failed to save translation to disk.', 500);
    }
    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_TRANSLATED, [$entry, $translation, $locale]);
    mcp_audit_set_result('ok');

    return ['entry' => mcp_entry_projection($translation)];
}

/**
 * The existing-variant path of set_translation_draft: a draft variant is
 * revised in place (the update flow), a published one refuses by name —
 * the published-target rule holds for variants too (its bytes stay).
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function mcp_translation_update(Collection $collection, Entry $entry, string $slug, string $locale, array $data): array
{
    $variant = mcp_variant_entry($collection, $entry, $locale);
    if ($variant === null) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('entry translation', $slug . '.' . $locale);
    }
    $status = $variant->status();
    if ($status !== 'draft') {
        mcp_audit_set_result($status === 'published' ? 'published_target' : 'not_draft');

        return [
            'isError' => true,
            'message' => 'The ' . $locale . ' variant of "' . $slug . '" is ' . $status
                . ' — MCP writes never change published content in place; publish in the panel.',
        ];
    }

    $blueprint = $collection->blueprint();
    if (!empty($data)) {
        $validationResult = $blueprint->validate(array_merge($variant->toArray()['fields'] ?? [], $data));
        if (!$validationResult['valid']) {
            mcp_audit_set_result('validation');
            jsonApiError(
                'Validation failed.',
                400,
                $validationResult['errors'],
                normalizeFieldErrors($validationResult['fieldErrors'] ?? [])
            );
        }
    }
    $result = $variant->save($data, true);
    if (is_array($result)) {
        mcp_audit_set_result('validation');
        jsonApiError('Validation failed.', 422, $result['errors'] ?? [], normalizeFieldErrors($result['errors'] ?? []));
    }
    if (!$result) {
        mcp_audit_set_result('save_failed');
        jsonApiError('Failed to save translation to disk.', 500);
    }
    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_UPDATED, $variant);
    mcp_audit_set_result('ok');

    return ['entry' => mcp_entry_projection($variant)];
}