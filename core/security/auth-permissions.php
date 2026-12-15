<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - authentication, the permissions/checks gates
 *
 * GODFILE-12 split: the role gates (require/requireAdmin/role/
 * normalizeRole/availableRoles/hasRole/hasAnyRole/getPermissions/
 * hasPermission/requireRole/requirePermission) and the resource-permission
 * layer over them (resourceConfig/roleOfUser/effectiveResourceBlock/
 * getResourcePermissions/hasResourcePermission/requireResourcePermission/
 * filterAccessibleResources — audit finding 5's two halves). Reason: these
 * change when a permission rule changes; the session lifecycle, the
 * credentials cost and the password lifecycle do not.
 *
 * The trait is the seam that moves code with zero substitution: self::
 * calls (check(), configFile(), role()) resolve against the composing Auth,
 * and the public surface never moves. Bodies verbatim.
 */
trait AuthPermissions
{
    /**
     * Require authentication, redirect to login if not authenticated
     */
    public static function require(): void
    {
        if (!self::check()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            
            // The one error envelope (API-04, Decision 0092): the endpoint
            // shape {success, message, errors, fieldErrors?}. The auth gate's
            // redirect is a NAMED OPTIONAL member — present on this 401 only,
            // the door an integrator's server-to-server consumer reads to find
            // where the human authenticates.
            echo json_encode([
                'success' => false,
                'message' => 'Authentication required.',
                'errors' => [],
                'redirect' => (defined('BASE_URL') ? BASE_URL : '') . '/panel/'
            ]);
            
            exit;
        }
    }

    /**
     * Require admin role
     */
    public static function requireAdmin(): void
    {
        self::requirePermission('admin');
    }

    /**
     * Get the current user's role.
     *
     * @return string The role name, or 'none' if no user is authenticated.
     */
    public static function role(): string
    {
        $user = self::user();
        return self::normalizeRole($user['role'] ?? 'none');
    }

    /**
     * Canonical roles: admin, redakteur, autor, mitarbeiter.
     *
     * Maps legacy role names from older site/config.php files to their
     * closest current equivalent so existing installs keep working.
     */
    public static function normalizeRole(string $role): string
    {
        return match ($role) {
            'editor' => 'autor',
            'user' => 'mitarbeiter',
            default => $role,
        };
    }

    /**
     * All roles a user may be assigned to (canonical names only).
     */
    public static function availableRoles(): array
    {
        return ['admin', 'redakteur', 'autor', 'mitarbeiter'];
    }

    /**
     * Check if current user has a specific role
     */
    public static function hasRole(string $role): bool
    {
        return self::role() === $role;
    }

    /**
     * Check if current user has any of the given roles
     */
    public static function hasAnyRole(array $roles): bool
    {
        return in_array(self::role(), $roles, true);
    }

    /**
     * Get permission definitions for all roles
     *
     * The MCP names (Decision 0056, MCP-03) gate the MCP endpoint SURFACE
     * only — the tools' domain checks (entry.view &c.) decide content access
     * through this same intersection, so granting a role an MCP name lets its
     * tokens reach the surface and no further. The audience is the editorial
     * rungs (the board: "for editors, token per user"; MCP-07's redactor
     * dogfood): every content-read role gets mcp.read, the create/edit rungs
     * also get mcp.draft.write. The read-only rung gets no draft-write name —
     * least privilege: a name it could never exercise. admin short-circuits
     * hasPermission and needs no entry.
     */
    public static function getPermissions(string $role): array
    {
        // Role ladder (canonical roles, see normalizeRole()):
        //   admin       — everything incl. structure (blueprints/collections),
        //                 settings, users
        //   redakteur   — full content control (pages, entries, files, trash),
        //                 but NO structure changes
        //   autor       — creates and edits content, cannot delete anything
        //   mitarbeiter — read-only access to the panel
        $permissions = [
            'admin' => [
                'page.view', 'page.edit', 'page.create', 'page.delete', 'page.blueprint',
                'collection.view', 'collection.edit', 'collection.create', 'collection.delete',
                'entry.view', 'entry.edit', 'entry.create', 'entry.delete',
                'file.view', 'file.edit', 'file.create', 'file.delete',
                'site.settings', 'user.manage', 'cache.clear', 'admin'
            ],
            'redakteur' => [
                'page.view', 'page.edit', 'page.create', 'page.delete',
                'collection.view',
                'entry.view', 'entry.edit', 'entry.create', 'entry.delete',
                'file.view', 'file.edit', 'file.create', 'file.delete',
                'mcp.read', 'mcp.draft.write'
            ],
            'autor' => [
                'page.view', 'page.edit',
                'collection.view',
                'entry.view', 'entry.edit', 'entry.create',
                'file.view', 'file.create',
                'mcp.read', 'mcp.draft.write'
            ],
            'mitarbeiter' => [
                'page.view',
                'collection.view',
                'entry.view',
                'file.view',
                'mcp.read'
            ]
        ];

        return $permissions[self::normalizeRole($role)] ?? [];
    }

    /**
     * Check if current user has a specific permission
     */
    public static function hasPermission(string $permission): bool
    {
        $role = self::role();

        // API tokens only exercise the permissions they were issued with —
        // even for admin-role users (least privilege). A '*' token keeps
        // the full role permission set.
        $token = self::apiToken();
        if ($token !== null && !$token->hasPermission($permission)) {
            return false;
        }

        $permissions = self::getPermissions($role);
        return in_array($permission, $permissions, true) || $role === 'admin';
    }

    /**
     * Require a specific role, exit with 403 if not met
     */
    public static function requireRole(string $role): void
    {
        self::require();
        if (self::role() !== $role) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            // The one error envelope (API-04, Decision 0092) — empty errors.
            echo json_encode([
                'success' => false,
                'message' => 'Insufficient privileges.',
                'errors' => [],
            ]);
            exit;
        }
    }

    /**
     * Require a specific permission, exit with 403 if not met
     */
    public static function requirePermission(string $permission): void
    {
        self::require();
        if (!self::hasPermission($permission)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            // The one error envelope (API-04, Decision 0092) — empty errors.
            echo json_encode([
                'success' => false,
                'message' => 'Insufficient privileges.',
                'errors' => [],
            ]);
            exit;
        }
    }

    /**
     * The site configuration, read from disk (this layer answers permission
     * questions outside the booted application, so it does not use config()).
     *
     * @return array<string,mixed>
     */
    private static function resourceConfig(): array
    {
        $configFile = self::configFile();
        if (!file_exists($configFile)) {
            return [];
        }

        $config = include $configFile;

        return is_array($config) ? $config : [];
    }

    /**
     * Role of a user as configured — not as the session remembers it.
     */
    private static function roleOfUser(?string $username): ?string
    {
        if ($username === null || $username === '') {
            return null;
        }

        foreach ((self::resourceConfig()['users'] ?? []) as $storedUser) {
            if (is_array($storedUser) && ($storedUser['username'] ?? '') === $username) {
                return (string) ($storedUser['role'] ?? 'user');
            }
        }

        return null;
    }

    /**
     * The resource block in force for a user.
     *
     * Three states, and the difference between the last two is the whole point:
     *  - `['*' => ['*']]`  admin: never restricted by resource.
     *  - an array          the operator restricted this user; only what is
     *                      listed is allowed (an empty array restricts to none).
     *  - null              no block configured for this user — the role
     *                      permission decided the action and there is nothing
     *                      further to check.
     *
     * @return array<string,array<string>>|null
     */
    private static function effectiveResourceBlock(?string $username = null): ?array
    {
        if ($username === null) {
            $user = self::user();
            $username = $user['username'] ?? null;
        }

        if ($username === null) {
            return null;
        }

        if (self::roleOfUser($username) === 'admin') {
            return ['*' => ['*']];
        }

        $block = self::resourceConfig()['resource_permissions']['users'][$username] ?? null;

        if (!is_array($block)) {
            return null;
        }

        // The declared shape promises an array per resource type; storage can
        // disagree (hand-edited config). Records that do not are dropped here
        // so callers can trust it — a dropped type reads as "not configured",
        // which is exactly what the callers' is_array guards used to decide
        // at their own sites (ARCH-13 batch 3).
        return array_filter($block, 'is_array');
    }

    /**
     * Get resource permissions for a user.
     *
     * Allowed resources per type (e.g. collection, page). Admin users get '*' for
     * every resource. A user with no configured block gets [] — that does not
     * mean "denied", it means "not restricted by resource"; see
     * hasResourcePermission().
     *
     * @param string|null $username Username to get permissions for (defaults to current user).
     * @return array<string, array<string>> Resource permissions keyed by resource type.
     */
    public static function getResourcePermissions(?string $username = null): array
    {
        return self::effectiveResourceBlock($username) ?? [];
    }

    /**
     * Check if current user has permission to access a specific resource.
     *
     * @param string $resourceType Resource type (e.g., 'collection', 'page').
     * @param string $resourceName Resource name (e.g., 'news', 'home').
     * @return bool True if user has access.
     */
    public static function hasResourcePermission(string $resourceType, string $resourceName): bool
    {
        $block = self::effectiveResourceBlock();

        // No block for this user: the role permission (requirePermission) already
        // decided this action. Treating "not configured" as "denied" made every
        // non-admin fail every named-resource call — redakteur and autor could not
        // write a single entry although `entry.edit` is theirs and the panel shows
        // them the buttons (audit 2026-11-28, finding 5; measured: the live
        // site/config.php has no resource_permissions block at all).
        if ($block === null) {
            return true;
        }

        // Admin check: wildcard access to all resources.
        if (isset($block['*']) && in_array('*', (array) $block['*'], true)) {
            return true;
        }

        // A configured block restricts: a type it does not name stays closed.
        // (The per-type values are arrays by the shape effectiveResourceBlock
        // enforces — the is_array check this used to carry was dead.)
        if (!isset($block[$resourceType])) {
            return false;
        }

        $allowedResources = $block[$resourceType];

        // Wildcard means all resources of this type.
        return in_array('*', $allowedResources, true)
            || in_array($resourceName, $allowedResources, true);
    }

    /**
     * Require resource permission, exit with 403 if not met.
     *
     * @param string $resourceType Resource type (e.g., 'collection', 'page').
     * @param string $resourceName Resource name (e.g., 'news', 'home').
     */
    public static function requireResourcePermission(string $resourceType, string $resourceName): void
    {
        self::require();
        if (!self::hasResourcePermission($resourceType, $resourceName)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            // The one error envelope (API-04, Decision 0092) — empty errors.
            echo json_encode([
                'success' => false,
                'message' => 'Access denied. You do not have permission to access this resource.',
                'errors' => [],
            ]);
            exit;
        }
    }

    /**
     * Get all resources of a type that the current user can access.
     *
     * @param string $resourceType Resource type (e.g., 'collection', 'page').
     * @param array<string> $allResources All available resources.
     * @return array<string> Filtered list of accessible resources.
     */
    public static function filterAccessibleResources(string $resourceType, array $allResources): array
    {
        $block = self::effectiveResourceBlock();

        // Nothing configured for this user — nothing to filter (same rule as
        // hasResourcePermission(); filtering here would hide every collection
        // from the editors the role ladder is meant to serve).
        if ($block === null) {
            return $allResources;
        }

        // Admin gets all resources.
        if (isset($block['*']) && in_array('*', (array) $block['*'], true)) {
            return $allResources;
        }

        if (isset($block[$resourceType])) {
            $allowedResources = $block[$resourceType];
            // Wildcard means all resources of this type
            if (in_array('*', $allowedResources, true)) {
                return $allResources;
            }
            // Filter to only allowed resources
            return array_values(array_intersect($allResources, $allowedResources));
        }

        // A configured block that does not name this type leaves none of it open.
        return [];
    }
}
