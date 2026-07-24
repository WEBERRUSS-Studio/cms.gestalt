<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Etag;
use PHPUnit\Framework\TestCase;

/**
 * ETag utility tests.
 *
 * Tests for ETag generation, validation, and 304 response flow.
 */
class EtagTest extends TestCase
{
    // ========================
    // ETag Generation
    // ========================

    public function testGenerateReturnsWeakEtagFormat(): void
    {
        $etag = Etag::generate(['key' => 'value']);

        $this->assertMatchesRegularExpression('/^w\/"[a-f0-9]{16}-\d+"$/', $etag);
    }

    public function testGenerateIsDeterministic(): void
    {
        $data = ['name' => 'test', 'count' => 42];

        $etag1 = Etag::generate($data);
        $etag2 = Etag::generate($data);

        $this->assertSame($etag1, $etag2);
    }

    public function testGenerateDiffersForDifferentData(): void
    {
        $etag1 = Etag::generate(['key' => 'value1']);
        $etag2 = Etag::generate(['key' => 'value2']);

        $this->assertNotSame($etag1, $etag2);
    }

    public function testGenerateHandlesStringData(): void
    {
        $etag = Etag::generate('simple string');

        $this->assertMatchesRegularExpression('/^w\/"[a-f0-9]{16}-\d+"$/', $etag);
    }

    public function testGenerateHandlesNumericData(): void
    {
        $etag = Etag::generate(12345);

        $this->assertMatchesRegularExpression('/^w\/"[a-f0-9]{16}-\d+"$/', $etag);
    }

    // ========================
    // ETag Validation
    // ========================

    public function testValidateExactMatch(): void
    {
        $serverEtag = 'w/"abc123-5"';

        $this->assertTrue(Etag::validate('w/"abc123-5"', $serverEtag));
        $this->assertTrue(Etag::validate('"abc123-5"', $serverEtag));
        $this->assertTrue(Etag::validate('abc123-5', $serverEtag));
    }

    public function testValidateNoMatch(): void
    {
        $serverEtag = 'w/"abc123-5"';

        $this->assertFalse(Etag::validate('w/"xyz789-5"', $serverEtag));
        $this->assertFalse(Etag::validate('xyz789-5', $serverEtag));
    }

    public function testValidateNullClientEtag(): void
    {
        $serverEtag = 'w/"abc123-5"';

        $this->assertFalse(Etag::validate(null, $serverEtag));
    }

    public function testValidateEmptyClientEtag(): void
    {
        $serverEtag = 'w/"abc123-5"';

        $this->assertFalse(Etag::validate('', $serverEtag));
    }

    public function testValidateWildcard(): void
    {
        $serverEtag = 'w/"abc123-5"';

        $this->assertTrue(Etag::validate('*', $serverEtag));
    }

    public function testValidateMultipleEtags(): void
    {
        $serverEtag = 'w/"abc123-5"';

        $this->assertTrue(Etag::validate('"abc123-5", "xyz789-5"', $serverEtag));
        $this->assertTrue(Etag::validate('"xyz789-5", "abc123-5"', $serverEtag));
        $this->assertFalse(Etag::validate('"xyz789-5", "def456-5"', $serverEtag));
    }

    // ========================
    // ETag Freshness Check
    // ========================

    public function testIsFreshReturnsTrueWhenClientHasCurrentVersion(): void
    {
        $data = ['key' => 'value'];
        $serverEtag = Etag::generate($data);

        // Simulate client having the current ETag
        $_SERVER['HTTP_IF_NONE_MATCH'] = $serverEtag;

        $this->assertTrue(Etag::isFresh($data));

        unset($_SERVER['HTTP_IF_NONE_MATCH']);
    }

    public function testIsFreshReturnsFalseWhenClientHasOldVersion(): void
    {
        $data = ['key' => 'value'];

        // Simulate client having a different ETag
        $_SERVER['HTTP_IF_NONE_MATCH'] = 'w/"old-etag-123"';

        $this->assertFalse(Etag::isFresh($data));

        unset($_SERVER['HTTP_IF_NONE_MATCH']);
    }

    public function testIsFreshReturnsFalseWhenNoClientEtag(): void
    {
        $data = ['key' => 'value'];

        // No If-None-Match header
        unset($_SERVER['HTTP_IF_NONE_MATCH']);

        $this->assertFalse(Etag::isFresh($data));
    }

    // ========================
    // Edge Cases
    // ========================

    public function testGenerateHandlesEmptyArray(): void
    {
        $etag = Etag::generate([]);

        $this->assertMatchesRegularExpression('/^w\/"[a-f0-9]{16}-\d+"$/', $etag);
    }

    public function testGenerateHandlesNestedArrays(): void
    {
        $data = [
            'level1' => [
                'level2' => [
                    'key' => 'value',
                ],
            ],
        ];

        $etag = Etag::generate($data);

        $this->assertMatchesRegularExpression('/^w\/"[a-f0-9]{16}-\d+"$/', $etag);
    }

    public function testGenerateHandlesSpecialCharacters(): void
    {
        $data = ['key' => 'value with "quotes" and special chars: <>&'];

        $etag = Etag::generate($data);

        $this->assertMatchesRegularExpression('/^w\/"[a-f0-9]{16}-\d+"$/', $etag);
    }

    public function testValidateHandlesWeakPrefixInClientEtag(): void
    {
        $serverEtag = 'w/"abc123-5"';

        $this->assertTrue(Etag::validate('W/"abc123-5"', $serverEtag));
        $this->assertTrue(Etag::validate('w/"abc123-5"', $serverEtag));
    }

    public function testValidateHandlesQuotedServerEtag(): void
    {
        $this->assertTrue(Etag::validate('abc123-5', '"w/abc123-5"'));
        $this->assertFalse(Etag::validate('xyz789-5', '"w/abc123-5"'));
    }
}
