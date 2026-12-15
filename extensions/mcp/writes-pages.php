<?php

declare(strict_types=1);

/**
 * mcp — the page draft-write handlers (MCP-05, catalog §6).
 *
 * Pages declare no publish state (measured: no status in the model, the
 * panel or the frontend) — so the page tools report `status: null` rather
 * than a fiction, and a page has no published target to refuse: the
 * published-target rule binds what carries a publish state (the entries),
 * named in the PR as the one catalog line the measurement bent.
 *
 * The handlers mirror the panel's page paths seam for seam (Validator on
 * create, blueprint validation on update, the resource gate, the locale
 * reload); the shared policy lives in writes.php, the registry rides there.
 */

use gestalt\Auth;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Page;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * The page projection every page result carries. `status` is null on
 * purpose: pages declare no publish state (measured), and a fiction would
 * be worse than the null. Named in the PR.
 *
 * @return array<string, mixed>
 */
function mcp_page_projection(Page $page): array
{
    $data = $page->toArray();
    $fields = $data['content'] ?? [];

    return [
        'slug'   => $data['slug'],
        'status' => null,
        'title'  => (string) ($fields['title'] ?? ''),
        'locale' => $data['locale'] ?? null,
    ];
}

/**
 * create_page_draft — the panel's create path, seam for seam: the Validator
 * checks, the slug rules, the duplicate refusal, the sort-prefix computation,
 * Site::newPage + Page::save, the PAGE_CREATED event.
 *
 * A new page has no blueprint yet: the fields ride the generic save seam
 * unvalidated, exactly as the panel's create path validates nothing against
 * a blueprint that does not exist. A locale other than the default refuses
 * by name — the create seam has no locale variant (the panel's page
 * translations are a panel act).
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_create_page_draft(array $args): array
{
    $title = Sanitizer::string((string) ($args['title'] ?? ''), 255);
    $slug = Sanitizer::slug((string) ($args['slug'] ?? ''));
    if ($slug === '' && $title !== '') {
        $slug = Sanitizer::slug($title);
    }
    $slug = trim((string) preg_replace('/[^a-z0-9_-]/', '-', strtolower($slug)), '-');
    if ($slug === '') {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Invalid slug.', 400, ['slug' => 'A unique slug is required.']);
    }
    $locale = mcp_write_locale_arg($args);
    if ($locale !== null && $locale !== config('locale.default_locale', 'en')) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Invalid locale.', 400, [
            'locale' => 'Page translations are created in the panel — a new page is created in the default locale.',
        ]);
    }

    $site = new Site();
    $maxNum = 0;
    foreach ($site->children() as $existing) {
        if (preg_match('/^(\d+)\./', basename($existing->directory()), $match)) {
            $maxNum = max($maxNum, (int) $match[1]);
        }
    }
    $dirName = str_pad((string) ($maxNum + 1), 2, '0', STR_PAD_LEFT) . '.' . $slug;
    $contentDir = CONTENT_DIR . '/' . $dirName;
    if (is_dir($contentDir)) {
        mcp_audit_set_result('exists');
        jsonApiResponse(['success' => false, 'message' => 'A page with this slug already exists.'], 409);
    }
    if (!mkdir($contentDir, 0755, true)) {
        mcp_audit_set_result('save_failed');
        jsonApiResponse(['success' => false, 'message' => 'Failed to create page directory. Check file permissions.'], 500);
    }

    $fields = $args['fields'] ?? [];
    $data = [
        'title'    => $title ?: $slug,
        'template' => is_scalar($fields['template'] ?? null)
            ? Sanitizer::string((string) $fields['template'], 50)
            : 'default',
        'content'  => (string) ($args['body'] ?? ''),
    ];
    if (is_array($fields)) {
        foreach ($fields as $key => $value) {
            $key = (string) $key;
            if (in_array($key, ['title', 'template', 'content'], true) || str_starts_with($key, '_')) {
                continue;
            }
            if (is_array($value)) {
                if (count($value) <= 1000) {
                    $data[$key] = $value;
                }
                continue;
            }
            $data[$key] = trim((string) $value);
        }
    }

    $newPage = $site->newPage($contentDir, $slug);
    if (!$newPage->save($data)) {
        mcp_audit_set_result('save_failed');
        jsonApiResponse(['success' => false, 'message' => 'Failed to save page to disk. Check file permissions.'], 500);
    }
    ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_CREATED, $newPage);
    mcp_audit_set_result('ok');

    return ['page' => mcp_page_projection($newPage)];
}

/**
 * update_page_draft — the panel's update path, seam for seam: the resource
 * gate, the locale reload (a missing translation refuses by name — narrower
 * than the panel's loose reload, named in the PR), the blueprint-driven
 * field merge (absent keeps the stored value — PANELUI-08's principle), the
 * blueprint validation with the panel's 400 shape, Page::save, the
 * PAGE_UPDATED event.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_update_page_draft(array $args): array
{
    $slug = Sanitizer::slug((string) ($args['slug'] ?? ''));
    if ($slug === '') {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Slug is required.', 400, ['slug' => 'A page slug is required.']);
    }
    if (!Auth::hasResourcePermission('page', $slug)) {
        mcp_refuse('You do not have permission to access the page "' . $slug . '".');
    }
    $page = (new Site())->find($slug);
    if ($page === null) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('page', $slug);
    }

    $locale = mcp_write_locale_arg($args);
    $defaultLocale = (string) config('locale.default_locale', 'en');
    if ($locale !== null && $locale !== $defaultLocale) {
        if (!$page->hasTranslation($locale)) {
            mcp_audit_set_result('invalid_arguments');
            jsonApiError('Invalid locale.', 400, [
                'locale' => 'The page has no translation in this locale — create it in the panel.',
            ]);
        }
        $page = $page->withLocale($locale);
    }

    $title = isset($args['title']) ? Sanitizer::string((string) $args['title'], 255) : null;
    $body = $args['body'] ?? null;
    $fields = $args['fields'] ?? [];
    if (!is_array($fields)) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('fields must be an object.', 400, ['fields' => 'A fields object is required.']);
    }

    $blueprint = $page->blueprint();
    $stored = $page->content() ? $page->content()->toArray() : [];
    if ($blueprint->count() > 0) {
        // Absent is not empty: the stored value is the base, the submission
        // the overlay. The template is not an MCP argument — it stays stored.
        $rawData = $stored;
        if ($title !== null) {
            $rawData['title'] = $title;
        }
        if ($body !== null) {
            $rawData['content'] = (string) $body;
        }
        foreach ($blueprint->fieldNames() as $fieldName) {
            if (in_array($fieldName, ['title', 'template', 'content'], true)) {
                continue;
            }
            if (array_key_exists($fieldName, $fields)) {
                $rawData[$fieldName] = $fields[$fieldName];
            }
        }
        $validation = $blueprint->validate($rawData);
        if (!$validation['valid']) {
            mcp_audit_set_result('validation');
            jsonApiError('Validation failed.', 400, $validation['errors']);
        }
        $data = $blueprint->sanitizeEntryData($rawData);
    } else {
        // No blueprint: the panel's fallback path reads its fixed fields —
        // the MCP slice of it is title and body.
        $data = [];
        if ($title !== null) {
            $data['title'] = $title;
        }
        if ($body !== null) {
            $data['content'] = (string) $body;
        }
    }

    if (!$page->save($data)) {
        mcp_audit_set_result('save_failed');
        jsonApiResponse(['success' => false, 'message' => 'Failed to save page to disk. Check file permissions.'], 500);
    }
    ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_UPDATED, $page);
    mcp_audit_set_result('ok');

    return ['page' => mcp_page_projection($page)];
}