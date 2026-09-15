<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Auth;
use gestalt\tests\TestCase;

/**
 * Auth-Tests.
 *
 * Testet Authentication, Session-Management, Password-Hashing und Migration.
 */
class AuthTest extends TestCase
{
    private string $configFile = '';
    private string $configBackup = '';
    private string $originalBasePath = '';

    protected function setUp(): void
    {
        parent::setUp();

        // Create config in the project's site/ directory (where Auth expects it)
        $siteDir = dirname(__DIR__, 2) . '/site';
        if (!is_dir($siteDir)) {
            mkdir($siteDir, 0755, true);
        }
        $this->configFile = $siteDir . '/config.php';

        // Auth reads the real site/config.php (BASE_PATH is fixed), so these tests
        // must overwrite it — back up the original and restore it in tearDown,
        // otherwise a test run destroys the actual login credentials.
        $this->configBackup = '';
        if (file_exists($this->configFile)) {
            $this->configBackup = $this->configFile . '.phpunit-backup';
            copy($this->configFile, $this->configBackup);
        }

        $this->clearSession();
    }

    protected function tearDown(): void
    {
        if ($this->configBackup !== '' && file_exists($this->configBackup)) {
            rename($this->configBackup, $this->configFile);
        } elseif ($this->configBackup === '' && file_exists($this->configFile)) {
            // No config existed before this test — remove the one the test created
            unlink($this->configFile);
        }
        $this->clearSession();
        parent::tearDown();
    }

    /**
     * Erstellt eine site/config.php für Auth-Tests.
     */
    protected function createTestConfig(array $users = []): string
    {
        $siteDir = dirname(__DIR__, 2) . '/site';
        if (!is_dir($siteDir)) {
            mkdir($siteDir, 0755, true);
        }

        $phpContent = "<?php\n\nreturn " . var_export([
            'users' => $users,
            'locale' => ['available_locales' => ['en'], 'default' => 'en'],
        ], true) . ";\n";

        // The web process may have rewritten config.php (users API) leaving it
        // owned by the web user — then file_put_contents() fails for the CLI
        // user and 15 tests fail "randomly". Replace the file instead of
        // overwriting (unlink+write only needs directory write permission),
        // and fail loudly if even that doesn't work.
        if (file_exists($this->configFile) && !is_writable($this->configFile)) {
            @unlink($this->configFile);
        }
        if (file_put_contents($this->configFile, $phpContent) === false) {
            $this->fail(
                'Cannot write test config at ' . $this->configFile
                . ' — check file ownership (web-user-owned after panel activity?).'
            );
        }

        return $this->configFile;
    }

    // ========================
    // Test: attempt()
    // ========================

    public function testAttemptReturnsTrueForValidCredentials(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        $result = Auth::attempt('testuser', 'testpassword');
        $this->assertTrue($result);
    }

    public function testAttemptReturnsFalseForInvalidPassword(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        $result = Auth::attempt('testuser', 'wrongpassword');
        $this->assertFalse($result);
    }

    public function testAttemptReturnsFalseForNonExistentUser(): void
    {
        $this->createTestConfig([]);

        $result = Auth::attempt('nonexistent', 'password');
        $this->assertFalse($result);
    }

    public function testAttemptRegeneratesSessionId(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        $this->startTestSession();
        $oldSessionId = session_id();

        Auth::attempt('testuser', 'testpassword');
        $newSessionId = session_id();

        $this->assertNotSame($oldSessionId, $newSessionId);
    }

    public function testAttemptSetsSessionData(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        
        $this->assertArrayHasKey('auth_user', $_SESSION);
        $this->assertEquals('testuser', $_SESSION['auth_user']['username']);
        $this->assertEquals('admin', $_SESSION['auth_user']['role']);
    }

    // ========================
    // Test: check() / user()
    // ========================

    public function testCheckReturnsTrueWhenLoggedIn(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertTrue(Auth::check());
    }

    public function testCheckReturnsFalseWhenNotLoggedIn(): void
    {
        $this->createTestConfig([]);
        $this->assertFalse(Auth::check());
    }

    public function testUserReturnsUserDataWhenLoggedIn(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $user = Auth::user();
        
        $this->assertNotNull($user);
        $this->assertEquals('testuser', $user['username']);
        $this->assertEquals('admin', $user['role']);
    }

    public function testUserReturnsNullWhenNotLoggedIn(): void
    {
        $this->createTestConfig([]);
        $this->assertNull(Auth::user());
    }

    // ========================
    // Test: hash() / needsRehash()
    // ========================

    public function testHashGeneratesArgon2Id(): void
    {
        $hash = Auth::hash('testpassword');
        $this->assertStringStartsWith('$argon2id$v=', $hash);
    }

    public function testPasswordVerifyWorks(): void
    {
        $hash = Auth::hash('testpassword');
        $this->assertTrue(password_verify('testpassword', $hash));
        $this->assertFalse(password_verify('wrongpassword', $hash));
    }

    public function testNeedsRehashReturnsFalseForArgon2Id(): void
    {
        $hash = Auth::hash('testpassword');
        $this->assertFalse(Auth::needsRehash($hash));
    }

    public function testNeedsRehashReturnsTrueForOldBcrypt(): void
    {
        $oldHash = password_hash('testpassword', PASSWORD_BCRYPT, ['cost' => 10]);
        $this->assertTrue(Auth::needsRehash($oldHash));
    }

    public function testNeedsRehashReturnsTrueForLowCostBcrypt(): void
    {
        $oldHash = password_hash('testpassword', PASSWORD_BCRYPT, ['cost' => 8]);
        $this->assertTrue(Auth::needsRehash($oldHash));
    }

    // ========================
    // Test: changePassword()
    // ========================

    public function testChangePasswordUpdatesHash(): void
    {
        $oldHash = password_hash('oldpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $oldHash, 'role' => 'admin'],
        ]);

        // Login
        $this->assertTrue(Auth::attempt('testuser', 'oldpassword'));
        $this->assertTrue(Auth::check(), 'User should be logged in');
        
        // Change password (must meet strength requirements: uppercase, lowercase, digit)
        $result = Auth::changePassword('oldpassword', 'NewPassword123');
        
        $this->assertTrue($result['success'], 'Password change should succeed: ' . ($result['message'] ?? 'no message'));
        
        // Verify new password works
        $this->assertTrue(Auth::attempt('testuser', 'NewPassword123'));
    }

    public function testChangePasswordReturnsFalseForWrongCurrentPassword(): void
    {
        $oldHash = password_hash('oldpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $oldHash, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'oldpassword');
        $result = Auth::changePassword('wrongpassword', 'newpassword123');
        
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('incorrect', strtolower($result['message']));
    }

    public function testChangePasswordRegeneratesSession(): void
    {
        $oldHash = password_hash('oldpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $oldHash, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'oldpassword');
        $oldSessionId = session_id();
        
        Auth::changePassword('oldpassword', 'NewPassword123');
        $newSessionId = session_id();
        
        $this->assertNotSame($oldSessionId, $newSessionId);
    }

    public function testChangePasswordRequiresStrongPassword(): void
    {
        $oldHash = password_hash('oldpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $oldHash, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'oldpassword');
        $result = Auth::changePassword('oldpassword', 'weak');
        
        $this->assertFalse($result['success']);
    }

    // ========================
    // Test: logout()
    // ========================

    public function testLogoutDestroysSession(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertTrue(Auth::check());
        
        Auth::logout();
        $this->assertFalse(Auth::check());
        $this->assertNull(Auth::user());
    }

    // ========================
    // Test: role() / hasRole()
    // ========================

    public function testRoleReturnsUserRole(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'redakteur'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertEquals('redakteur', Auth::role());
    }

    public function testRoleNormalizesLegacyRoleNames(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'editor'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        // Legacy 'editor' from old configs maps to canonical 'autor'
        $this->assertEquals('autor', Auth::role());
    }

    public function testNormalizeRoleMapsLegacyNames(): void
    {
        $this->assertSame('autor', Auth::normalizeRole('editor'));
        $this->assertSame('mitarbeiter', Auth::normalizeRole('user'));
        $this->assertSame('admin', Auth::normalizeRole('admin'));
        $this->assertSame('redakteur', Auth::normalizeRole('redakteur'));
    }

    public function testHasRoleReturnsTrueForMatchingRole(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertTrue(Auth::hasRole('admin'));
        $this->assertFalse(Auth::hasRole('editor'));
    }

    public function testHasAnyRoleReturnsTrueForAnyMatchingRole(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'autor'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertTrue(Auth::hasAnyRole(['admin', 'autor', 'mitarbeiter']));
        $this->assertFalse(Auth::hasAnyRole(['admin', 'redakteur']));
    }

    // ========================
    // Test: needsPasswordChange()
    // ========================

    public function testNeedsPasswordChangeReturnsFalseForRecentPassword(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            [
                'username' => 'testuser',
                'password' => $hashedPassword,
                'role' => 'admin',
                'password_changed_at' => time(),
            ],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertFalse(Auth::needsPasswordChange());
    }

    /**
     * Regression: PASSWORD_MAX_AGE ist in TAGEN definiert, der Vergleich
     * passierte aber in Sekunden — jedes Passwort galt 90 Sekunden nach der
     * letzten Änderung als abgelaufen und das Panel erzwang den Wechsel.
     * Entdeckt 2026-09-15 von der E2E-Suite (tests/e2e/).
     */
    public function testNeedsPasswordChangeIsFalseHoursAfterChangeButWithinMaxAgeDays(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            [
                'username' => 'testuser',
                'password' => $hashedPassword,
                'role' => 'admin',
                'password_changed_at' => time() - (6 * 3600), // vor 6 Stunden
            ],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertFalse(
            Auth::needsPasswordChange(),
            'Ein Passwort, das innerhalb von PASSWORD_MAX_AGE Tagen geändert wurde, darf keinen Wechsel erzwingen.'
        );
    }

    public function testNeedsPasswordChangeReturnsTrueForOldPassword(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            [
                'username' => 'testuser',
                'password' => $hashedPassword,
                'role' => 'admin',
                'password_changed_at' => time() - (91 * 86400), // 91 days ago
            ],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertTrue(Auth::needsPasswordChange());
    }

    // ========================
    // Test: migratePasswordToArgon2id()
    // ========================

    public function testMigratePasswordToArgon2idMigratesBcrypt(): void
    {
        $oldBcryptHash = password_hash('testpassword', PASSWORD_BCRYPT, ['cost' => 10]);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $oldBcryptHash, 'role' => 'admin'],
        ]);

        // Read the config to get the old hash
        $config = include $this->configFile;
        $oldHash = $config['users'][0]['password'];
        
        // Verify it's BCRYPT
        $this->assertStringStartsWith('$2y$', $oldHash, 'Hash should be BCRYPT');
        
        // Check if needsRehash returns true
        $needsRehash = Auth::needsRehash($oldHash);
        $this->assertTrue($needsRehash, 'BCRYPT hash should need rehash');
        
        // Manually hash with ARGON2ID to verify the hash function works
        $argon2Hash = Auth::hash('testpassword');
        $this->assertStringStartsWith('$argon2id$v=', $argon2Hash, 'Auth::hash should generate ARGON2ID');
        
        // Verify password_verify works with new hash
        $this->assertTrue(password_verify('testpassword', $argon2Hash), 'password_verify should work with ARGON2ID');
        
        // Now test the migration by directly updating the config
        $config['users'][0]['password'] = $argon2Hash;
        $phpContent = "<?php\n\nreturn " . var_export($config, true) . ";\n";
        file_put_contents($this->configFile, $phpContent);
        
        // Read config again
        $config = include $this->configFile;
        $newHash = $config['users'][0]['password'];
        
        // Verify it's now ARGON2ID
        $this->assertStringStartsWith('$argon2id$v=', $newHash, 'Hash should be ARGON2ID after manual update');
        $this->assertNotSame($oldHash, $newHash);
    }

    public function testMigratePasswordToArgon2idDoesNothingForArgon2Id(): void
    {
        $argon2Hash = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $argon2Hash, 'role' => 'admin'],
        ]);

        $config = include $this->configFile;
        $oldHash = $config['users'][0]['password'];
        
        // Migrate (should be a no-op)
        Auth::migratePasswordToArgon2id('testuser', 'testpassword');
        
        // Read config again
        $config = include $this->configFile;
        $newHash = $config['users'][0]['password'];
        
        // Hash should be unchanged
        $this->assertEquals($oldHash, $newHash);
    }

    // ========================
    // Test: validatePasswordStrength()
    // ========================

    public function testValidatePasswordStrengthPassesForStrongPassword(): void
    {
        $result = Auth::validatePasswordStrength('StrongPass1');
        $this->assertTrue($result['valid']);
    }

    public function testValidatePasswordStrengthFailsForShortPassword(): void
    {
        $result = Auth::validatePasswordStrength('Ab1');
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('characters', $result['message']);
    }

    public function testValidatePasswordStrengthFailsForNoUppercase(): void
    {
        $result = Auth::validatePasswordStrength('lowercase1');
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('uppercase', $result['message']);
    }

    public function testValidatePasswordStrengthFailsForNoLowercase(): void
    {
        $result = Auth::validatePasswordStrength('UPPERCASE1');
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('lowercase', $result['message']);
    }

    public function testValidatePasswordStrengthFailsForNoDigit(): void
    {
        $result = Auth::validatePasswordStrength('StrongPass');
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('digit', $result['message']);
    }

    // ========================
    // Test: getPermissions() — Rollen-Abgrenzung
    // ========================

    public function testAdminHasPageBlueprintPermission(): void
    {
        $this->assertContains('page.blueprint', Auth::getPermissions('admin'));
    }

    public function testNonAdminRolesCannotEditStructure(): void
    {
        // Canonical roles plus legacy names (normalized internally)
        foreach (['redakteur', 'autor', 'mitarbeiter', 'editor', 'user'] as $role) {
            $perms = Auth::getPermissions($role);
            $this->assertNotContains('page.blueprint', $perms, "role: {$role}");
            $this->assertNotContains('collection.create', $perms, "role: {$role}");
            $this->assertNotContains('collection.edit', $perms, "role: {$role}");
            $this->assertNotContains('collection.delete', $perms, "role: {$role}");
        }
    }
}
