<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Tests the custom error message passthrough in Validator::applyRule().
 *
 * Validates that when a validation method returns a string message (already
 * containing proper placeholders), that message is used directly instead of
 * being regenerated.
 */
class ValidatorCustomMessageTest extends TestCase
{
    public function testRequiredRuleReturnsCustomMessage(): void
    {
        $v = new Validator([
            'email' => '',
        ], [
            'email' => ['required'],
        ], [
            'email.required' => 'Bitte geben Sie Ihre E-Mail-Adresse ein.',
        ]);

        $v->validate();
        $this->assertTrue($v->hasErrors());
        $this->assertSame('Bitte geben Sie Ihre E-Mail-Adresse ein.', $v->first('email'));
    }

    public function testEmailRuleReturnsCustomMessage(): void
    {
        $v = new Validator([
            'email' => 'not-an-email',
        ], [
            'email' => ['email'],
        ], [
            'email.email' => 'Die E-Mail-Adresse ist ungültig.',
        ]);

        $v->validate();
        $this->assertTrue($v->hasErrors());
        $this->assertSame('Die E-Mail-Adresse ist ungültig.', $v->first('email'));
    }

    public function testMinLengthRuleReturnsCustomMessage(): void
    {
        $v = new Validator([
            'password' => 'ab',
        ], [
            'password' => ['minLength:6'],
        ], [
            'password.minLength' => 'Das Passwort muss mindestens {min} Zeichen haben.',
        ]);

        $v->validate();
        $this->assertTrue($v->hasErrors());
        $this->assertSame('Das Passwort muss mindestens 6 Zeichen haben.', $v->first('password'));
    }

    public function testMultipleFieldsAllHaveCustomMessages(): void
    {
        $v = new Validator([
            'username' => '',
            'email' => 'invalid',
            'age' => 'not-a-number',
        ], [
            'username' => ['required'],
            'email' => ['email'],
            'age' => ['numeric'],
        ], [
            'username.required' => 'Benutzername wird benötigt.',
            'email.email' => 'Ungültige E-Mail-Adresse.',
            'age.numeric' => 'Alter muss eine Zahl sein.',
        ]);

        $v->validate();
        $this->assertTrue($v->hasErrors());
        $this->assertSame('Benutzername wird benötigt.', $v->first('username'));
        $this->assertSame('Ungültige E-Mail-Adresse.', $v->first('email'));
        $this->assertSame('Alter muss eine Zahl sein.', $v->first('age'));
    }

    public function testCustomMessageWithPlaceholders(): void
    {
        $v = new Validator([
            'name' => 'x',
        ], [
            'name' => ['minLength:5'],
        ], [
            'name.minLength' => '{field} muss mindestens {{min}} Zeichen lang sein.',
        ]);

        $v->validate();
        $this->assertTrue($v->hasErrors());
        $this->assertSame('name muss mindestens 5 Zeichen lang sein.', $v->first('name'));
    }

    public function testNoErrorsWhenValidationPasses(): void
    {
        $v = new Validator([
            'email' => 'test@example.com',
        ], [
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Erfüllt.',
            'email.email' => 'Erfüllt.',
        ]);

        $v->validate();
        $this->assertFalse($v->hasErrors());
        $this->assertNull($v->first('email'));
    }

    public function testPassesAndFails(): void
    {
        $vPass = new Validator(['email' => 'a@b.de'], ['email' => ['email']]);
        $this->assertTrue($vPass->passes());
        $this->assertFalse($vPass->fails());

        $vFail = new Validator(['email' => 'bad'], ['email' => ['email']]);
        $this->assertFalse($vFail->passes());
        $this->assertTrue($vFail->fails());
    }

    public function testAllErrors(): void
    {
        $v = new Validator([
            'email' => '',
            'url' => 'not-a-url',
        ], [
            'email' => ['required', 'email'],
            'url' => ['url'],
        ]);

        $v->validate();
        $this->assertTrue($v->hasErrors());
        $all = $v->all();
        $this->assertGreaterThan(0, count($all));
    }

    public function testJsonResponse(): void
    {
        $v = new Validator(['email' => ''], ['email' => ['required']]);
        $v->validate();

        $result = $v->toJsonResponse();
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('errors', $result);
        $this->assertArrayHasKey('email', $result['errors']);
    }
}
