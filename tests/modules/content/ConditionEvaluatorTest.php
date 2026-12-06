<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\ConditionEvaluator;
use PHPUnit\Framework\TestCase;

/**
 * ConditionEvaluator-Tests.
 *
 * Testet alle Operatoren (===, !==, >, <, >=, <=, in, not_in),
 * AND/OR Logik, Typ-Kohärenz und Randfälle.
 */
class ConditionEvaluatorTest extends TestCase
{
    // ========================
    // Equality Operators
    // ========================

    public function testStrictEqualityTrue(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('status === "published"', ['status' => 'published'])
        );
    }

    public function testStrictEqualityFalse(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate('status === "draft"', ['status' => 'published'])
        );
    }

    public function testStrictEqualityTypeSensitive(): void
    {
        // String "1" should not equal integer 1
        $this->assertFalse(
            ConditionEvaluator::evaluate('count === 1', ['count' => '1'])
        );
    }

    public function testStrictInequalityTrue(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('status !== "draft"', ['status' => 'published'])
        );
    }

    public function testStrictInequalityFalse(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate('status !== "published"', ['status' => 'published'])
        );
    }

    // ========================
    // Comparison Operators
    // ========================

    public function testGreaterThanOrNumeric(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('count > 5', ['count' => 10])
        );
        $this->assertFalse(
            ConditionEvaluator::evaluate('count > 5', ['count' => 3])
        );
    }

    public function testLessThanOrNumeric(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('count < 5', ['count' => 3])
        );
        $this->assertFalse(
            ConditionEvaluator::evaluate('count < 5', ['count' => 10])
        );
    }

    public function testGreaterThanOrEqual(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('count >= 5', ['count' => 5])
        );
        $this->assertTrue(
            ConditionEvaluator::evaluate('count >= 5', ['count' => 10])
        );
        $this->assertFalse(
            ConditionEvaluator::evaluate('count >= 5', ['count' => 3])
        );
    }

    public function testLessThanOrEqual(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('count <= 5', ['count' => 5])
        );
        $this->assertTrue(
            ConditionEvaluator::evaluate('count <= 5', ['count' => 3])
        );
        $this->assertFalse(
            ConditionEvaluator::evaluate('count <= 5', ['count' => 10])
        );
    }

    // ========================
    // Boolean Values
    // ========================

    public function testBooleanTrue(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('is_event === true', ['is_event' => true])
        );
    }

    public function testBooleanFalse(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate('is_event === true', ['is_event' => false])
        );
    }

    public function testBooleanFalseCondition(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('is_event === false', ['is_event' => false])
        );
    }

    // ========================
    // String Values
    // ========================

    public function testQuotedStringSingle(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('type === \'virtual\'', ['type' => 'virtual'])
        );
    }

    public function testQuotedStringDouble(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('type === "virtual"', ['type' => 'virtual'])
        );
    }

    public function testStringComparisonWithSpaces(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('type !== "virtual"', ['type' => 'in-person'])
        );
    }

    // ========================
    // Null Values
    // ========================

    public function testNullValue(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('optional === null', ['optional' => null])
        );
    }

    public function testNullFieldMissing(): void
    {
        // Missing field should be null-like
        $this->assertFalse(
            ConditionEvaluator::evaluate('missing === "value"', ['other' => 'data'])
        );
    }

    // ========================
    // IN Operator
    // ========================

    public function testInOperator(): void
    {
        // The 'in' operator expects an array value
        $this->assertTrue(
            ConditionEvaluator::evaluate('status in ["published", "draft"]', ['status' => 'draft'])
        );
        $this->assertFalse(
            ConditionEvaluator::evaluate('status in ["published"]', ['status' => 'draft'])
        );
    }

    public function testNotInOperator(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('status not_in ["draft", "archived"]', ['status' => 'published'])
        );
        $this->assertFalse(
            ConditionEvaluator::evaluate('status not_in ["draft", "archived"]', ['status' => 'draft'])
        );
    }

    // ========================
    // AND Logic
    // ========================

    public function testAndAllTrue(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate(
                ['and' => ['is_event === true', 'type !== "virtual"']],
                ['is_event' => true, 'type' => 'physical']
            )
        );
    }

    public function testAndOneFalse(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate(
                ['and' => ['is_event === true', 'type !== "virtual"']],
                ['is_event' => true, 'type' => 'virtual']
            )
        );
    }

    public function testAndEmptyArray(): void
    {
        // Empty AND should return true (vacuous truth)
        $this->assertTrue(
            ConditionEvaluator::evaluate(['and' => []], [])
        );
    }

    // ========================
    // OR Logic
    // ========================

    public function testOrOneTrue(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate(
                ['or' => ['is_event === true', 'type !== "virtual"']],
                ['is_event' => false, 'type' => 'physical']
            )
        );
    }

    public function testOrAllFalse(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate(
                ['or' => ['is_event === true', 'priority > 5']],
                ['is_event' => false, 'priority' => 3]
            )
        );
    }

    public function testOrAllTrue(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate(
                ['or' => ['is_event === true', 'priority > 5']],
                ['is_event' => true, 'priority' => 10]
            )
        );
    }

    // ========================
    // Nested Conditions
    // ========================

    public function testNestedAndOr(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate(
                [
                    'and' => [
                        ['or' => ['is_event === true', 'priority > 5']],
                        'type !== "virtual"',
                    ],
                ],
                ['is_event' => true, 'priority' => 3, 'type' => 'physical']
            )
        );
    }

    public function testNestedOrAnd(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate(
                [
                    'or' => [
                        ['and' => ['is_event === true', 'type === "physical"']],
                        'priority > 10',
                    ],
                ],
                ['is_event' => true, 'type' => 'physical', 'priority' => 3]
            )
        );
    }

    // ========================
    // Edge Cases
    // ========================

    public function testMissingFieldInCondition(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate('missing === "value"', ['other' => 'data'])
        );
    }

    public function testInvalidExpressionReturnsFalse(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate('this is not valid syntax', [])
        );
    }

    public function testEmptyStringExpression(): void
    {
        $this->assertFalse(
            ConditionEvaluator::evaluate('', [])
        );
    }

    public function testNumericValueInExpression(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('count > 0', ['count' => 5])
        );
    }

    public function testNegativeNumberComparison(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('value > -5', ['value' => -3])
        );
    }

    public function testFloatComparison(): void
    {
        $this->assertTrue(
            ConditionEvaluator::evaluate('price > 9.99', ['price' => 12.50])
        );
    }

    // ========================
    // Supported Operators
    // ========================

    public function testSupportedOperators(): void
    {
        $ops = ConditionEvaluator::supportedOperators();
        $this->assertArrayHasKey('===', $ops);
        $this->assertArrayHasKey('!==', $ops);
        $this->assertArrayHasKey('>', $ops);
        $this->assertArrayHasKey('<', $ops);
        $this->assertArrayHasKey('>=', $ops);
        $this->assertArrayHasKey('<=', $ops);
        $this->assertArrayHasKey('in', $ops);
        $this->assertArrayHasKey('not_in', $ops);
    }

    // ========================
    // Blueprint Integration
    // ========================

    public function testBlueprintStoresCondition(): void
    {
        $bp = new \gestalt\Blueprint([
            'fields' => [
                'end_date' => [
                    'type' => 'date',
                    'if'   => ['is_event' => ['===' => true]],
                ],
            ],
        ]);

        // The condition should be stored
        $condition = $bp->fieldCondition('end_date');
        $this->assertNotNull($condition);
    }

    public function testBlueprintVisibleWithoutCondition(): void
    {
        $bp = new \gestalt\Blueprint([
            'fields' => [
                'title' => ['type' => 'text'],
            ],
        ]);

        $this->assertTrue($bp->isVisible('title', ['any' => 'data']));
    }

    public function testBlueprintVisibleWithCondition(): void
    {
        $bp = new \gestalt\Blueprint([
            'fields' => [
                'end_date' => [
                    'type' => 'date',
                    'if'   => 'is_event === true',
                ],
            ],
        ]);

        $this->assertTrue($bp->isVisible('end_date', ['is_event' => true]));
        $this->assertFalse($bp->isVisible('end_date', ['is_event' => false]));
    }
}
