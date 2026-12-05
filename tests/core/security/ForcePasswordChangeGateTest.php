<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use PHPUnit\Framework\TestCase;
use gestalt\Auth;

/**
 * Server-side gate for a pending forced password change.
 *
 * The panel UI already routes to the change-password screen (window
 * .cms_needs_password_change), but that is client-side only — the API itself
 * accepted every mutation while a forced change was pending. These tests pin
 * the pure classifier the API bootstrap enforces: state-changing requests are
 * blocked with 403 until the password is changed, except the ones needed to
 * complete (or leave) the flow.
 */
final class ForcePasswordChangeGateTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function requestMatrixProvider(): array
    {
        return [
            'page save blocked' => ['POST', '/api/pages/update.php', true],
            'entry create blocked' => ['POST', '/api/entries/create.php', true],
            'entry delete blocked' => ['DELETE', '/api/entries/delete.php', true],
            'cache flush blocked' => ['POST', '/api/cache.php', true],
            'media upload blocked' => ['POST', '/api/media/upload.php', true],
            'extension toggle blocked' => ['POST', '/api/extensions/toggle.php', true],
            'change password allowed' => ['POST', '/api/users/change-password.php', false],
            'logout allowed' => ['POST', '/api/logout.php', false],
            'csrf refresh allowed' => ['GET', '/api/csrf-token.php', false],
            'reads allowed (panel must render)' => ['GET', '/api/pages/update.php', false],
            'panel document allowed' => ['GET', '/panel/index.php', false],
            'preflight allowed' => ['OPTIONS', '/api/pages/update.php', false],
            'change-password via PUT blocked? (only allowlisted file matters)' => ['PUT', '/api/users/change-password.php', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('requestMatrixProvider')]
    public function testGate(string $method, string $script, bool $expectBlocked): void
    {
        $this->assertSame(
            $expectBlocked,
            Auth::blocksRequestForPendingPasswordChange($method, $script),
            "$method $script"
        );
    }

    public function testUnknownMutatingVerbsAgainstOtherEndpointsAreBlocked(): void
    {
        $this->assertTrue(Auth::blocksRequestForPendingPasswordChange('PATCH', '/api/site.php'));
        $this->assertTrue(Auth::blocksRequestForPendingPasswordChange('POST', '/api/users/create.php'));
    }

    public function testAllowlistMatchesTheFileNotAPathFragment(): void
    {
        // an endpoint whose path merely CONTAINS the allowlisted name must not slip through
        $this->assertTrue(
            Auth::blocksRequestForPendingPasswordChange('POST', '/api/pages/change-password-evil.php')
        );
    }
}
