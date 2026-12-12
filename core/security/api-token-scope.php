<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - API Token Scope Rules
 *
 * What scope a token may hold: the name pattern every permission must
 * match, the normalization (lowercase, dedupe, drop invalid), and the
 * namespace's own finite-expiry rule (MCP-02, Decision 0056). Split out of
 * ApiTokenManager when MCP-06's panel surface pushed the file past the
 * 600-line ceiling — the rules are one cohesive unit and the manager keeps
 * the lifecycle (create/rotate/revoke/validate/lists).
 */
final class ApiTokenScope
{
    /** Pattern for allowed permission names */
    private const PERMISSION_PATTERN = '/^[a-z0-9._*]+$/';

    /**
     * Permission-name prefixes whose tokens must carry a finite expiry.
     *
     * MCP-02 (Decision 0056): an MCP token is a machine-held credential —
     * none lives forever. Enforced where the credential is born (the
     * manager's create()) and renewed (rotate()); the MCP endpoint re-checks
     * at request time for tokens the store already holds. A namespace joins
     * this list through a decision that norms it — the MCP names: Decision
     * 0056 + docs/mcp-tool-catalog.md — never by drift.
     */
    private const EXPIRY_REQUIRED_PREFIXES = ['mcp.'];

    /**
     * Sanitize the permission list: lowercase, dedupe, drop invalid.
     * Empty result is rejected — a token must grant at least something
     * explicit (or '*').
     *
     * @return string[]
     */
    public static function normalize(array $permissions): array
    {
        $clean = [];
        foreach ($permissions as $permission) {
            if (!is_string($permission)) {
                continue;
            }
            $permission = strtolower(trim($permission));
            if ($permission === '') {
                continue;
            }
            if (!preg_match(self::PERMISSION_PATTERN, $permission)) {
                throw new \InvalidArgumentException(
                    'Invalid permission name: ' . $permission
                );
            }
            $clean[$permission] = true;
        }

        $clean = array_keys($clean);
        if ($clean === []) {
            throw new \InvalidArgumentException('At least one permission is required.');
        }

        return $clean;
    }

    /**
     * Refuse a credential this policy cannot allow: a token carrying a
     * permission from an expiry-required namespace must have a finite expiry
     * (EXPIRY_REQUIRED_PREFIXES). The refusal names the offending permission
     * and the rule — the endpoints answer it with 400 and this message.
     *
     * @param mixed $permissions any shape the store may hold (a hand-edit
     *                           is not refused here — QUALITY-35's stance)
     * @param int   $expiresAt   the resulting expiry timestamp (0 = never)
     */
    public static function assertExpiryForRequiredNamespace(mixed $permissions, int $expiresAt): void
    {
        $offender = self::firstRequiredPermission($permissions);
        if ($offender !== null && $expiresAt <= 0) {
            throw new \InvalidArgumentException(
                'Token permission "' . $offender . '" belongs to a namespace that '
                . 'requires a finite expiry — set an expiry of at least one day.'
            );
        }
    }

    /**
     * The first permission that belongs to an expiry-required namespace.
     *
     * @param mixed $permissions any shape the store may hold
     */
    private static function firstRequiredPermission(mixed $permissions): ?string
    {
        foreach ((array) $permissions as $permission) {
            if (!is_string($permission)) {
                continue;
            }
            foreach (self::EXPIRY_REQUIRED_PREFIXES as $prefix) {
                if (str_starts_with($permission, $prefix)) {
                    return $permission;
                }
            }
        }

        return null;
    }
}
