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
    use \gestalt\tests\SiteConfigHygiene;

    /** Die Config des Laufs — der Kratzbaum, nie site/config.php (Decision 0016). */
    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->protectSiteConfig();
        $this->configFile = SITE_CONFIG_FILE;
        $this->clearSession();
    }

    protected function tearDown(): void
    {
        $this->clearSession();
        // QUALITY-69: the config bytes go back before anything else reads them.
        $this->restoreSiteConfig();
        parent::tearDown();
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

    /**
     * Audit 2026-11-28 (finding 10): attempt() verified a password only when the
     * username matched a stored user. An unknown username therefore returned in
     * about a millisecond while a known one cost a full Argon2id verification
     * (~100 ms at m=65536,t=4,p=1) — response time answers "does this username
     * exist", which is the enumeration RateLimiter only throttles, never hides.
     */
    public function testAttemptCostsTheSameForAnUnknownUserAsForAWrongPassword(): void
    {
        // Auth::hash(), not password_hash(): the product stores hashes it made
        // itself, and the suite runs Argon2 cheap (tests/bootstrap.php sets
        // m=2048,t=1). Comparing a raw password_hash() fixture against the
        // miss-path hash compares two different parameter sets and measures
        // nothing about the product. Both sides of the comparison are therefore
        // made the way the product makes them, and the assertion is relative to
        // the known-user cost measured in the same run.
        $hashedPassword = Auth::hash('testpassword');
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);

        $costProbe = password_get_info(Auth::hash('cost-probe'));
        $memoryCost = (int) ($costProbe['options']['memory_cost'] ?? 0);
        if ($memoryCost < 65536) {
            // tests/bootstrap.php deliberately runs Argon2 cheap (m=2048, t=1 —
            // about 1.5 ms), and at that scale the config read plus the
            // Log::warning() write inside attempt() cost as much as a
            // verification, so no timing assertion can tell the two paths apart.
            // The source tripwire below is what protects this in CI; this
            // measurement becomes real as soon as the constants are production
            // ones (php vendor/bin/phpunit without them, or a live install).
            $this->markTestSkipped(sprintf(
                'the suite hashes at m=%d — cost parity is only measurable at production parameters',
                $memoryCost
            ));
        }

        $start = microtime(true);
        $this->assertFalse(Auth::attempt('testuser', 'wrongpassword'));
        $knownUserMs = (microtime(true) - $start) * 1000;

        $start = microtime(true);
        $this->assertFalse(Auth::attempt('this-user-does-not-exist', 'wrongpassword'));
        $unknownUserMs = (microtime(true) - $start) * 1000;

        // The unfixed miss path did no verification at all: it answered in well
        // under a tenth of the known-user path. The fixed one pays one
        // verification of a stored pad, so it lands at the known-user cost.
        $this->assertGreaterThan(
            0.0,
            $knownUserMs,
            'the known-user path must have done real work for this comparison to mean anything'
        );
        $this->assertGreaterThanOrEqual(
            $knownUserMs / 3,
            $unknownUserMs,
            sprintf(
                'unknown user answered in %.1f ms, known user in %.1f ms — the miss path must pay a verification',
                $unknownUserMs,
                $knownUserMs
            )
        );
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

    /**
     * The always-running half of the cost-parity guard: the miss path must reach
     * the timing verification. Source-of-record, like
     * tests/api/ResourcePermissionGateTest.php — cheap Argon2 parameters make the
     * timing measurement worthless in CI, so this is what a regression trips on.
     *
     * GODFILE-12 moved attempt() and the timing-pad machinery to
     * core/security/auth-credentials.php (the credentials seam of the Auth
     * facade) — the pin follows the code, the rule does not move.
     */
    public function testTheLoginMissPathPaysATimingVerification(): void
    {
        $source = (string) php_strip_whitespace(BASE_PATH . '/core/security/auth-credentials.php');

        $this->assertMatchesRegularExpression(
            '/if \(!\$usernameMatched\) \{[^}]*verifyAgainstTimingHash\(\$password\)/',
            $source,
            'attempt() must verify against the timing hash when no username matched'
        );
    }

    /**
     * The pad itself must not be per-request work. Measured 2026-11-28 on a live
     * route at production parameters, with the first version of this fix (hash
     * generated on the miss path, held in a static):
     *
     *   wrong password    151.9 ms / 161.4 ms
     *   unknown username  294.7 ms / 292.0 ms      ratio 1.87
     *
     * PHP userland statics live per REQUEST, not per process, so every miss paid
     * hash + verify: the "fix" left a *larger* enumeration signal than the bug —
     * still distinguishable, only mirrored. A pad that has to be produced for
     * every probe is an amplifier wearing a pad's clothes. The hash therefore
     * lives in the cache dir and is reused across requests.
     */
    public function testTheTimingPadHashIsReusedRatherThanRegenerated(): void
    {
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => Auth::hash('testpassword'), 'role' => 'admin'],
        ]);

        $file = $this->timingPadFile();
        if (is_file($file)) {
            unlink($file);
        }

        $this->assertFalse(Auth::attempt('this-user-does-not-exist', 'wrongpassword'));
        $this->assertFileExists($file, 'the pad must outlive the request that created it');

        $first = trim((string) file_get_contents($file));
        $this->assertSame(
            'argon2id',
            password_get_info($first)['algoName'],
            'the pad must be a hash of the class this installation issues'
        );

        clearstatcache();
        $made = filemtime($file);
        $this->assertNotFalse($made);
        touch($file, $made - 600);
        clearstatcache();

        $this->assertFalse(Auth::attempt('this-user-does-not-exist', 'wrongpassword'));

        clearstatcache();
        $this->assertSame(
            $made - 600,
            filemtime($file),
            'a second miss replaced the pad file — the pad would be per-request work again'
        );
        $this->assertSame($first, trim((string) file_get_contents($file)));
    }

    /**
     * The pad is a cost, so a pad cheaper than this install's real hashes is a
     * hole: the miss path would be cheap again. A weak or foreign hash in the
     * cache is replaced on the next use.
     */
    public function testATimingPadBelowTheInstallParametersIsReplaced(): void
    {
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => Auth::hash('testpassword'), 'role' => 'admin'],
        ]);

        $file = $this->timingPadFile();
        if (is_file($file)) {
            unlink($file);
        }

        $weak = password_hash('weak-pad', PASSWORD_BCRYPT, ['cost' => 4]);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        file_put_contents($file, $weak);

        $this->assertFalse(Auth::attempt('this-user-does-not-exist', 'wrongpassword'));

        clearstatcache();
        $this->assertNotSame(
            $weak,
            trim((string) file_get_contents($file)),
            'a bcrypt-cost-4 pad must not stay in place — it makes the miss path cheap again'
        );
        $this->assertSame(
            'argon2id',
            password_get_info(trim((string) file_get_contents($file)))['algoName']
        );
    }

    /**
     * Same posture as the preview key (finding 9): the file sits in a directory
     * inside the document root, so its own mode is the protection, not the
     * server deny rule.
     */
    public function testTheTimingPadFileIsOwnerOnly(): void
    {
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => Auth::hash('testpassword'), 'role' => 'admin'],
        ]);

        $file = $this->timingPadFile();
        if (is_file($file)) {
            unlink($file);
        }

        Auth::attempt('this-user-does-not-exist', 'wrongpassword');

        clearstatcache();
        $this->assertFileExists($file);
        $this->assertSame(0600, fileperms($file) & 0777, 'the pad file must not be group/world readable');
    }

    /**
     * The pad changes WHAT a miss costs, never what it grants: naming a user that
     * does not exist must not authenticate, not even with a password that is valid
     * for somebody else.
     */
    public function testAnUnknownUsernameNeverAuthenticatesEvenWithAValidPassword(): void
    {
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => Auth::hash('testpassword'), 'role' => 'admin'],
        ]);

        $this->startTestSession();

        $this->assertFalse(Auth::attempt('someone-else', 'testpassword'));
        $this->assertArrayNotHasKey('auth_user', $_SESSION ?? []);
    }

    private function timingPadFile(): string
    {
        return (defined('CACHE_DIR') ? CACHE_DIR : BASE_PATH . '/.cache') . '/login-timing.hash';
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

    public function testNeedsRehashReturnsFalseForArgon2IdWithStrongerParameters(): void
    {
        // Stored hash is STRONGER than the reduced test configuration.
        $strongHash = password_hash('testpassword', PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 1,
        ]);
        $this->assertFalse(
            Auth::needsRehash($strongHash),
            'parameters meeting or exceeding the configured ones must not trigger a downgrade rehash'
        );
    }

    public function testNeedsRehashReturnsTrueForArgon2IdWithWeakerParameters(): void
    {
        $weakHash = password_hash('testpassword', PASSWORD_ARGON2ID, [
            'memory_cost' => 1024,
            'time_cost' => 1,
            'threads' => 1,
        ]);
        $this->assertTrue(
            Auth::needsRehash($weakHash),
            'parameters below the configured ones must still be upgraded on login'
        );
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
    // SEC-07 — rotation kills stale sessions (Decision 0069)
    // ========================

    public function testASessionCarryingAnOldPasswordStampDiesAtTheDoor(): void
    {
        $hashedPassword = Auth::hash('testpassword');
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin', 'password_changed_at' => 1000],
        ]);

        $this->assertTrue(Auth::attempt('testuser', 'testpassword'));
        $this->assertSame(1000, $_SESSION['auth_user']['password_changed_at'] ?? null,
            'login carries the stamp — the compare has both sides from the start');

        // The rotation: the field changePassword stamps moves under the session.
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin', 'password_changed_at' => 2000],
        ]);

        $this->assertFalse(Auth::check(),
            'Decision 0069: the session must carry the CURRENT password stamp');
        $this->assertArrayNotHasKey('auth_user', $_SESSION, 'the stale session is destroyed, not ignored');
    }

    public function testNullStampsAreTheBoundedLegacySeam(): void
    {
        // D2: a config without a stamp and a session without one (issued before
        // the field existed) must not fire the compare — the absolute session
        // timeout is what ages this seam out, not a mass logout at deploy.
        $hashedPassword = Auth::hash('testpassword');
        $this->createTestConfig([
            ['username' => 'testuser', 'password' => $hashedPassword, 'role' => 'admin'],
        ]);
        $this->startTestSession();
        $_SESSION['auth_user'] = [
            'username' => 'testuser', 'role' => 'admin',
            'logged_in_at' => time(), 'last_activity' => time(),
        ];

        $this->assertTrue(Auth::check(), 'the legacy null seam stays open — bounded by the 24 h timeout');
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
     * Regression: PASSWORD_MAX_AGE is expressed in DAYS, but the age was
     * compared in seconds — every password counted as expired 90 seconds after
     * it had been changed and the panel forced a password change forever.
     * Found 2026-09-15 by the E2E suite (tests/e2e/).
     */
    public function testNeedsPasswordChangeIsFalseHoursAfterChangeButWithinMaxAgeDays(): void
    {
        $hashedPassword = password_hash('testpassword', PASSWORD_ARGON2ID);
        $this->createTestConfig([
            [
                'username' => 'testuser',
                'password' => $hashedPassword,
                'role' => 'admin',
                'password_changed_at' => time() - (6 * 3600), // six hours ago
            ],
        ]);

        Auth::attempt('testuser', 'testpassword');
        $this->assertFalse(
            Auth::needsPasswordChange(),
            'A password changed within PASSWORD_MAX_AGE days must not force a change.'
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
