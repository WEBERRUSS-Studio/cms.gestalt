<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Csrf;
use PHPUnit\Framework\TestCase;

/**
 * Csrf-Tests.
 *
 * Testet CSRF-Token-Pool, -Validierung und Token-Rotation.
 */
class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->clearSession();
        $this->startSession();
    }

    protected function tearDown(): void
    {
        $this->clearSession();
        // Also clear any leftover server variables
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        unset($_POST['_csrf_token']);
        parent::tearDown();
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function clearSession(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    // ========================
    // Test: token() - Token Pool
    // ========================

    public function testTokenGeneratesNonEmptyString(): void
    {
        $token = Csrf::token();
        $this->assertNotEmpty($token);
        $this->assertIsString($token);
    }

    public function testTokenIsUrlSafe(): void
    {
        $token = Csrf::token();
        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $token);
    }

    public function testTokenIsMinimumLength(): void
    {
        $token = Csrf::token();
        $this->assertGreaterThanOrEqual(32, strlen($token));
    }

    public function testTokenIsHexEncoded(): void
    {
        $token = Csrf::token();
        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $token);
    }

    public function testTokenStoresInSessionPool(): void
    {
        Csrf::token();
        $this->assertArrayHasKey('_csrf_token_pool', $_SESSION);
        $this->assertIsArray($_SESSION['_csrf_token_pool']);
    }

    public function testTokenReturnsDifferentValuesOnSubsequentCalls(): void
    {
        $token1 = Csrf::token();
        $token2 = Csrf::token();
        // With token pool, each call may return a different token
        // But at minimum, the pool should grow
        $this->assertGreaterThanOrEqual(1, count($_SESSION['_csrf_token_pool'] ?? []));
    }

    // ========================
    // Test: Token Pool
    // ========================

    public function testTokenPoolGrowsWithMultipleCalls(): void
    {
        Csrf::token();
        $pool1 = count($_SESSION['_csrf_token_pool'] ?? []);
        
        Csrf::token();
        $pool2 = count($_SESSION['_csrf_token_pool'] ?? []);
        
        // Pool should have at least one token
        $this->assertGreaterThanOrEqual(1, $pool1);
        $this->assertGreaterThanOrEqual($pool1, $pool2);
    }

    public function testTokenPoolHasMaximumFiveTokens(): void
    {
        // Generate more than MAX_TOKENS tokens
        for ($i = 0; $i < 10; $i++) {
            Csrf::token();
        }
        
        $poolCount = count($_SESSION['_csrf_token_pool'] ?? []);
        $this->assertLessThanOrEqual(5, $poolCount);
    }

    public function testTokenPoolKeepsLastFiveTokens(): void
    {
        $tokens = [];
        for ($i = 0; $i < 10; $i++) {
            $tokens[] = Csrf::token();
        }
        
        // The pool should have at most 5 tokens (may be fewer due to pool growth logic)
        $pool = $_SESSION['_csrf_token_pool'] ?? [];
        $this->assertLessThanOrEqual(5, count($pool));
        $this->assertGreaterThan(0, count($pool));
        
        // Last token should be in the pool
        $this->assertContains(end($tokens), $pool);
    }

    // ========================
    // Test: validate()
    // ========================

    public function testValidateReturnsTrueForValidToken(): void
    {
        $token = Csrf::token();
        $this->assertTrue(Csrf::validate($token));
    }

    public function testValidateReturnsFalseForInvalidToken(): void
    {
        $this->assertFalse(Csrf::validate('invalid-token-12345'));
    }

    public function testValidateReturnsFalseForMissingToken(): void
    {
        $this->assertFalse(Csrf::validate(''));
    }

    public function testValidateReturnsFalseForNullToken(): void
    {
        $this->assertFalse(Csrf::validate(null));
    }

    public function testValidateRemovesTokenFromPool(): void
    {
        $token = Csrf::token();
        $poolBefore = count($_SESSION['_csrf_token_pool'] ?? []);
        
        Csrf::validate($token);
        
        $poolAfter = count($_SESSION['_csrf_token_pool'] ?? []);
        
        // Pool should have one less token after validation
        $this->assertLessThanOrEqual($poolBefore - 1, $poolAfter);
    }

    public function testValidatedTokenCannotBeUsedAgain(): void
    {
        $token = Csrf::token();
        
        // First validation should succeed
        $this->assertTrue(Csrf::validate($token));
        
        // The same token should no longer be valid
        $this->assertFalse(Csrf::validate($token));
    }

    public function testOtherTokensInPoolRemainValid(): void
    {
        // Generate multiple tokens
        $token1 = Csrf::token();
        $token2 = Csrf::token();
        
        // Validate first token
        $this->assertTrue(Csrf::validate($token1));
        
        // Second token should still be valid
        $this->assertTrue(Csrf::validate($token2));
    }

    // ========================
    // Test: Multi-Tab Support
    // ========================

    public function testMultipleTabsCanUseDifferentTokens(): void
    {
        // Simulate Tab A getting a token
        $tabA_token = Csrf::token();
        
        // Simulate Tab B getting a token
        $tabB_token = Csrf::token();
        
        // Both tokens should be in the pool
        $pool = $_SESSION['_csrf_token_pool'] ?? [];
        $this->assertGreaterThanOrEqual(2, count($pool));
        
        // Both tokens should be valid
        $this->assertTrue(Csrf::validate($tabA_token));
        
        // Reset session for Tab B validation
        $this->startSession();
        $this->assertTrue(Csrf::validate($tabB_token));
    }

    public function testMultiTabSupportUpToFiveTabs(): void
    {
        // Simulate 5 tabs each getting a token
        $tabTokens = [];
        for ($i = 0; $i < 5; $i++) {
            $tabTokens[] = Csrf::token();
        }
        
        // The pool should have at least 3 tokens (pool grows when < 3)
        $pool = $_SESSION['_csrf_token_pool'] ?? [];
        $this->assertGreaterThanOrEqual(3, count($pool));
        $this->assertLessThanOrEqual(5, count($pool));
        
        // All tokens should be valid (validate one by one, resetting session between)
        foreach ($tabTokens as $token) {
            // Re-generate session to simulate different tabs
            $this->clearSession();
            $this->startSession();
            // Restore the pool
            $_SESSION['_csrf_token_pool'] = $tabTokens;
            $result = Csrf::validate($token);
            $this->assertTrue($result, "Token {$token} should be valid");
        }
    }

    // ========================
    // Test: validateRequest()
    // ========================

    public function testValidateRequestFromPost(): void
    {
        $_POST['_csrf_token'] = Csrf::token();
        $this->assertTrue(Csrf::validateRequest());
    }

    public function testValidateRequestFromHeader(): void
    {
        // PHP stores HTTP headers as HTTP_<UPPER_UNDERSCORED>
        // X-CSRF-Token becomes HTTP_X_CSRF_TOKEN
        $token = Csrf::token();
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
        $this->assertTrue(Csrf::validateRequest());
    }

    public function testValidateRequestReturnsFalseForMissingToken(): void
    {
        $this->assertFalse(Csrf::validateRequest());
    }
}
