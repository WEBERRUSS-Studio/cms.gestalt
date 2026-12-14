<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - authentication, the password lifecycle
 *
 * GODFILE-12 split: the hashing half (hash/hashOptions/needsRehash/
 * migratePasswordToArgon2id) and the change flow (blocksRequestForPending
 * PasswordChange/needsPasswordChange/forcePasswordChange/changePassword/
 * validatePasswordStrength). Reason: these change when a password policy
 * changes (the Argon2id migration, the forced-change flow); the session
 * lifecycle, the credentials cost and the gates do not.
 *
 * The trait is the seam that moves code with zero substitution: self::
 * calls (configFile(), role(), hash()) resolve against the composing Auth,
 * and the public surface never moves. Bodies verbatim — the config writes go
 * through withSiteConfigLock, the one lock of the config document.
 */
trait AuthPasswords
{
    /**
     * Hash a password using ARGON2ID (PHP 7.3+).
     *
     * ARGON2ID is memory-hard and resistant to GPU/ASIC attacks.
     * Existing BCRYPT passwords are migrated transparently on login.
     */
    public static function hash(string $password, array $options = []): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, array_merge(self::hashOptions(), $options));
    }

    /**
     * This installation's Argon2id parameters — one source, because the cost of a
     * verification is a security property here (the login-miss pad has to match
     * what a real verify costs, and needsRehash() has to compare against the same
     * numbers hash() wrote).
     */
    public static function hashOptions(): array
    {
        return [
            'memory_cost' => defined('PASSWORD_ARGON2ID_MEMORY_COST') ? constant('PASSWORD_ARGON2ID_MEMORY_COST') : 65536,
            'time_cost' => defined('PASSWORD_ARGON2ID_TIME_COST') ? constant('PASSWORD_ARGON2ID_TIME_COST') : 4,
            'threads' => defined('PASSWORD_ARGON2ID_THREADS') ? constant('PASSWORD_ARGON2ID_THREADS') : 1,
        ];
    }

    /**
     * Check if a password hash needs rehashing to ARGON2ID.
     *
     * Returns true for:
     * - BCRYPT hashes with cost < 12
     * - Any hash that is not ARGON2ID
     */
    public static function needsRehash(string $hash): bool
    {
        // Check if it's a BCRYPT hash with insufficient cost
        $info = password_get_info($hash);
        if ($info['algo'] === PASSWORD_BCRYPT) {
            // BCRYPT cost is in the format: $2y$10$...
            if (preg_match('/\$2y\$(\d+)\$/', $hash, $matches)) {
                return (int)$matches[1] < 12;
            }
            return true; // Can't parse cost — rehash to be safe
        }

        // For ARGON2ID or other algorithms, check if rehash is needed
        $options = self::hashOptions();

        // password_needs_rehash() reports true whenever ANY parameter differs,
        // even when the stored hash is stronger than the configured one. A
        // login migration must never downgrade parameters (it would rehash on
        // every login whenever the configured values are weaker), so a hash
        // whose parameters meet or exceed the configured ones is already fine.
        if (preg_match('/^\$argon2id\$v=\d+\$m=(\d+),t=(\d+),p=(\d+)\$/', $hash, $matches) === 1) {
            if ((int)$matches[1] >= $options['memory_cost']
                && (int)$matches[2] >= $options['time_cost']
                && (int)$matches[3] >= $options['threads']
            ) {
                return false;
            }
        }

        return password_needs_rehash($hash, PASSWORD_ARGON2ID, $options);
    }

    /**
     * Migrate a BCRYPT password hash to ARGON2ID.
     *
     * Used during login to transparently upgrade existing passwords.
     *
     * @param string $username The username whose password to migrate.
     * @param string $password The plain-text password (already verified).
     * @return bool True if migration was performed.
     */
    public static function migratePasswordToArgon2id(string $username, string $password): bool
    {
        $configFile = self::configFile();
        if (!file_exists($configFile)) {
            return false;
        }

        // Read-modify-write under a lock — see withSiteConfigLock(). Without it
        // a concurrent user create/update started from the same config and the
        // later rename silently discarded the other change.
        try {
            $written = withSiteConfigLock(function (array &$config) use ($username, $password) {
                $users = $config['users'] ?? [];
                foreach ($users as $index => $u) {
                    if (($u['username'] ?? '') !== $username) {
                        continue;
                    }

                    // Re-check under the lock: the hash may have been migrated
                    // or replaced by a concurrent request while we waited.
                    if (!self::needsRehash($u['password']) || !password_verify($password, $u['password'])) {
                        return false;
                    }

                    $users[$index]['password'] = self::hash($password);

                    // Preserve password_changed_at if it exists
                    if (isset($users[$index]['password_changed_at'])) {
                        $users[$index]['password_changed_at'] = time();
                    }

                    $config['users'] = $users;

                    return true;
                }

                return false;
            }, $configFile);
        } catch (\Throwable $e) {
            Log::error('Password migration failed', ['username' => $username, 'error' => $e->getMessage()]);
            return false;
        }

        return $written !== false;
    }

    /**
     * Request gate while a forced password change is pending (server-side).
     *
     * Pure classifier — it only judges the given request facts; the API
     * bootstrap enforces it with 403. State-changing verbs are blocked until
     * the password has actually been changed; the panel must keep rendering
     * (GET) and the escape routes of the flow (change password, logout, CSRF
     * token refresh) must stay reachable. Matching is on the script's
     * basename, so a path like /api/pages/change-password-evil.php cannot
     * slip through the allowlist.
     *
     * @param string $method HTTP request method.
     * @param string $scriptName Request SCRIPT_NAME, e.g. /api/pages/update.php.
     */
    public static function blocksRequestForPendingPasswordChange(string $method, string $scriptName): bool
    {
        if (!in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }
        $allowlist = ['change-password.php', 'logout.php', 'csrf-token.php'];
        return !in_array(basename($scriptName), $allowlist, true);
    }

    /**
     * Check if the current user needs to change their password.
     *
     * Returns true if:
     * - The user has never changed their password after initial login
     * - The user was flagged via forcePasswordChange()
     * - The password was set more than PASSWORD_MAX_AGE days ago
     *
     * @return bool True if password change is required.
     */
    public static function needsPasswordChange(): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }

        // Check if password change is forced via session flag
        if (isset($_SESSION['force_password_change']) && $_SESSION['force_password_change'] === true) {
            return true;
        }

        // Check if password was changed recently
        $passwordChangedAt = $user['password_changed_at'] ?? null;
        if ($passwordChangedAt === null) {
            // User has never explicitly changed their password — check if they're using a default
            $configFile = self::configFile();
            if (file_exists($configFile)) {
                $config = include $configFile;
                $users = $config['users'] ?? [];
                foreach ($users as $storedUser) {
                    if ($storedUser['username'] === $user['username']) {
                        // If password_changed_at is not set in config, treat as default password
                        if (!isset($storedUser['password_changed_at'])) {
                            return true;
                        }
                        $passwordChangedAt = $storedUser['password_changed_at'];
                        break;
                    }
                }
            }
        }

        if ($passwordChangedAt !== null) {
            // PASSWORD_MAX_AGE is defined — and configured — in DAYS, while the
            // age of a password hash is measured in SECONDS. Comparing the two
            // directly expired every password 90 seconds after it was changed
            // and forced a password change forever.
            $maxAgeDays = (int) (defined('PASSWORD_MAX_AGE') ? PASSWORD_MAX_AGE : 90);
            if ((time() - (int) $passwordChangedAt) > $maxAgeDays * 86400) {
                return true;
            }
        }

        return false;
    }

    /**
     * Force the current user to change their password on next request.
     */
    public static function forcePasswordChange(): void
    {
        self::startSession();
        $_SESSION['force_password_change'] = true;
    }

    /**
     * Change the current user's password.
     *
     * Validates:
     * - Current password is correct
     * - New password meets strength requirements
     * - New password is different from current password
     *
     * @param string $currentPassword The current password.
     * @param string $newPassword The new password.
     * @return array{success: bool, message?: string, errors?: array, tokens_revoked?: list<string>}
     */
    public static function changePassword(string $currentPassword, string $newPassword): array
    {
        $user = self::user();
        if ($user === null) {
            return ['success' => false, 'message' => 'Not authenticated.'];
        }

        // Validate current password
        $configFile = self::configFile();
        if (!file_exists($configFile)) {
            return ['success' => false, 'message' => 'Configuration error.'];
        }

        $config = include $configFile;
        $users = $config['users'] ?? [];
        $storedUser = null;
        foreach ($users as $u) {
            if ($u['username'] === $user['username']) {
                $storedUser = $u;
                break;
            }
        }

        if ($storedUser === null || !password_verify($currentPassword, $storedUser['password'])) {
            return ['success' => false, 'message' => 'Current password is incorrect.', 'errors' => ['currentPassword' => 'Current password is incorrect.']];
        }

        // Validate new password strength
        $validation = self::validatePasswordStrength($newPassword);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => 'Password does not meet requirements.', 'errors' => ['newPassword' => $validation['message']]];
        }

        // Check if new password is different from current
        if (password_verify($newPassword, $storedUser['password'])) {
            return ['success' => false, 'message' => 'New password must be different from current password.', 'errors' => ['newPassword' => 'New password must be different from current password.']];
        }

        // Hash and save new password with ARGON2ID
        $newHash = self::hash($newPassword);
        $newPasswordChangedAt = time();
        $targetUsername = $storedUser['username'];

        // Read-modify-write under a lock — see withSiteConfigLock(). Without it
        // a concurrent user create/update started from the same config and the
        // later rename silently discarded the other change.
        $stale = false;
        $written = withSiteConfigLock(function (array &$config) use ($targetUsername, $newHash, $newPasswordChangedAt, $currentPassword, &$stale) {
            $users = $config['users'] ?? [];
            foreach ($users as $index => $u) {
                if (($u['username'] ?? '') !== $targetUsername) {
                    continue;
                }

                // Re-verify under the lock: if a concurrent request changed the
                // password while we validated, writing would roll it back.
                if (!password_verify($currentPassword, $u['password'])) {
                    $stale = true;

                    return false;
                }

                $users[$index]['password'] = $newHash;
                $users[$index]['password_changed_at'] = $newPasswordChangedAt;
                $config['users'] = $users;

                return true;
            }

            return false;
        }, $configFile);

        if ($stale) {
            return ['success' => false, 'message' => 'Current password is incorrect.', 'errors' => ['currentPassword' => 'Current password is incorrect.']];
        }

        if ($written === false) {
            return ['success' => false, 'message' => 'Failed to save password.'];
        }

        // Regenerate session ID to prevent session fixation after password change
        session_regenerate_id(true);

        // Update session
        $_SESSION['auth_user']['password_changed_at'] = $newPasswordChangedAt;
        unset($_SESSION['force_password_change']);

        // Decision 0069 D3: the user's API tokens die with the password —
        // rotation is incident response, and the answer names what it killed
        // (the other sessions die at the auth door, D1).
        $droppedTokens = ApiTokenManager::dropForUser($targetUsername);

        Log::info('Password changed for user: ' . $user['username']);

        return [
            'success' => true,
            'message' => 'Password changed successfully.',
            'tokens_revoked' => $droppedTokens,
        ];
    }

    /**
     * Validate password strength.
     *
     * Requirements (configurable):
     * - Minimum 8 characters
     * - At least one uppercase letter
     * - At least one lowercase letter
     * - At least one digit
     *
     * @param string $password The password to validate.
     * @return array{valid: bool, message?: string}
     */
    public static function validatePasswordStrength(string $password): array
    {
        $minLength = defined('PASSWORD_MIN_LENGTH') ? PASSWORD_MIN_LENGTH : 8;

        if (strlen($password) < $minLength) {
            return ['valid' => false, 'message' => "Password must be at least {$minLength} characters long."];
        }

        if (!preg_match('/[A-Z]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one uppercase letter.'];
        }

        if (!preg_match('/[a-z]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one lowercase letter.'];
        }

        if (!preg_match('/[0-9]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one digit.'];
        }

        return ['valid' => true];
    }
}
