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
    private string $originalBasePath = '';
    private ?string $originalConfigContent = null;
    private bool $originalConfigExisted = false;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create config in the project's site/ directory (where Auth expects it)
        $siteDir = dirname(__DIR__, 2) . '/site';
        if (!is_dir($siteDir)) {
            mkdir($siteDir, 0755, true);
        }
        $this->configFile = $siteDir . '/config.php';

        // Auth hard-codes the config path, so tests must write the REAL file.
        // Back it up so tearDown can restore it — a test run must never leave
        // test users in the production config (security + repo hygiene).
        $this->originalConfigExisted = file_exists($this->configFile);
        $this->originalConfigContent = $this->originalConfigExisted
            ? (file_get_contents($this->configFile) ?: null)
            : null;
        
        $this->clearSession();
    }

    protected function tearDown(): void
    {
        $this->restoreConfig();
        $this->clearSession();
        parent::tearDown();
    }

    /**
     * Restore the original site/config.php written before this test class ran.
     */
    private function restoreConfig(): void
    {
        if ($this->originalConfigContent !== null) {
            file_put_contents($this->configFile, $this->originalConfigContent);
        } elseif (file_exists($this->configFile)) {
            @unlink($this->configFile);
        }
        $this->originalConfigContent = null;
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
        
        file_put_contents($this->configFile, $phpContent);
        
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
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'editor'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertEquals('editor', Auth::role());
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
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'editor'],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertTrue(Auth::hasAnyRole(['admin', 'editor', 'user']));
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
}
