<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Auth;
use gestalt\Sanitizer;

/**
 * create:admin — the CLI door to the panel's credential store.
 *
 * No policy is re-invented here: the strength check is
 * Auth::validatePasswordStrength, the hash is Auth::hash (argon2id), the
 * role set is Auth::availableRoles(), and the write runs under
 * withSiteConfigLock — the lock that closed the lost-account race in
 * api/users/create.php. A headless install gets one way to create the
 * first credential without a browser.
 */
class CreateAdminCommand extends Command
{
    public function getName(): string
    {
        return 'create:admin';
    }

    public function getDescription(): string
    {
        return 'Create a panel user (--user=NAME --password=PASSWORD [--role=admin] [--email=])';
    }

    public function execute(array $args, Console $console): int
    {
        $input = $this->resolveInput($args, $console);
        if ($input === null) {
            return 1;
        }
        [$username, $password, $email, $role] = $input;

        $conflict = false;
        $written = withSiteConfigLock(function (array &$config) use ($username, $password, $email, $role, &$conflict): bool {
            return $this->insertUser($config, $username, $password, $email, $role, $conflict);
        });

        if ($conflict) {
            $console->error('A user with this username already exists.');
            return 1;
        }
        if ($written === false) {
            $console->error('Failed to save the site configuration.');
            return 1;
        }

        $console->info("User '$username' created with role '$role'.");
        return 0;
    }

    /**
     * Read the flags (asking only when a human can answer) and apply every
     * credential rule the endpoint applies. Null means a message went to
     * stderr and nothing must be written.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}|null
     */
    private function resolveInput(array $args, Console $console): ?array
    {
        [$positional, $flags] = self::parse($args);

        $username = Sanitizer::string(self::flag($flags, 'user') ?: (string) ($positional[0] ?? $console->ask('Username:')), 64);
        $password = self::flag($flags, 'password') ?: (string) $console->ask('Password:');
        $email = self::flag($flags, 'email');
        $role = self::flag($flags, 'role') ?: 'admin';

        if ($username === '') {
            $console->error('Missing --user (create:admin --user=NAME --password=PASSWORD).');
            return null;
        }

        $strength = Auth::validatePasswordStrength($password);
        if (!$strength['valid']) {
            $console->error('Password does not meet requirements: ' . $strength['message']);
            return null;
        }

        if (!in_array($role, Auth::availableRoles(), true)) {
            $console->error('Unknown role ' . $role . '. Available: ' . implode(', ', Auth::availableRoles()) . '.');
            return null;
        }

        return [$username, $password, $email, $role];
    }

    /**
     * @param array<string,mixed> $config
     */
    private function insertUser(array &$config, string $username, string $password, string $email, string $role, bool &$conflict): bool
    {
        $users = $config['users'] ?? [];
        foreach ($users as $existing) {
            if (($existing['username'] ?? '') === $username) {
                $conflict = true;
                return false;
            }
        }
        $users[] = [
            'username' => $username,
            'password' => Auth::hash($password),
            'email'    => $email,
            'role'     => $role,
            'enabled'  => true,
        ];
        $config['users'] = $users;
        return true;
    }
}
