<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;
use gestalt\Validator;

/**
 * gestalt - API Pages Create
 *
 * Creates a new page with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('page.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

// Validate input using unified validator pattern
$validator = new Validator([
    'slug'     => $request->post('slug', ''),
    'title'    => $request->post('title', ''),
    'content'  => $request->post('content', ''),
    'template' => $request->post('template', 'default'),
], [
    'slug'     => ['required', 'maxLength:255'],
    'title'    => ['maxLength:255'],
    'content'  => [],
    'template' => ['maxLength:50'],
]);
$validator->validateOrExit(400);

// Sanitize inputs
$slug     = Sanitizer::slug($request->post('slug', ''));
$title    = Sanitizer::string($request->post('title', ''), 255);
// Decision 0035: content is Markdown, stored as typed — the renderer escapes.
$content  = (string) $request->post('content', '');
$template = Sanitizer::string($request->post('template', 'default'), 50);

// Final slug sanitization
$slug = preg_replace('/[^a-z0-9_-]/', '-', strtolower($slug));
$slug = trim($slug, '-');

if ($slug === '') {
    jsonApiError('Invalid slug.', 400, ['slug' => 'A unique slug is required.']);
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('page-create', 30, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

$site          = new Site();
$existingPages = $site->children();

// Determine next sort prefix
$maxNum = 0;
foreach ($existingPages as $existing) {
    $dirname = basename($existing->directory());
    if (preg_match('/^(\d+)\./', $dirname, $match)) {
        $maxNum = max($maxNum, (int)$match[1]);
    }
}

$prefix  = str_pad((string)($maxNum + 1), 2, '0', STR_PAD_LEFT);
$dirName = $prefix . '.' . $slug;

$contentDir = CONTENT_DIR . '/' . $dirName;

if (is_dir($contentDir)) {
    jsonApiResponse(['success' => false, 'message' => 'A page with this slug already exists.'], 409);
}

if (!mkdir($contentDir, 0755, true)) {
    jsonApiResponse(['success' => false, 'message' => 'Failed to create page directory. Check file permissions.'], 500);
}

// Use the model's save() to write the correct frontmatter format
$newPage = $site->newPage($contentDir, $slug);
$success = $newPage->save([
    'title'    => $title ?: $slug,
    'template' => $template,
    'content'  => $content,
]);
if (!$success) {
    jsonApiResponse(['success' => false, 'message' => 'Failed to save page to disk. Check file permissions.'], 500);
}

// Create default _fields.yml blueprint
// Use YAML quoting to prevent injection via template name containing special chars
$quotedTemplate = str_replace("'", "''", $template);
$fieldsYaml = "fields:\n"
    . "  title:\n    type: text\n    required: true\n"
    . "  content:\n    type: textarea\n"
    . "  template:\n    type: select\n    default: '{$quotedTemplate}'\n";
atomicFilePutContents($contentDir . '/_fields.yml', $fieldsYaml);

// Dispatch event
ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_CREATED, $newPage);

jsonApiResponse([
    'success' => true,
    'message' => 'Page created successfully.',
    'data'    => $newPage->toArray(),
], 201);
