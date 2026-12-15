<?php

declare(strict_types=1);

/**
 * build-permissions-catalog.php — the generator of `docs/api/permissions.md`
 * (API-04).
 *
 * The house generated-docs pattern, beside build-openapi.php: the artifact is
 * generated, never hand-written, and `tests/core/ApiPermissionsCatalogTest`
 * regenerates and byte-compares — so a permission rule that changes without
 * regeneration reddens CI. The catalogue and the gate cannot drift.
 *
 * Generated FROM THE GATE'S OWN SOURCE: the role ladder and the permission
 * names are read from the auth gate itself — core/security/auth-permissions.php
 * (the trait's availableRoles()/getPermissions(), the same source the gate
 * reads); the role descriptions come from the gate's own ladder comment; the
 * "what it gates" column is measured from the tree: every
 * `Auth::requirePermission('…')` call site in api/, extensions/ and the panel
 * doors, and the MCP tools paired with their permission through the
 * registries' own handler lines. Nothing is invented.
 *
 * Reads no live install config (the QUALITY-60 posture); deterministic —
 * no timestamps, sorted lists.
 */

if (!defined('PERMISSIONS_ROOT')) {
    define('PERMISSIONS_ROOT', dirname(__DIR__, 3));
}

require_once PERMISSIONS_ROOT . '/core/security/auth-permissions.php';

/**
 * The gate's trait, composed for reading: availableRoles() and
 * getPermissions() are pure — no session, no config, no socket.
 */
final class PermissionsCatalogGate
{
    use \gestalt\AuthPermissions;
}

/**
 * The role descriptions — the gate's own ladder comment, read from its source
 * so the catalogue cannot narrate a ladder the gate no longer carries.
 *
 * @return array<string,string> role => description
 */
function permissionsCatalogLadderComments(): array
{
    $source = (string) file_get_contents(PERMISSIONS_ROOT . '/core/security/auth-permissions.php');
    $start = strpos($source, '// Role ladder (canonical roles');
    $end = $start === false ? false : strpos($source, '$permissions = [', $start);
    if ($start === false || $end === false) {
        fwrite(STDERR, "the gate's ladder comment is gone — the catalogue's source moved\n");
        exit(1);
    }
    $window = substr($source, $start, $end - $start);
    $comments = [];
    $last = null;
    // The ladder comment carries some descriptions across two lines — a line
    // without a `role —` head continues the previous description.
    foreach (preg_split('#\R#', $window) ?: [] as $line) {
        if (preg_match('#^\s*//\s+(\w+)\s+—\s+(.+)$#', $line, $m) === 1) {
            $last = $m[1];
            $comments[$last] = trim($m[2]);
            continue;
        }
        if ($last !== null && preg_match('#^\s*//\s+(.+)$#', $line, $m) === 1) {
            $comments[$last] .= ' ' . trim($m[1]);
        }
    }

    return $comments;
}

/**
 * The endpoint gate map, measured: every `Auth::requirePermission('…')` call
 * site in the API surface, the extensions and the panel doors.
 *
 * @return array<string, list<string>> permission => endpoint paths
 */
function permissionsCatalogGates(): array
{
    $gates = [];
    $record = static function (string $path, string $body) use (&$gates): void {
        if (preg_match_all("/Auth::requirePermission\('([^']+)'\)/", $body, $m) === 0) {
            return;
        }
        foreach (array_unique($m[1]) as $permission) {
            $gates[$permission][] = $path;
        }
    };

    foreach (['api', 'extensions'] as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(PERMISSIONS_ROOT . '/' . $root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $record(
                    str_replace(PERMISSIONS_ROOT . '/', '', $file->getPathname()),
                    (string) file_get_contents($file->getPathname())
                );
            }
        }
    }
    foreach (glob(PERMISSIONS_ROOT . '/panel/*.php') ?: [] as $file) {
        $record('panel/' . basename($file), (string) file_get_contents($file));
    }

    foreach ($gates as &$endpoints) {
        sort($endpoints);
    }

    return $gates;
}

/**
 * The MCP tools, paired with their permission through the registries' own
 * lines: the literal registries carry `permission`/`domain`/`handler` in one
 * entry (tools.php, analysis.php); the draft-write registry builds its
 * entries through one helper whose permission is the constant
 * mcp.draft.write (writes.php).
 *
 * @return array<string, list<string>> permission => tool names
 */
function permissionsCatalogMcpTools(): array
{
    $tools = [];
    foreach (['tools.php', 'analysis.php'] as $file) {
        $body = (string) file_get_contents(PERMISSIONS_ROOT . '/extensions/mcp/' . $file);
        if (preg_match_all(
            "/'permission' => '([^']+)',\s*'domain' => '[^']*',\s*'handler' => '([^']+)'/",
            $body,
            $m,
            PREG_SET_ORDER
        ) > 0) {
            foreach ($m as $match) {
                $tools[$match[1]][] = substr($match[2], strlen('mcp_tool_'));
            }
        }
    }
    $writes = (string) file_get_contents(PERMISSIONS_ROOT . '/extensions/mcp/writes.php');
    if (preg_match_all("/'(\w+)' => mcp_write_tool\(/", $writes, $m) > 0) {
        foreach ($m[1] as $tool) {
            $tools['mcp.draft.write'][] = $tool;
        }
    }
    foreach ($tools as &$names) {
        sort($names);
    }

    return $tools;
}

/**
 * The catalogue's current answer — markdown on STDOUT.
 */
function permissionsCatalogBuild(): string
{
    $roles = PermissionsCatalogGate::availableRoles();
    $comments = permissionsCatalogLadderComments();

    /** @var array<string, list<string>> role => permission names */
    $ladder = [];
    foreach ($roles as $role) {
        $ladder[$role] = PermissionsCatalogGate::getPermissions($role);
    }

    // The union — every name the gate holds, sorted.
    $union = [];
    foreach ($ladder as $permissions) {
        foreach ($permissions as $permission) {
            $union[$permission] = true;
        }
    }
    $names = array_keys($union);
    sort($names);

    $gates = permissionsCatalogGates();
    $mcpTools = permissionsCatalogMcpTools();

    $lines = [];
    $lines[] = '# The permission catalogue';
    $lines[] = '';
    $lines[] = 'GENERATED — never hand-written: `php tests/fixtures/api/build-permissions-catalog.php`;';
    $lines[] = '`tests/core/ApiPermissionsCatalogTest` regenerates and byte-compares, so the';
    $lines[] = 'catalogue and the gate cannot drift. The names and the ladder are read from the';
    $lines[] = 'auth gate\'s own source (`core/security/auth-permissions.php`); the "what it gates"';
    $lines[] = 'column is measured from the tree.';
    $lines[] = '';
    $lines[] = 'An API token exercises the permissions it was issued with, intersected with the';
    $lines[] = 'bound user\'s role — a token never widens its user (the least-privilege posture,';
    $lines[] = 'the project\'s own). The catalogue is the integrator\'s first read of what the API';
    $lines[] = 'can be asked to do.';
    $lines[] = '';
    $lines[] = '## The role ladder';
    $lines[] = '';
    $lines[] = '| Role | What it is | Permissions |';
    $lines[] = '| --- | --- | --- |';
    foreach ($roles as $role) {
        $description = $comments[$role] ?? '—';
        $lines[] = sprintf(
            '| `%s` | %s | %s |',
            $role,
            $description,
            implode(', ', array_map(static fn (string $p): string => '`' . $p . '`', $ladder[$role]))
        );
    }
    $lines[] = '';
    $lines[] = 'The `admin` role short-circuits the permission check — it holds every name; its';
    $lines[] = 'listed set is the gate\'s own enumeration.';
    $lines[] = '';
    $lines[] = '## The permission index';
    $lines[] = '';
    $lines[] = '| Permission | Roles holding it | What it gates |';
    $lines[] = '| --- | --- | --- |';
    foreach ($names as $permission) {
        $holders = [];
        foreach ($roles as $role) {
            if (in_array($permission, $ladder[$role], true)) {
                $holders[] = $role;
            }
        }
        $gated = [];
        foreach ($gates[$permission] ?? [] as $endpoint) {
            $gated[] = '`' . $endpoint . '`';
        }
        foreach ($mcpTools[$permission] ?? [] as $tool) {
            $gated[] = '`' . $tool . '` (MCP)';
        }
        $lines[] = sprintf(
            '| `%s` | %s | %s |',
            $permission,
            $holders === [] ? '—' : implode(', ', $holders),
            $gated === [] ? 'no gate measured — panel surface' : implode(', ', $gated)
        );
    }
    $lines[] = '';

    return implode("\n", $lines) . "\n";
}

// Run only when executed directly — the drift test requires this file for the
// builder without printing.
if (PHP_SAPI === 'cli' && isset($_SERVER['argv'][0]) && realpath($_SERVER['argv'][0]) === realpath(__FILE__)) {
    echo permissionsCatalogBuild();
}