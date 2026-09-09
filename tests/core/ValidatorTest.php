<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Validator-Tests.
 *
 * Testet das Validator-Objekt mit Regeln wie required, email, url, min, max, etc.
 */
class ValidatorTest extends TestCase
{
    // ========================
    // Test: required rule
    // ========================

    public function testRequiredPassesForNonEmptyValue(): void
    {
        $validator = Validator::make(['name' => 'John'], ['name' => 'required']);
        $this->assertTrue($validator->validate());
    }

    public function testRequiredFailsForEmptyValue(): void
    {
        $validator = Validator::make(['name' => ''], ['name' => 'required']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('name'));
    }

    public function testRequiredFailsForNullValue(): void
    {
        $validator = Validator::make(['name' => null], ['name' => 'required']);
        $this->assertFalse($validator->validate());
    }

    // ========================
    // Test: email rule
    // ========================

    public function testEmailPassesForValidEmail(): void
    {
        $validator = Validator::make(['email' => 'user@example.com'], ['email' => 'email']);
        $this->assertTrue($validator->validate());
    }

    public function testEmailFailsForInvalidEmail(): void
    {
        $validator = Validator::make(['email' => 'not-an-email'], ['email' => 'email']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('email'));
    }

    public function testEmailPassesForEmptyValue(): void
    {
        $validator = Validator::make(['email' => ''], ['email' => 'email']);
        $this->assertTrue($validator->validate());
    }

    // ========================
    // Test: url rule
    // ========================

    public function testUrlPassesForValidUrl(): void
    {
        $validator = Validator::make(['url' => 'https://example.com'], ['url' => 'url']);
        $this->assertTrue($validator->validate());
    }

    public function testUrlFailsForInvalidUrl(): void
    {
        $validator = Validator::make(['url' => 'not a url'], ['url' => 'url']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('url'));
    }

    public function testUrlPassesForEmptyValue(): void
    {
        $validator = Validator::make(['url' => ''], ['url' => 'url']);
        $this->assertTrue($validator->validate());
    }

    // ========================
    // Test: min rule
    // ========================

    public function testMinPassesForSufficientLength(): void
    {
        $validator = Validator::make(['name' => 'hello'], ['name' => 'min:3']);
        $this->assertTrue($validator->validate());
    }

    public function testMinFailsForInsufficientLength(): void
    {
        $validator = Validator::make(['name' => 'hi'], ['name' => 'min:5']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('name'));
    }

    public function testMinPassesForExactLength(): void
    {
        $validator = Validator::make(['name' => 'hello'], ['name' => 'min:5']);
        $this->assertTrue($validator->validate());
    }

    // ========================
    // Test: max rule
    // ========================

    public function testMaxPassesForShortString(): void
    {
        $validator = Validator::make(['name' => 'hi'], ['name' => 'max:10']);
        $this->assertTrue($validator->validate());
    }

    public function testMaxFailsForLongString(): void
    {
        $validator = Validator::make(['name' => 'hello world'], ['name' => 'max:5']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('name'));
    }

    public function testMaxPassesForExactLength(): void
    {
        $validator = Validator::make(['name' => 'hello'], ['name' => 'max:5']);
        $this->assertTrue($validator->validate());
    }

    // ========================
    // Test: minLength rule
    // ========================

    public function testMinLengthPassesForSufficientLength(): void
    {
        $validator = Validator::make(['name' => 'hello'], ['name' => 'minLength:3']);
        $this->assertTrue($validator->validate());
    }

    public function testMinLengthFailsForInsufficientLength(): void
    {
        $validator = Validator::make(['name' => 'hi'], ['name' => 'minLength:5']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('name'));
    }

    // ========================
    // Test: maxLength rule
    // ========================

    public function testMaxLengthPassesForShortString(): void
    {
        $validator = Validator::make(['name' => 'hi'], ['name' => 'maxLength:10']);
        $this->assertTrue($validator->validate());
    }

    public function testMaxLengthFailsForLongString(): void
    {
        $validator = Validator::make(['name' => 'hello world'], ['name' => 'maxLength:5']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('name'));
    }

    // ========================
    // Test: numeric rule
    // ========================

    public function testNumericPassesForNumericString(): void
    {
        $validator = Validator::make(['age' => '25'], ['age' => 'numeric']);
        $this->assertTrue($validator->validate());
    }

    public function testNumericFailsForNonNumericString(): void
    {
        $validator = Validator::make(['age' => 'twenty'], ['age' => 'numeric']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('age'));
    }

    // ========================
    // Test: integer rule
    // ========================

    public function testIntegerPassesForInteger(): void
    {
        $validator = Validator::make(['age' => 25], ['age' => 'integer']);
        $this->assertTrue($validator->validate());
    }

    public function testIntegerPassesForNumericString(): void
    {
        $validator = Validator::make(['age' => '25'], ['age' => 'integer']);
        $this->assertTrue($validator->validate());
    }

    public function testIntegerFailsForNonInteger(): void
    {
        $validator = Validator::make(['age' => '25.5'], ['age' => 'integer']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('age'));
    }

    // ========================
    // Test: boolean rule
    // ========================

    public function testBooleanPassesForTrue(): void
    {
        $validator = Validator::make(['active' => true], ['active' => 'boolean']);
        $this->assertTrue($validator->validate());
    }

    public function testBooleanPassesForFalse(): void
    {
        $validator = Validator::make(['active' => false], ['active' => 'boolean']);
        $this->assertTrue($validator->validate());
    }

    public function testBooleanPassesForOne(): void
    {
        $validator = Validator::make(['active' => '1'], ['active' => 'boolean']);
        $this->assertTrue($validator->validate());
    }

    public function testBooleanFailsForInvalidValue(): void
    {
        $validator = Validator::make(['active' => 'maybe'], ['active' => 'boolean']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('active'));
    }

    // ========================
    // Test: in rule
    // ========================

    public function testInPassesForValueInArray(): void
    {
        $validator = Validator::make(['color' => 'red'], ['color' => 'in:red,green,blue']);
        $this->assertTrue($validator->validate());
    }

    public function testInFailsForValueNotInArray(): void
    {
        $validator = Validator::make(['color' => 'yellow'], ['color' => 'in:red,green,blue']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('color'));
    }

    // ========================
    // Test: regex rule
    // ========================

    public function testRegexPassesForMatchingPattern(): void
    {
        $validator = Validator::make(['code' => 'ABC123'], ['code' => 'regex:/^[A-Z]{3}\\d{3}$/']);
        $this->assertTrue($validator->validate());
    }

    public function testRegexFailsForNonMatchingPattern(): void
    {
        $validator = Validator::make(['code' => 'abc123'], ['code' => 'regex:/^[A-Z]{3}\\d{3}$/']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('code'));
    }

    // ========================
    // Test: date rule
    // ========================

    public function testDatePassesForValidDate(): void
    {
        $validator = Validator::make(['birth' => '2024-01-15'], ['birth' => 'date:Y-m-d']);
        $this->assertTrue($validator->validate());
    }

    public function testDateFailsForInvalidDate(): void
    {
        $validator = Validator::make(['birth' => '2024-13-45'], ['birth' => 'date:Y-m-d']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('birth'));
    }

    // ========================
    // Test: array rule
    // ========================

    public function testArrayPassesForArrayValue(): void
    {
        $validator = Validator::make(['tags' => ['a', 'b']], ['tags' => 'array']);
        $this->assertTrue($validator->validate());
    }

    public function testArrayFailsForNonArrayValue(): void
    {
        $validator = Validator::make(['tags' => 'single'], ['tags' => 'array']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('tags'));
    }

    // ========================
    // Test: json rule
    // ========================

    public function testJsonPassesForValidJson(): void
    {
        $validator = Validator::make(['data' => '{"key":"value"}'], ['data' => 'json']);
        $this->assertTrue($validator->validate());
    }

    public function testJsonFailsForInvalidJson(): void
    {
        $validator = Validator::make(['data' => '{invalid}'], ['data' => 'json']);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('data'));
    }

    // ========================
    // Test: combined rules
    // ========================

    public function testCombinedRulesPassesWhenAllPass(): void
    {
        $validator = Validator::make([
            'email' => 'user@example.com',
            'name' => 'John',
            'age' => '25',
        ], [
            'email' => 'required|email',
            'name' => 'required|min:2|max:50',
            'age' => 'required|numeric',
        ]);
        $this->assertTrue($validator->validate());
    }

    public function testCombinedRulesFailsWhenOneFails(): void
    {
        $validator = Validator::make([
            'email' => 'not-an-email',
            'name' => 'John',
        ], [
            'email' => 'required|email',
            'name' => 'required|min:2',
        ]);
        $this->assertFalse($validator->validate());
        $this->assertTrue($validator->hasFieldErrors('email'));
    }

    // ========================
    // Test: error handling
    // ========================

    public function testFirstReturnsFirstErrorForField(): void
    {
        $validator = Validator::make(['email' => 'invalid'], ['email' => 'required|email']);
        $validator->validate();
        $this->assertNotNull($validator->first('email'));
    }

    public function testFirstReturnsNullForValidField(): void
    {
        $validator = Validator::make(['email' => 'user@example.com'], ['email' => 'email']);
        $validator->validate();
        $this->assertNull($validator->first('email'));
    }

    public function testAllReturnsAllErrors(): void
    {
        $validator = Validator::make([
            'email' => 'invalid',
            'name' => '',
        ], [
            'email' => 'required|email',
            'name' => 'required',
        ]);
        $validator->validate();
        $errors = $validator->all();
        $this->assertGreaterThan(0, count($errors));
    }

    public function testHasErrorsReturnsTrueWhenErrorsExist(): void
    {
        $validator = Validator::make(['email' => 'invalid'], ['email' => 'email']);
        $validator->validate();
        $this->assertTrue($validator->hasErrors());
    }

    public function testHasErrorsReturnsFalseWhenNoErrors(): void
    {
        $validator = Validator::make(['email' => 'user@example.com'], ['email' => 'email']);
        $validator->validate();
        $this->assertFalse($validator->hasErrors());
    }

    // ========================
    // Test: custom messages
    // ========================

    public function testCustomMessageIsUsed(): void
    {
        $validator = Validator::make(['email' => ''], [
            'email' => 'required',
        ], ['email.required' => 'Please enter your email.']);
        $validator->validate();
        $this->assertStringContainsString('Please enter your email.', $validator->first('email'));
    }

    // ========================
    // Test: fluent interface
    // ========================

    public function testFluentRuleMethod(): void
    {
        $validator = (new Validator())
            ->setData(['email' => 'user@example.com'])
            ->rule('email', 'email')
            ->validate();
        $this->assertTrue($validator);
    }

    public function testFluentRulesMethod(): void
    {
        $validator = (new Validator())
            ->setData(['email' => 'user@example.com', 'name' => 'John'])
            ->rules('email', 'required', 'email')
            ->rules('name', 'required', 'min:2')
            ->validate();
        $this->assertTrue($validator);
    }

    // ========================
    // Test: toJsonResponse
    // ========================

    public function testToJsonResponseReturnsCorrectStructure(): void
    {
        $validator = Validator::make(['email' => 'invalid'], ['email' => 'email']);
        $validator->validate();
        $response = $validator->toJsonResponse();
        $this->assertFalse($response['success']);
        $this->assertArrayHasKey('errors', $response);
        $this->assertArrayHasKey('email', $response['errors']);
    }

    // ========================
    // Test: matches static method
    // ========================

    public function testMatchesReturnsTrueForMatchingPattern(): void
    {
        $this->assertTrue(Validator::matches('hello', '/^hello$/'));
    }

    public function testMatchesReturnsFalseForNonMatchingPattern(): void
    {
        $this->assertFalse(Validator::matches('hello', '/^world$/'));
    }

    // ========================
    // Test: passes() and fails() aliases
    // ========================

    public function testPassesIsAliasForValidate(): void
    {
        $validator = Validator::make(['email' => 'user@example.com'], ['email' => 'email']);
        $this->assertTrue($validator->passes());
    }

    public function testFailsReturnsTrueWhenValidationFails(): void
    {
        $validator = Validator::make(['email' => 'invalid'], ['email' => 'email']);
        $this->assertTrue($validator->fails());
    }
}
