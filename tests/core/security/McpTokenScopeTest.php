<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\ApiTokenManager;
use gestalt\Auth;
use gestalt\tests\Support\SiteConfigFixture;
use PHPUnit\Framework\TestCase;

/**
 * The effective-permission rule of the MCP token seam (MCP-02, Decision 0056):
 * effective permission = token scope ∩ the bound user's panel role.
 *
 * The intersection itself is the existing `Auth::hasPermission` machinery —
 * these pins say what the MCP permission names mean through it, in both
 * directions:
 *
 *   - token scope WITHOUT the role grant grants nothing: a redactor-role user
 *     carrying an mcp.draft.write token cannot exercise it, because the role
 *     does not grant the name (the content permission the tools check is the
 *     same rule one layer down — MCP-03's tools check it through the same
 *     intersection);
 *   - a scoped token limits even the admin role: an admin whose token carries
 *     only mcp.read cannot write.
 *
 * Harness as AuthApiTokenTest: the run's scratch config (SITE_CONFIG_FILE) is
 * the scratching post — the real site/config.php is never touched
 * (Decision 0016).
 */
class McpTokenScopeTest extends TestCase
{
    private string $configFile;
    private string $storageFile;

    protected function setUp(): void
    {
        $this->configFile = SITE_CONFIG_FILE;

        $baseDir = sys_get_temp_dir() . '/gestalt-mcp-scope-' . uniqid();
        mkdir($baseDir, 0750, true);
        $this->storageFile = $baseDir . '/api_tokens.json';
        ApiTokenManager::setStoragePath($this->storageFile);

        $this->clearAuthState();
        $this->clearServerHeaders();
    }

    protected function tearDown(): void
    {
        ApiTokenManager::setStoragePath(null);
        $this->clearAuthState();
        $this->clearServerHeaders();

        if (file_exists($this->storageFile)) {
            unlink($this->storageFile);
        }
        $baseDir = dirname($this->storageFile);
        if (is_dir($baseDir) && str_contains($baseDir, 'gestalt-mcp-scope-')) {
            rmdir($baseDir);
        }

        parent::tearDown();
    }

    private function clearAuthState(): void
    {
        $ref = new \ReflectionClass(Auth::class);
        foreach (['user', 'apiTokenCache'] as $prop) {
            if ($ref->hasProperty($prop)) {
                $p = $ref->getProperty($prop);
                $p->setValue(null, null);
            }
        }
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

    /**
     * Mint a token for $userId and present it as the request's token.
     *
     * @param string[] $permissions
     */
    private function presentToken(array $permissions, string $userId): void
    {
        $result = ApiTokenManager::create('mcp-scope-test', $permissions, 30, $userId);
        $_SERVER['HTTP_X_API_TOKEN'] = $result['plaintext'];
    }

    // ── Direction 1: token scope without the role grant grants nothing ──

    public function testTokenScopeWithoutARoleGrantGrantsNothing(): void
    {
        SiteConfigFixture::write($this->configFile, [
            ['username' => 'anna', 'password' => Auth::hash('secret'), 'role' => 'redakteur'],
        ]);
        // The token carries both MCP names; the redakteur role grants neither
        // (the role map is the product's decision — MCP-03 widens it if the
        // interface opens to editors). The intersection must deny.
        $this->presentToken(['mcp.read', 'mcp.draft.write'], 'anna');

        $this->assertTrue(Auth::check(), 'the token itself is valid');
        $this->assertFalse(
            Auth::hasPermission('mcp.read'),
            'a token cannot grant what the bound user\'s role does not'
        );
        $this->assertFalse(
            Auth::hasPermission('mcp.draft.write'),
            'a token cannot grant what the bound user\'s role does not'
        );
    }

    // ── Direction 2: a scoped token limits even the admin role ──

    public function testAdminWithAReadOnlyScopedTokenCannotWrite(): void
    {
        SiteConfigFixture::write($this->configFile, [
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $this->presentToken(['mcp.read'], 'admin');

        $this->assertTrue(Auth::check());
        $this->assertTrue(Auth::hasPermission('mcp.read'));
        $this->assertFalse(
            Auth::hasPermission('mcp.draft.write'),
            'a read-only-scoped admin token must not reach the write permission'
        );
    }

    public function testAdminWithBothMcpPermissionsExercisesBoth(): void
    {
        SiteConfigFixture::write($this->configFile, [
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $this->presentToken(['mcp.read', 'mcp.draft.write'], 'admin');

        $this->assertTrue(Auth::check());
        $this->assertTrue(Auth::hasPermission('mcp.read'));
        $this->assertTrue(Auth::hasPermission('mcp.draft.write'));
    }

    public function testWildcardTokenExercisesTheRoleSetIncludingMcpNames(): void
    {
        SiteConfigFixture::write($this->configFile, [
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $this->presentToken(['*'], 'admin');

        $this->assertTrue(Auth::check());
        $this->assertTrue(Auth::hasPermission('mcp.read'));
        $this->assertTrue(Auth::hasPermission('mcp.draft.write'));
    }

    // ── The rule one layer down: the tools' content permissions ──

    public function testTheUnderlyingContentPermissionStillIntersects(): void
    {
        // The MCP-03 tools check content permissions through the same
        // intersection: an admin token scoped to the MCP names alone holds
        // no content permission — a draft-write tool would find nothing to
        // write with until the token also carries the content scope.
        SiteConfigFixture::write($this->configFile, [
            ['username' => 'admin', 'password' => Auth::hash('secret'), 'role' => 'admin'],
        ]);
        $this->presentToken(['mcp.draft.write'], 'admin');

        $this->assertTrue(Auth::check());
        $this->assertTrue(Auth::hasPermission('mcp.draft.write'));
        $this->assertFalse(
            Auth::hasPermission('entry.create'),
            'the token scope bounds the content permissions the tools check too'
        );
    }
}