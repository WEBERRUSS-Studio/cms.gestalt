<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Csrf;
use PHPUnit\Framework\TestCase;

/**
 * C40 - the CSRF token lifecycle belongs to core, not to every settings page.
 *
 * Why: `validate()` deletes the token that validated (replay protection), so a token
 * is single-use. A page that posts a token itself could therefore write exactly once
 * per render: the second write answered 419, and the refusal carried no token to
 * recover with. Measured in the weberruss.studio snapshot across nine extension settings
 * doors (board rows T24 + B27, docs/audits/2026-10-30-b27-extension-settings-token-lifecycle.md),
 * which fixed it by re-implementing the lifecycle per door. `Csrf::require()` is the
 * one place it has to live: every core endpoint already calls it, so the answer now
 * carries the next token and the client half is `panel/js/csrf.js` / `api.js`.
 *
 * The ordering rule is the part that regresses silently, so it is pinned twice: as a
 * source-order tripwire (the C22/C41 pattern) and as behaviour on the token values.
 */
final class CsrfTokenHandoutTest extends TestCase
{
    private const SOURCE = __DIR__ . '/../../core/security/csrf.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearSession();
        $this->startSession();
    }

    protected function tearDown(): void
    {
        $this->clearSession();
        unset($_POST['_csrf_token'], $_SERVER['HTTP_X_CSRF_TOKEN']);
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

    private function source(): string
    {
        return (string) file_get_contents(self::SOURCE);
    }

    /**
     * The gate body, so the tripwires below read the shipped method rather than a copy.
     */
    private function requireBody(): string
    {
        $source = $this->source();
        $open = strpos($source, 'public static function require(): void');
        $this->assertNotFalse($open, 'Csrf::require() is the gate every core endpoint uses - it must exist');

        $body = substr($source, (int) $open);
        $end = strpos($body, "\n    }");
        $this->assertNotFalse($end, 'the require() body does not close in the shape this test reads');

        return (string) substr($body, 0, $end);
    }

    // ========================
    // The ordering rule, as source order
    // ========================

    public function testTheGateHandsOutAToken(): void
    {
        $this->assertSame(
            1,
            substr_count($this->requireBody(), 'self::handOutToken()'),
            'the gate must hand out exactly one token - one hand-out outside the branch covers both answers'
                . ' (the 419 is the answer a client replays from)'
        );
    }

    public function testTheHandOutRunsAfterValidationNotBefore(): void
    {
        $body = $this->requireBody();

        $validated = strpos($body, 'self::validateRequest(');
        $issued = strpos($body, 'self::handOutToken()');

        $this->assertNotFalse($validated, 'the gate must still validate');
        $this->assertNotFalse($issued, 'the gate must hand out the next token');
        $this->assertGreaterThan(
            $validated,
            $issued,
            'token() returns the newest token in the pool, which is the very token the request just spent when it'
                . ' is read before validate() - handing that out returns a dead token (task C40)'
        );
    }

    public function testTheHandOutComesBeforeTheRefusalItAnswers(): void
    {
        $body = $this->requireBody();

        $issued = strpos($body, 'self::handOutToken()');
        $refusal = strpos($body, 'http_response_code(419)');

        $this->assertNotFalse($refusal, 'a spent token must still answer 419, not 403 (the T24 precedent)');
        $this->assertLessThan(
            $refusal,
            $issued,
            'the 419 branch must carry the token too - it is the answer the client replays from'
        );
    }

    public function testTheHandOutEmitsTheTokenHeaderCoreClientsRead(): void
    {
        $this->assertMatchesRegularExpression(
            '/header\(\s*\'X-CSRF-Token: \' \. \$next\s*\)/',
            $this->source(),
            'the hand-out must go out as X-CSRF-Token - that is the header panel/js/api.js and panel/js/csrf.js read'
        );
    }

    // ========================
    // The lifecycle, as behaviour
    // ========================

    public function testTheHandedOutTokenIsNotTheOneTheRequestSpent(): void
    {
        $spent = Csrf::token();
        $_POST['_csrf_token'] = $spent;

        $this->assertTrue(Csrf::validateRequest(), 'the first write must validate');
        $issued = Csrf::handOutToken();

        $this->assertNotSame($spent, $issued, 'the answer must carry a different token than the request spent');
    }

    public function testTheSpentTokenIsStillRefusedAfterTheHandOut(): void
    {
        $spent = Csrf::token();
        $this->assertTrue(Csrf::validate($spent));

        Csrf::handOutToken();

        $this->assertFalse(Csrf::validate($spent), 'the hand-out must not put the spent token back in the pool');
    }

    public function testAWriteChainOfThreeWritesEachGetsTheTokenForTheNextOne(): void
    {
        // The B27 chain: one page render, three writes. Read the token an answer
        // carries, post it again - every write validates.
        $token = Csrf::token();

        for ($write = 1; $write <= 3; $write++) {
            $_POST['_csrf_token'] = $token;
            $this->assertTrue(Csrf::validateRequest(), "write {$write} must validate with the token the last answer handed out");
            $token = Csrf::handOutToken();
        }
    }
}
