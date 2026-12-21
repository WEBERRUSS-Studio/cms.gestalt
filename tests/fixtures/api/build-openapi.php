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
        'api/collections/show.php' => ['id' => 'collectionsShow', 'tag' => 'collections', 'pagination' => true],
        'api/entries/index.php' => ['id' => 'entriesIndex', 'tag' => 'entries', 'pagination' => true],
        'api/entries/show.php' => ['id' => 'entriesShow', 'tag' => 'entries'],
        'api/pages/index.php' => ['id' => 'pagesIndex', 'tag' => 'pages', 'pagination' => true],
        'api/pages/show.php' => ['id' => 'pagesShow', 'tag' => 'pages'],
        'api/search.php' => ['id' => 'search', 'tag' => 'search', 'pagination' => true],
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

/** @return list<string> the permission names gated by the endpoint */
function apiSpecPermissions(string $body): array
{
    preg_match_all("/Auth::requirePermission\\('([^']+)'\\)/", $body, $matches);

    return array_values(array_unique($matches[1]));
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

/**
 * The cross-cutting middleware facts (API-03), read from the gates' OWN
 * source: the contract injects what the gates answer — it does not repeat
 * hand-written prose per path. A gate that rewords, adds or removes a
 * refusal moves the contract with it (the drift test pins the pairing).
 *
 *   - the auth gates (core/security/auth-permissions.php) answer 401
 *     (require) and 403 (requirePermission);
 *   - the limiter (core/security/ratelimiter.php) answers 429, and
 *     api/bootstrap.php wires it over every API path except its skip list
 *     (login/logout — neither is on the surface).
 *
 * @return array<string,mixed>
 */
function apiSpecMiddlewareFacts(): array
{
    $root = API_SPEC_ROOT;
    $auth = (string) file_get_contents($root . '/core/security/auth-permissions.php');
    $limiter = (string) file_get_contents($root . '/core/security/ratelimiter.php');
    $bootstrap = (string) file_get_contents($root . '/api/bootstrap.php');

    $skips = [];
    if (preg_match('/\$skipEndpoints\s*=\s*\[(.*?)\];/s', $bootstrap, $m) === 1) {
        preg_match_all("#'([^']+)'#", $m[1], $sm);
        $skips = $sm[1];
    }

    return [
        'auth401' => str_contains($auth, 'http_response_code(401)'),
        'auth403' => str_contains($auth, 'http_response_code(403)'),
        'limiter429' => str_contains($limiter, 'http_response_code(429)')
            && str_contains($bootstrap, 'RateLimiter::check($path, $isWrite)')
            && str_contains($bootstrap, 'RateLimiter::applyHeaders($rateInfo)')
            && str_contains($bootstrap, 'RateLimiter::handleExceeded($path, $isWrite)'),
        'limiterSkips' => $skips,
        'authSource' => $auth,
        'limiterSource' => $limiter,
    ];
}

/** The gate's own refusal window: anchored to its function, from its response code to the exit. */
function apiSpecGateWindow(string $source, int $code, string $anchorFunction = ''): string
{
    $from = 0;
    if ($anchorFunction !== '') {
        // The anchor is the attribution the contract makes: 403 rides three
        // gates (requireRole, requirePermission, requireResourcePermission),
        // and the surface's 403s are the PERMISSION gate's. A first-
        // occurrence search would attribute requireRole's window — and drift
        // the moment the two are reworded apart. An anchor that cannot be
        // found answers '' — the contract must not guess.
        $anchor = strpos($source, 'function ' . $anchorFunction . '(');
        if ($anchor === false) {
            return '';
        }
        $from = $anchor;
    }
    $pos = strpos($source, 'http_response_code(' . $code . ')', $from);
    if ($pos === false) {
        return '';
    }
    $window = substr($source, $pos, 900);
    $end = strpos($window, 'exit;');

    return $end === false ? $window : substr($window, 0, $end + 5);
}

/**
 * The real envelope example for a refusal: the gate's own message and its
 * envelope keys, read from the gate's source. Non-scalar values ride shape
 * placeholders — the keys and the sentence are the gate's facts.
 *
 * @return array<string,mixed>
 */
function apiSpecRefusalExample(string $window): array
{
    $example = [];
    if (preg_match("/'success'\s*=>\s*false/", $window) === 1) {
        $example['success'] = false;
    }
    if (preg_match("/'message'\s*=>\s*'([^']+)'/", $window, $m) === 1) {
        $example['message'] = $m[1];
    }
    if (preg_match_all("/^[ \t]*'(\w+)'\s*=>/m", $window, $km) > 0) {
        foreach ($km[1] as $key) {
            if ($key === 'success' || $key === 'message') {
                continue;
            }
            // Nested inside rate_limit — consumed with it, not on top.
            if ($key === 'endpoint' || $key === 'retry_after') {
                continue;
            }
            $example[$key] = match ($key) {
                'redirect' => '<the installation base URL>/panel/',
                'errors' => [],
                'rate_limit' => [
                    'endpoint' => '<the rate-limited path>',
                    'retry_after' => '<seconds remaining>',
                ],
                default => '<value>',
            };
        }
    }

    return $example;
}

/**
 * The limiter's own header names (applyHeaders), in source order. The
 * refusal leg carries Retry-After — applyHeaders sets it only when the
 * bucket is empty; the success leg carries the three counting headers.
 *
 * @return string[]
 */
function apiSpecRateLimitHeaders(string $limiterSource, bool $refusal): array
{
    preg_match_all("/header\('(X-RateLimit-\w+|Retry-After)/", $limiterSource, $m);
    $names = array_values(array_unique($m[1]));
    if (!$refusal) {
        $names = array_values(array_filter($names, static fn (string $n): bool => $n !== 'Retry-After'));
    }

    return $names;
}

/** @param string[] $names */
function apiSpecHeaderMap(array $names): array
{
    $map = [];
    foreach ($names as $name) {
        $map[$name] = [
            'schema' => ['type' => 'integer'],
            'description' => match ($name) {
                'X-RateLimit-Limit' => 'The bucket\'s request limit for this path class.',
                'X-RateLimit-Remaining' => 'Requests left in the bucket.',
                'X-RateLimit-Reset' => 'Unix timestamp when the bucket resets.',
                'Retry-After' => 'Seconds until the bucket resets (refusals only).',
                default => 'The limiter\'s header.',
            },
        ];
    }

    return $map;
}

/** @return array<string,mixed> the whole OpenAPI document */
function apiSpecBuild(): array
{
    $version = '0.0.0';
    if (preg_match("/define\('GESTALT_VERSION',\s*'([^']+)'\)/", (string) file_get_contents(API_SPEC_ROOT . '/core/version.php'), $m)) {
        $version = $m[1];
    }

    $securityAlternatives = [
        ['apiTokenHeader' => []],
        ['bearerToken' => []],
        ['sessionCookie' => []],
    ];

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

    $facts = apiSpecMiddlewareFacts();
    $example401 = apiSpecRefusalExample(apiSpecGateWindow($facts['authSource'], 401, 'require'));
    $example403 = apiSpecRefusalExample(apiSpecGateWindow($facts['authSource'], 403, 'requirePermission'));
    $example429 = apiSpecRefusalExample(apiSpecGateWindow($facts['limiterSource'], 429));
    $headersEvery = apiSpecHeaderMap(apiSpecRateLimitHeaders($facts['limiterSource'], false));
    $headersRefusal = apiSpecHeaderMap(apiSpecRateLimitHeaders($facts['limiterSource'], true));

    $paths = [];
    foreach (apiSpecSurface() as $file => $meta) {
        $body = (string) file_get_contents(API_SPEC_ROOT . '/' . $file);
        $path = '/' . $file;

        $responses = [];
        if ($meta['id'] === 'filesThumbnail') {
            // The one non-JSON 200 on the surface: the file's own headers
            // answer image types.
            $responses['200'] = ['description' => 'The thumbnail bytes, typed by the endpoint\'s own Content-Type header.', 'content' => ['image/png' => new stdClass(), 'image/jpeg' => new stdClass(), 'image/svg+xml' => new stdClass()]];
        } elseif (($meta['pagination'] ?? false) === true) {
            // A paginated list endpoint: the 200 binds the REST list meta
           // (API-04) — the meta is a field schema, not
            // prose, and the drift test holds it against the wire.
            $responses['200'] = [
                'description' => 'The success envelope; data.pagination carries the REST list meta.',
                'content' => ['application/json' => ['schema' => [
                    'allOf' => [
                        ['$ref' => '#/components/schemas/SuccessEnvelope'],
                        [
                            'type' => 'object',
                            'properties' => [
                                'data' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'pagination' => ['$ref' => '#/components/schemas/RestPaginationMeta'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]],
            ]];
        } else {
            $responses['200'] = ['description' => 'The success envelope.', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/SuccessEnvelope']]]];
        }
        // The limiter's counting headers ride EVERY response (applyHeaders
        // runs before the endpoint answers) — including the 200.
        if ($facts['limiter429'] && !in_array($path, $facts['limiterSkips'], true)) {
            $responses['200']['headers'] = $headersEvery;
        }
        foreach (apiSpecErrorCodes($body) as $code) {
            $responses[$code] = [
                'description' => $errorDescriptions[$code],
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorEnvelope']]],
            ];
        }

        // API-03 — the cross-cutting refusals, injected from the middleware
        // facts: the file's call to the gate is the per-endpoint fact, the
        // gate's own source answers the shape. A new endpoint inherits all
        // of it without a word of per-path prose (the drift test plants one).
        $authCalled = preg_match('/Auth::(?:require|requirePermission)\(/', $body) === 1;
        if ($authCalled && $facts['auth401']) {
            $responses['401'] = [
                'description' => 'Not authenticated — a session or an API token is required (the auth gate: core/security/auth-permissions.php, before the endpoint\'s own code runs).',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorEnvelope'], 'example' => $example401]],
            ];
        }
        $permissions = apiSpecPermissions($body);
        if ($permissions !== [] && $facts['auth403']) {
            $permissionList = implode(' or ', array_map(
                static fn (string $permission): string => '"' . $permission . '"',
                $permissions
            ));
            $responses['403'] = [
                'description' => 'Authenticated, but the permission ' . $permissionList . ' refuses (the permission gate: core/security/auth-permissions.php).',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorEnvelope'], 'example' => $example403]],
            ];
        }
        if ($facts['limiter429'] && !in_array($path, $facts['limiterSkips'], true)) {
            $responses['429'] = [
                'description' => 'Rate limited (the global limiter: core/security/ratelimiter.php, wired over every path by api/bootstrap.php).',
                'headers' => $headersRefusal,
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorEnvelope'], 'example' => $example429]],
            ];
        }

        $operation = [
            'operationId' => $meta['id'],
            'summary' => apiSpecSummary($body),
            'description' => "Generated from {$file}: every parameter below is a name the file reads, every error code below is a code the file contains or a cross-cutting refusal the middleware facts inject (401 auth, 403 permission, 429 rate limit — API-03).",
            'parameters' => array_map(static fn (string $name): array => [
                'name' => $name,
                'in' => 'query',
                'required' => false,
                'description' => 'A query parameter the endpoint reads by this name; a missing or invalid value is answered by the documented error codes.',
                'schema' => ['type' => 'string'],
            ], apiSpecParams($body)),
            // The endpoints answer BOTH auth doors (session or token) —
            // every operation declares the alternatives itself, so one
            // operation reads the whole auth story.
            'security' => $securityAlternatives,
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
                . "The permission names an endpoint gate are catalogued in docs/api/permissions.md "
                . "(generated, drift-pinned). "
                . "GENERATED by `php tests/fixtures/api/build-openapi.php` — never hand-written; "
                . "`tests/core/ApiOpenApiDocsTest` reddens on drift.",
        ],
        'servers' => [['url' => '/', 'description' => 'The installation itself — real wire paths under /api/, no version prefix (Decision 0073).']],
        'security' => $securityAlternatives,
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
                   'description' => 'The ONE answer convention for refusals (API-04): every gate — endpoint, auth, permission, role, resource — answers this shape. errors: a flat list of human sentences; fieldErrors: keyed by field; redirect: a NAMED OPTIONAL member, present on the auth gate\'s 401 only — the installation\'s panel root, where the human authenticates.',
                    'properties' => [
                        'success' => ['type' => 'boolean'],
                        'message' => ['type' => 'string'],
                        'errors' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'fieldErrors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                        'redirect' => ['type' => 'string', 'description' => 'The auth gate\'s 401 only: the installation base URL plus /panel/ — where the human authenticates. The panel\'s own 401 navigation carries a richer return URL; the member is the integrator\'s door.'],
                        'rate_limit' => ['type' => 'object', 'description' => 'The global limiter\'s 429 only (core/security/ratelimiter.php): the limited path and the seconds remaining until its bucket resets. It rides BESIDE errors, never instead of it (PRD-06, issue #578).', 'properties' => ['endpoint' => ['type' => 'string'], 'retry_after' => ['type' => 'integer']]],
                        'retryAfter' => ['type' => 'integer', 'description' => 'The login gate\'s 429 only: the seconds remaining until its per-address bucket resets — the named door for a client to schedule the retry.'],
                    ],
                    'additionalProperties' => true,
                ],
                'RestPaginationMeta' => [
                    'type' => 'object',
                   'description' => 'The REST list meta — ONE shape on the REST wire (API-04): current_page/has_prev and their companions. The MCP surface keeps its own shape (page/has_more — the catalog norms it); the two are named side by side in the developer guide.',
                    'properties' => [
                        'current_page' => ['type' => 'integer'],
                        'per_page' => ['type' => 'integer'],
                        'total' => ['type' => 'integer'],
                        'total_pages' => ['type' => 'integer'],
                        'has_more' => ['type' => 'boolean'],
                        'has_prev' => ['type' => 'boolean'],
                    ],
                    'additionalProperties' => false,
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
