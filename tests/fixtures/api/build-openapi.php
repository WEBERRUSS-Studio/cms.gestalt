<?php

declare(strict_types=1);

/**
 * build-openapi.php — the generator of `docs/api/openapi.json` (API-02).
 *
 * The house generated-docs pattern (ExitSpecificationDocsTest's builder):
 * the artifact is generated, never hand-written, and
 * `tests/core/ApiOpenApiDocsTest` regenerates and byte-compares — so an
 * endpoint added or changed without regeneration reddens CI.
 *
 * Generated FROM THE TREE: the surface is the Decision 0073 allow-list,
 * every parameter is extracted from what the endpoint file actually reads
 * (`$request->get('…')`/`$request->query('…')`/`$_GET['…']`), the summary
 * is the endpoint's own docblock sentence, and the documented error codes
 * are the codes the file contains. Nothing is invented — a spec that
 * contradicts the code is the failure mode F24 names.
 *
 * Reads no live install config (the QUALITY-60 posture); deterministic —
 * no timestamps, sorted parameter lists (the no-date-stamp decision of
 * BlueprintDocs: a timestamped header makes every regeneration a diff).
 */

if (!defined('API_SPEC_ROOT')) {
    define('API_SPEC_ROOT', dirname(__DIR__, 3));
}

/**
 * The public surface — exactly Decision 0073's 18 named read endpoints.
 * Growing this list is a decision act, not a documentation habit; the test
 * pins it against both the decision's enumeration and the tracked tree.
 *
 * @return array<string, array{id: string, tag: string}>
 */
function apiSpecSurface(): array
{
    return [
        'api/collections/index.php' => ['id' => 'collectionsIndex', 'tag' => 'collections'],
        'api/collections/show.php' => ['id' => 'collectionsShow', 'tag' => 'collections'],
        'api/entries/index.php' => ['id' => 'entriesIndex', 'tag' => 'entries'],
        'api/entries/show.php' => ['id' => 'entriesShow', 'tag' => 'entries'],
        'api/pages/index.php' => ['id' => 'pagesIndex', 'tag' => 'pages'],
        'api/pages/show.php' => ['id' => 'pagesShow', 'tag' => 'pages'],
        'api/search.php' => ['id' => 'search', 'tag' => 'search'],
        'api/blueprints/index.php' => ['id' => 'blueprintsIndex', 'tag' => 'blueprints'],
        'api/blueprints/show.php' => ['id' => 'blueprintsShow', 'tag' => 'blueprints'],
        'api/blueprints/docs.php' => ['id' => 'blueprintsDocs', 'tag' => 'blueprints'],
        'api/files/index.php' => ['id' => 'filesIndex', 'tag' => 'files'],
        'api/files/folders.php' => ['id' => 'filesFolders', 'tag' => 'files'],
        'api/files/usage.php' => ['id' => 'filesUsage', 'tag' => 'files'],
        'api/files/thumbnail.php' => ['id' => 'filesThumbnail', 'tag' => 'files'],
        'api/revisions/index.php' => ['id' => 'revisionsIndex', 'tag' => 'revisions'],
        'api/revisions/show.php' => ['id' => 'revisionsShow', 'tag' => 'revisions'],
        'api/locales/index.php' => ['id' => 'localesIndex', 'tag' => 'locales'],
        'api/locales/translations.php' => ['id' => 'localesTranslations', 'tag' => 'locales'],
    ];
}

/** @return list<string> every query parameter the endpoint file reads by name */
function apiSpecParams(string $body): array
{
    $names = [];
    if (preg_match_all("/request->(?:get|query)\(\s*'([a-zA-Z_][a-zA-Z0-9_]*)'/", $body, $m)) {
        $names = array_merge($names, $m[1]);
    }
    if (preg_match_all("/\\\$_GET\[\s*'([a-zA-Z_][a-zA-Z0-9_]*)'/", $body, $m)) {
        $names = array_merge($names, $m[1]);
    }
    $names = array_values(array_unique(array_diff($names, ['_csrf_token'])));
    sort($names);

    return $names;
}

/** @return list<string> the documented HTTP error codes, as found in the file */
function apiSpecErrorCodes(string $body): array
{
    $codes = [];
    if (preg_match_all('/\b(400|401|403|404|405|409|422|429)\b/', $body, $m)) {
        $codes = $m[1];
    }
    $codes = array_values(array_unique($codes));
    sort($codes);

    return $codes;
}

/** The endpoint's own docblock sentence — the title line's first prose line. */
function apiSpecSummary(string $body): string
{
    if (preg_match('/\*\s*gestalt - API [^\n]*\n(?:\s*\*\s*\n)?\s*\*\s+([^\n@]+)/', $body, $m)) {
        return trim($m[1]);
    }

    return '';
}

/** @return array<string,mixed> the whole OpenAPI document */
function apiSpecBuild(): array
{
    $version = '0.0.0';
    if (preg_match("/define\('GESTALT_VERSION',\s*'([^']+)'\)/", (string) file_get_contents(API_SPEC_ROOT . '/core/version.php'), $m)) {
        $version = $m[1];
    }

    $errorDescriptions = [
        '400' => 'The request is malformed (a named required value is missing).',
        '401' => 'Not authenticated — a session or an API token is required.',
        '403' => 'Authenticated, but the permission or resource scope refuses.',
        '404' => 'The named resource does not exist (or is not visible).',
        '405' => 'Method not allowed.',
        '409' => 'Save conflict (Decision 0063 shape) — this read surface should not produce it; it is documented only where the file carries the code.',
        '422' => 'Validation failed — errors answer keyed by field.',
        '429' => 'Rate limited.',
    ];

    $paths = [];
    foreach (apiSpecSurface() as $file => $meta) {
        $body = (string) file_get_contents(API_SPEC_ROOT . '/' . $file);
        $path = '/' . $file;

        $responses = [];
        if ($meta['id'] === 'filesThumbnail') {
            // The one non-JSON 200 on the surface: the file's own headers
            // answer image types.
            $responses['200'] = ['description' => 'The thumbnail bytes, typed by the endpoint\'s own Content-Type header.', 'content' => ['image/png' => new stdClass(), 'image/jpeg' => new stdClass(), 'image/svg+xml' => new stdClass()]];
        } else {
            $responses['200'] = ['description' => 'The success envelope.', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/SuccessEnvelope']]]];
        }
        foreach (apiSpecErrorCodes($body) as $code) {
            $responses[$code] = [
                'description' => $errorDescriptions[$code],
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorEnvelope']]],
            ];
        }

        $operation = [
            'operationId' => $meta['id'],
            'summary' => apiSpecSummary($body),
            'description' => "Generated from {$file}: every parameter below is a name the file reads, every error code below is a code the file contains.",
            'parameters' => array_map(static fn (string $name): array => [
                'name' => $name,
                'in' => 'query',
                'required' => false,
                'description' => 'A query parameter the endpoint reads by this name; a missing or invalid value is answered by the documented error codes.',
                'schema' => ['type' => 'string'],
            ], apiSpecParams($body)),
            'responses' => $responses,
        ];

        $paths[$path] = ['get' => $operation];
    }

    return [
        'openapi' => '3.1.0',
        'info' => [
            'title' => 'cms.gestalt — the public API surface',
            'version' => $version,
            'description' => "The named public surface of Decision 0073: exactly these read endpoints are "
                . "what an integration builds on; the JSON wire of each is stable within a major release "
                . "line, and growing the surface is a decision act, not a documentation habit. "
                . "GENERATED by `php tests/fixtures/api/build-openapi.php` — never hand-written; "
                . "`tests/core/ApiOpenApiDocsTest` reddens on drift.",
        ],
        'servers' => [['url' => '/', 'description' => 'The installation itself — real wire paths under /api/, no version prefix (Decision 0073).']],
        'security' => [['apiTokenHeader' => []], ['bearerToken' => []], ['sessionCookie' => []]],
        'components' => [
            'securitySchemes' => [
                'apiTokenHeader' => [
                    'type' => 'apiKey',
                    'in' => 'header',
                    'name' => 'X-API-Token',
                    'description' => 'A user-bound, permission-scoped, expiring, revocable API token (preferred).',
                ],
                'bearerToken' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'description' => 'The same token on Authorization: Bearer.',
                ],
                'sessionCookie' => [
                    'type' => 'apiKey',
                    'in' => 'cookie',
                    'name' => 'PHPSESSID',
                    'description' => "The panel's session cookie (the installation's session_name(); PHPSESSID unless configured).",
                ],
            ],
            'schemas' => [
                'SuccessEnvelope' => [
                    'type' => 'object',
                    'description' => 'The API answer convention: success plus the payload; list endpoints carry pagination beside it.',
                    'properties' => [
                        'success' => ['type' => 'boolean'],
                        'data' => ['type' => ['object', 'array'], 'description' => 'The endpoint payload.'],
                        'message' => ['type' => 'string'],
                    ],
                    'additionalProperties' => true,
                ],
                'ErrorEnvelope' => [
                    'type' => 'object',
                    'description' => 'The API answer convention for refusals: errors answer as a flat list of human sentences, fieldErrors keyed by field.',
                    'properties' => [
                        'success' => ['type' => 'boolean'],
                        'message' => ['type' => 'string'],
                        'errors' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'fieldErrors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                    ],
                    'additionalProperties' => true,
                ],
            ],
        ],
        'paths' => $paths,
    ];
}

// Run only when executed directly — the drift test requires this file for the
// surface list without printing.
if (PHP_SAPI === 'cli' && isset($_SERVER['argv'][0]) && realpath($_SERVER['argv'][0]) === realpath(__FILE__)) {
    echo json_encode(apiSpecBuild(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
}
