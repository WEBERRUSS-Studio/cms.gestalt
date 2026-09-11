<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\ApiTokenManager;
use gestalt\Auth;
use gestalt\Csrf;
use PHPUnit\Framework\TestCase;

/**
 * Auth-Integration für stateless API-Tokens.
 *
 * Testet: Token-Header (X-API-Token + Bearer), Session-Fallback,
 * Permission-Scoping (Token-Liste überschneidet die Rolle),
 * Token-User-Entfernung und CSRF-Entschärfung bei Token-Auth.
 *
 * Folgt dem Backup/Restore-Muster aus AuthTest: die echte
 * site/config.php wird gesichert und wiederhergestellt.
 */
class AuthApiTokenTest extends TestCase
{
    private string $configFile;
    private string $configBackup;
    private string $storageFile;

    protected function setUp(): void
    {
        // NOTE: this test lives one level deeper than AuthTest
        // (tests/core/security/ vs tests/core/) — go up THREE levels.
        $this->configFile = dirname(__DIR__, 3) . '/site/config.php';
        $this->configBackup = $this->configFile . '.phpunit-backup';
        if (file_exists($this->configFile)) {
            copy($this->configFile, $this->configBackup);
        }

        $baseDir = sys_get_temp_dir() . '/gestalt-auth-token-' . uniqid();
        mkdir($baseDir, 0750, true);
        $this->storageFile = $baseDir . '/api_tokens.json';
        ApiTokenManager::setStoragePath($this->storageFile);

        $this->clearAuthState();
        $this->clearServerHeaders();
    }

    protected function tearDown(): void
    {
        if (file_exists($this->configBackup)) {
            rename($this->configBackup, $this->configFile);
        } elseif (!file_exists($this->configBackup) && file_exists($this->configFile)) {
            unlink($this->configFile);
        }

        ApiTokenManager::setStoragePath(null);
        $this->clearAuthState();
        $this->clearServerHeaders();

        // Remove temp storage
        if (file_exists($this->storageFile)) {
            unlink($this->storageFile);
        }
        $baseDir = dirname($this->storageFile);
        if (is_dir($baseDir) && strpos($baseDir, 'gestalt-auth-token-') !== false) {
            rmdir($baseDir);
        }

        parent::tearDown();
    }

    private function writeConfig(array $users): void
    {
        $php = "<?php return array('users' => array(\n";
        foreach ($users as $u) {
            $php .= "  array('username' => " . var_export($u['username'], true)
                . ", 'password' => " . var_export($u['password'], true)
                . ", 'role' => " . var_export($u['role'], true) . "),\n";
        }
        $php .= "));";
        file_put_contents($this->configFile, $php);
    }

    private function createToken(array $permissions = ['*'], string $userId = 'admin'): string
    {
        $result = ApiTokenManager::create('test-token', $permissions, null, $userId);
        return $result['plaintext'];
    }

    private function clearAuthState(): void
    {
        // Reset Auth statics (user cache + token cache)
        $ref = new \ReflectionClass(Auth::class);
        foreach (['user', 'apiTokenCache'] as $prop) {
            if ($ref->hasProperty($prop)) {
                $p = $ref->getProperty($prop);
                $p->setValue(null, null);
            }
        }
        // Destroy any test session AND drop the session cookie, otherwise
        // startSession() in a later test reloads another test's session
        // (same process, persistent $_COOKIE).
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_unset();
            session_destroy();
        }
        $_SESSION = [];
        unset($_COOKIE[session_name()]);
    }

    private function clearServerHeaders(): void
    {
        unset($_SERVER['HTTP_X_API_TOKEN'], $_SERVER['HTTP_AUTHORIZATION']);
    }

    // ── Authentication ────────────────────────────────────

    public function testTokenHeaderAuthenticatesWithoutSession(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $_SERVER['HTTP_X_API_TOKEN'] = $this->createToken();

        $this->assertTrue(Auth::check());
        $this->assertSame('admin', Auth::username());
        $this->assertSame('api-token', Auth::user()['auth'] ?? null);
        $this->assertTrue(Auth::isApiTokenAuth());
    }

    public function testBearerAuthorizationHeaderFallsBackToSamePath(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->createToken();

        $this->assertTrue(Auth::check());
        $this->assertSame('admin', Auth::username());
    }

    public function testInvalidTokenIsRejected(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $this->createToken(); // a real token exists, but this is not it
        $_SERVER['HTTP_X_API_TOKEN'] = str_repeat('0', 64);

        $this->assertFalse(Auth::check());
        $this->assertNull(Auth::user());
        $this->assertFalse(Auth::isApiTokenAuth());
    }

    public function testExpiredTokenIsRejected(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $result = ApiTokenManager::create('short', ['*'], null, 'admin');
        $stored = json_decode(file_get_contents($this->storageFile), true);
        $stored['tokens'][$result['token']->getId()]['expires_at'] = time() - 10;
        file_put_contents($this->storageFile, json_encode($stored));

        $_SERVER['HTTP_X_API_TOKEN'] = $result['plaintext'];

        $this->assertFalse(Auth::check());
    }

    public function testTokenForDeletedUserIsRejected(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $token = $this->createToken();

        // User removed from config, token still in storage
        $this->writeConfig([
            ['username' => 'other', 'password' => Auth::hash('x'), 'role' => 'redakteur'],
        ]);
        $_SERVER['HTTP_X_API_TOKEN'] = $token;

        $this->assertFalse(Auth::check());
    }

    public function testNoHeaderFallsBackToSessionCheck(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $this->createToken(); // exists, but not sent

        $this->assertFalse(Auth::check());
    }

    // ── Permission scoping ────────────────────────────────

    public function testRestrictedTokenLimitsAdminRole(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $_SERVER['HTTP_X_API_TOKEN'] = $this->createToken(['entry.view', 'entry.edit']);

        $this->assertTrue(Auth::check());
        $this->assertTrue(Auth::hasPermission('entry.view'));
        $this->assertTrue(Auth::hasPermission('entry.edit'));
        $this->assertFalse(Auth::hasPermission('user.manage'));
        $this->assertFalse(Auth::hasPermission('page.view'));
    }

    public function testWildcardTokenKeepsFullRolePermissions(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $_SERVER['HTTP_X_API_TOKEN'] = $this->createToken(['*']);

        $this->assertTrue(Auth::check());
        $this->assertTrue(Auth::hasPermission('user.manage'));
        $this->assertTrue(Auth::hasPermission('page.view'));
    }

    public function testRestrictedTokenCannotGrantBeyondRole(): void
    {
        // Redakteur token claiming user.manage — role has no such permission.
        $this->writeConfig([
            ['username' => 'anna', 'password' => Auth::hash('secret'), 'role' => 'redakteur'],
        ]);
        // Token claims user.manage (role lacks it) AND entry.view (role has it)
        $_SERVER['HTTP_X_API_TOKEN'] = $this->createToken(['user.manage', 'entry.view'], 'anna');

        $this->assertTrue(Auth::check());
        // Token grants user.manage, but the redakteur role has no such
        // permission — intersection must deny.
        $this->assertFalse(Auth::hasPermission('user.manage'));
        // entry.view: granted by token AND by role → allowed
        $this->assertTrue(Auth::hasPermission('entry.view'));
    }

    // ── CSRF ──────────────────────────────────────────────

    public function testCsrfIsExemptForTokenAuth(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $_SERVER['HTTP_X_API_TOKEN'] = $this->createToken();

        // No session, no CSRF token anywhere — still valid: header-based
        // auth is CSRF-immune.
        $this->assertTrue(Csrf::validateRequest());
    }

    public function testCsrfStillRequiredForSessionRequests(): void
    {
        $this->writeConfig([
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        // No token header, no session token → must be rejected
        $this->assertFalse(Csrf::validateRequest());
    }
}
