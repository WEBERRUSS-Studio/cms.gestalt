<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\QueryParser;
use PHPUnit\Framework\TestCase;

/**
 * QueryParser-Tests.
 *
 * Testet das Parsen von Query-Strings in strukturierte Filter.
 */
class QueryParserTest extends TestCase
{
    // ========================
    // Empty/Malformed Input
    // ========================

    public function testEmptyString(): void
    {
        $result = QueryParser::parse('');
        $this->assertSame(['filters' => [], 'term' => ''], $result);
    }

    public function testWhitespaceOnly(): void
    {
        $result = QueryParser::parse('   ');
        $this->assertSame(['filters' => [], 'term' => ''], $result);
    }

    public function testMalformedQueryReturnsEmpty(): void
    {
        $result = QueryParser::parse('&&&');
        $this->assertSame(['filters' => [], 'term' => ''], $result);
    }

    // ========================
    // Simple Search Term
    // ========================

    public function testSimpleSearchTerm(): void
    {
        $result = QueryParser::parse('hello world');
        $this->assertSame(['filters' => [], 'term' => 'hello world'], $result);
    }

    public function testSingleWordSearchTerm(): void
    {
        $result = QueryParser::parse('test');
        $this->assertSame(['filters' => [], 'term' => 'test'], $result);
    }

    // ========================
    // Equals Operator
    // ========================

    public function testEqualsOperator(): void
    {
        $result = QueryParser::parse('status=published');
        $this->assertCount(1, $result['filters']);
        $this->assertSame('status', $result['filters'][0]['field']);
        $this->assertSame('=', $result['filters'][0]['operator']);
        $this->assertSame('published', $result['filters'][0]['value']);
    }

    public function testEqualsWithNumericValue(): void
    {
        $result = QueryParser::parse('count=42');
        $this->assertSame(42, $result['filters'][0]['value']);
    }

    public function testEqualsWithBooleanValue(): void
    {
        $result = QueryParser::parse('active=true');
        $this->assertTrue($result['filters'][0]['value']);
    }

    // ========================
    // Not Equals Operator
    // ========================

    public function testNotEqualsOperator(): void
    {
        $result = QueryParser::parse('status!=draft');
        $this->assertCount(1, $result['filters']);
        $this->assertSame('!=', $result['filters'][0]['operator']);
        $this->assertSame('draft', $result['filters'][0]['value']);
    }

    // ========================
    // Comparison Operators
    // ========================

    public function testGreaterThanOperator(): void
    {
        $result = QueryParser::parse('date>2024-01-01');
        $this->assertSame('>', $result['filters'][0]['operator']);
    }

    public function testLessThanOperator(): void
    {
        $result = QueryParser::parse('date<2024-12-31');
        $this->assertSame('<', $result['filters'][0]['operator']);
    }

    public function testGreaterThanOrEqualOperator(): void
    {
        $result = QueryParser::parse('price>=10.50');
        $this->assertSame('>=', $result['filters'][0]['operator']);
        $this->assertSame(10.50, $result['filters'][0]['value']);
    }

    public function testLessThanOrEqualOperator(): void
    {
        $result = QueryParser::parse('price<=100');
        $this->assertSame('<=', $result['filters'][0]['operator']);
    }

    // ========================
    // In/Not In Operators
    // ========================

    public function testInOperator(): void
    {
        $result = QueryParser::parse('tags.in=news,updates');
        $this->assertCount(1, $result['filters']);
        $this->assertSame('tags', $result['filters'][0]['field']);
        $this->assertSame('in', $result['filters'][0]['operator']);
        $this->assertSame(['news', 'updates'], $result['filters'][0]['value']);
    }

    public function testNotInOperator(): void
    {
        $result = QueryParser::parse('tags.not_in=archived');
        $this->assertSame('not_in', $result['filters'][0]['operator']);
        // Single value returns string, comma-separated returns array
        $this->assertSame('archived', $result['filters'][0]['value']);
    }

    // ========================
    // Contains Operator
    // ========================

    public function testContainsOperator(): void
    {
        $result = QueryParser::parse('title.contains=hello');
        $this->assertSame('contains', $result['filters'][0]['operator']);
        $this->assertSame('hello', $result['filters'][0]['value']);
    }

    // ========================
    // Combined Filters
    // ========================

    public function testCombinedFilters(): void
    {
        $result = QueryParser::parse('status=published&date>2024-01-01');
        $this->assertCount(2, $result['filters']);
        $this->assertSame('status', $result['filters'][0]['field']);
        $this->assertSame('date', $result['filters'][1]['field']);
    }

    public function testMultipleInOperators(): void
    {
        $result = QueryParser::parse('tags.in=news,updates&category.in=tech,science');
        $this->assertCount(2, $result['filters']);
        $this->assertSame('in', $result['filters'][0]['operator']);
        $this->assertSame('in', $result['filters'][1]['operator']);
    }

    // ========================
    // Quoted Values
    // ========================

    public function testQuotedValue(): void
    {
        $result = QueryParser::parse('title="hello world"');
        $this->assertSame('hello world', $result['filters'][0]['value']);
    }

    public function testQuotedValueWithAmpersand(): void
    {
        $result = QueryParser::parse('title="hello&world"&status=published');
        $this->assertCount(2, $result['filters']);
        $this->assertSame('hello&world', $result['filters'][0]['value']);
    }

    // ========================
    // Field Sanitization
    // ========================

    public function testFieldSanitization(): void
    {
        $result = QueryParser::parse('invalid field=value');
        $this->assertSame('invalidfield', $result['filters'][0]['field']);
    }

    public function testFieldSanitizationWithSpecialChars(): void
    {
        $result = QueryParser::parse('field-name=value');
        $this->assertSame('field-name', $result['filters'][0]['field']);
    }

    // ========================
    // Null/None Values
    // ========================

    public function testNullValue(): void
    {
        $result = QueryParser::parse('field=null');
        $this->assertNull($result['filters'][0]['value']);
    }

    public function testNoneValue(): void
    {
        $result = QueryParser::parse('field=none');
        $this->assertNull($result['filters'][0]['value']);
    }

    // ========================
    // Case Handling
    // ========================

    public function testFieldNamesAreLowercased(): void
    {
        $result = QueryParser::parse('Status=published');
        $this->assertSame('status', $result['filters'][0]['field']);
    }

    public function testBooleanCaseInsensitive(): void
    {
        $result = QueryParser::parse('active=TRUE');
        $this->assertTrue($result['filters'][0]['value']);

        $result = QueryParser::parse('active=False');
        $this->assertFalse($result['filters'][0]['value']);
    }

    // ========================
    // Edge Cases
    // ========================

    public function testEmptyValue(): void
    {
        $result = QueryParser::parse('field=');
        $this->assertSame('', $result['filters'][0]['value']);
    }

    public function testNumericFieldAndValue(): void
    {
        $result = QueryParser::parse('count>10');
        $this->assertSame(10, $result['filters'][0]['value']);
    }

    public function testDecimalValue(): void
    {
        $result = QueryParser::parse('price>9.99');
        $this->assertSame(9.99, $result['filters'][0]['value']);
    }

    public function testMultipleInValues(): void
    {
        $result = QueryParser::parse('tags.in=a,b,c,d,e');
        $this->assertSame(['a', 'b', 'c', 'd', 'e'], $result['filters'][0]['value']);
    }
}
