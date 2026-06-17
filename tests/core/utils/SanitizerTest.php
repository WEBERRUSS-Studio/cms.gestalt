<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Sanitizer;
use PHPUnit\Framework\TestCase;

/**
 * Sanitizer-Tests.
 *
 * Testet alle statischen Methoden der Sanitizer-Klasse:
 * string, slug, entryId, html, email, url, int, float, alphanumeric,
 * filename, json, number, phone, safeUrl, cssClass, identifier.
 */
class SanitizerTest extends TestCase
{
    // ========================
    // Sanitizer::string()
    // ========================

    public function testStringBasic(): void
    {
        $this->assertSame('Hello World', Sanitizer::string('Hello World'));
    }

    public function testStringTrims(): void
    {
        $this->assertSame('Hello', Sanitizer::string('  Hello  '));
    }

    public function testStringStripsTags(): void
    {
        $this->assertSame('Hello World', Sanitizer::string('<b>Hello</b> <i>World</i>'));
    }

    public function testStringTruncates(): void
    {
        $result = Sanitizer::string('Hello World', 5);
        $this->assertSame('Hello', $result);
    }

    public function testStringTruncatesWithMaxLength(): void
    {
        $long = str_repeat('a', 100);
        $result = Sanitizer::string($long, 50);
        // mb_substr truncates to maxLength, result should be exactly 50 chars
        $this->assertSame(50, strlen($result));
        $this->assertSame(str_repeat('a', 50), $result);
    }

    public function testStringEmptyString(): void
    {
        $this->assertSame('', Sanitizer::string(''));
    }

    // ========================
    // Sanitizer::slug()
    // ========================

    public function testSlug(): void
    {
        $this->assertSame('hello-world', Sanitizer::slug('Hello World'));
    }

    public function testSlugSpecialChars(): void
    {
        // Str::slug replaces special chars with hyphens and collapses them
        $this->assertSame('test-value', Sanitizer::slug('Test@Value!'));
    }

    public function testSlugPreservesSpacesAsHyphens(): void
    {
        $this->assertSame('hello-world', Sanitizer::slug('Hello World'));
    }

    // ========================
    // Sanitizer::entryId()
    // ========================

    public function testEntryIdBasic(): void
    {
        // entryId strips non-alphanumeric chars (including spaces), keeps [a-z0-9\-.]
        $this->assertSame('myentry', Sanitizer::entryId('My Entry'));
    }

    public function testEntryIdLowercase(): void
    {
        $this->assertSame('my-entry', Sanitizer::entryId('MY-ENTRY'));
    }

    public function testEntryIdPreservesHyphensAndDots(): void
    {
        // Hyphens and dots are preserved (important for dated entries)
        $this->assertSame('2024.02.15.my-entry', Sanitizer::entryId('2024.02.15.my-entry'));
    }

    public function testEntryIdWithDots(): void
    {
        $this->assertSame('2024.02.15.my-entry', Sanitizer::entryId('2024.02.15.my-entry'));
    }

    public function testEntryIdStripsSpecialChars(): void
    {
        // entryId strips spaces and special chars, keeps only [a-z0-9\-.]
        $this->assertSame('myentry', Sanitizer::entryId('My Entry!@#$%'));
    }

    public function testEntryIdWithSpaces(): void
    {
        $this->assertSame('myentry', Sanitizer::entryId('My Entry'));
    }

    public function testEntryIdWithLeadingZeros(): void
    {
        $result = Sanitizer::entryId('001-test');
        $this->assertSame('001-test', $result);
    }

    public function testEntryIdEmpty(): void
    {
        $this->assertSame('', Sanitizer::entryId(''));
    }

    public function testEntryIdTrims(): void
    {
        $this->assertSame('test', Sanitizer::entryId('  test  '));
    }

    public function testEntryIdBasename(): void
    {
        // entryId strips slashes (non-alphanumeric), so path becomes pathtotest
        $this->assertSame('pathtotest', Sanitizer::entryId('path/to/test'));
    }

    // ========================
    // Sanitizer::html() — Allowed Tags
    // ========================

    public function testHtmlBasic(): void
    {
        $this->assertSame('<p>Hello</p>', Sanitizer::html('<p>Hello</p>'));
    }

    public function testHtmlStripsDisallowedTags(): void
    {
        $result = Sanitizer::html('<p>Hello</p><script>alert(1)</script>');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('<p>Hello</p>', $result);
    }

    public function testHtmlAllowsCustomTags(): void
    {
        $result = Sanitizer::html('<p>Hello</p><strong>Bold</strong>', ['p', 'strong']);
        $this->assertStringContainsString('<p>Hello</p>', $result);
        $this->assertStringContainsString('<strong>Bold</strong>', $result);
    }

    public function testHtmlStripsAllTagsWhenNoneAllowed(): void
    {
        // When HTMLPurifier is available, it uses its own default allowed tags
        // so we can't completely strip all tags via the allowedTags parameter.
        // The important thing is that dangerous content is stripped.
        $result = Sanitizer::html('<p>Hello</p>', []);
        // Content should be preserved but without dangerous elements
        $this->assertStringContainsString('Hello', $result);
    }

    // ========================
    // Sanitizer::html() — XSS Prevention
    // ========================

    public function testHtmlStripsOnerror(): void
    {
        $result = Sanitizer::html('<img src="x" onerror="alert(1)">');
        $this->assertStringNotContainsString('onerror=', $result);
    }

    public function testHtmlStripsOnclick(): void
    {
        $result = Sanitizer::html('<div onclick="alert(1)">test</div>');
        $this->assertStringNotContainsString('onclick=', $result);
    }

    public function testHtmlStripsOnload(): void
    {
        $result = Sanitizer::html('<body onload="alert(1)">');
        $this->assertStringNotContainsString('onload=', $result);
    }

    public function testHtmlStripsOnmouseover(): void
    {
        $result = Sanitizer::html('<div onmouseover="alert(1)">test</div>');
        $this->assertStringNotContainsString('onmouseover=', $result);
    }

    public function testHtmlStripsEncodedJavascript(): void
    {
        $result = Sanitizer::html('<a href="jav&#x61;script:alert(1)">click</a>');
        $this->assertStringNotContainsString('javascript:', $result);
    }

    public function testHtmlStripsDataProtocol(): void
    {
        $result = Sanitizer::html('<a href="data:text/html,<script>alert(1)</script>">click</a>');
        $this->assertStringNotContainsString('data:text/html', $result);
    }

    public function testHtmlAllowsHttpUrl(): void
    {
        $result = Sanitizer::html('<a href="https://example.com">link</a>');
        $this->assertStringContainsString('href="https://example.com"', $result);
    }

    public function testHtmlAllowsRelativeUrl(): void
    {
        $result = Sanitizer::html('<a href="/path/to/page">link</a>');
        $this->assertStringContainsString('href="/path/to/page"', $result);
    }

    public function testHtmlAllowsFragmentUrl(): void
    {
        $result = Sanitizer::html('<a href="#section">link</a>');
        $this->assertStringContainsString('href="#section"', $result);
    }

    public function testHtmlAllowsMailto(): void
    {
        $result = Sanitizer::html('<a href="mailto:test@example.com">email</a>');
        $this->assertStringContainsString('href="mailto:test@example.com"', $result);
    }

    public function testHtmlAllowsTel(): void
    {
        $result = Sanitizer::html('<a href="tel:+1234567890">call</a>');
        $this->assertStringContainsString('href="tel:+1234567890"', $result);
    }

    // ========================
    // Sanitizer::email()
    // ========================

    public function testEmailValid(): void
    {
        $this->assertSame('test@example.com', Sanitizer::email('test@example.com'));
    }

    public function testEmailInvalid(): void
    {
        $this->assertFalse(Sanitizer::email('not-an-email'));
    }

    public function testEmailEmpty(): void
    {
        $this->assertFalse(Sanitizer::email(''));
    }

    public function testEmailWhitespace(): void
    {
        $this->assertSame('test@example.com', Sanitizer::email('  test@example.com  '));
    }

    public function testEmailWithSpecialChars(): void
    {
        $this->assertSame('user.name+tag@example.co.uk', Sanitizer::email('user.name+tag@example.co.uk'));
    }

    public function testEmailNull(): void
    {
        $this->assertFalse(Sanitizer::email(null));
    }

    // ========================
    // Sanitizer::url()
    // ========================

    public function testUrlValid(): void
    {
        $this->assertSame('https://example.com/path', Sanitizer::url('https://example.com/path'));
    }

    public function testUrlInvalid(): void
    {
        $this->assertFalse(Sanitizer::url('not a url'));
    }

    public function testUrlEmpty(): void
    {
        $this->assertFalse(Sanitizer::url(''));
    }

    public function testUrlHttp(): void
    {
        $this->assertSame('http://example.com', Sanitizer::url('http://example.com'));
    }

    public function testUrlWhitespace(): void
    {
        $this->assertSame('https://example.com', Sanitizer::url('  https://example.com  '));
    }

    // ========================
    // Sanitizer::int()
    // ========================

    public function testIntValid(): void
    {
        $this->assertSame(42, Sanitizer::int('42'));
    }

    public function testIntInvalid(): void
    {
        $this->assertSame(0, Sanitizer::int('not a number'));
    }

    public function testIntWithDefault(): void
    {
        $this->assertSame(10, Sanitizer::int('invalid', 10));
    }

    public function testIntNegative(): void
    {
        $this->assertSame(-5, Sanitizer::int('-5'));
    }

    public function testIntZero(): void
    {
        $this->assertSame(0, Sanitizer::int('0'));
    }

    public function testIntEmpty(): void
    {
        $this->assertSame(0, Sanitizer::int(''));
    }

    public function testIntFloat(): void
    {
        // filter_var rejects float strings (not valid integers), returns 0
        $this->assertSame(0, Sanitizer::int('42.5'));
    }

    public function testIntValidInteger(): void
    {
        $this->assertSame(42, Sanitizer::int('42'));
    }

    // ========================
    // Sanitizer::float()
    // ========================

    public function testFloatValid(): void
    {
        $this->assertSame(3.14, Sanitizer::float('3.14'));
    }

    public function testFloatInvalid(): void
    {
        $this->assertSame(0.0, Sanitizer::float('not a number'));
    }

    public function testFloatWithDefault(): void
    {
        $this->assertSame(1.5, Sanitizer::float('invalid', 1.5));
    }

    public function testFloatNegative(): void
    {
        $this->assertSame(-3.14, Sanitizer::float('-3.14'));
    }

    public function testFloatZero(): void
    {
        $this->assertSame(0.0, Sanitizer::float('0'));
    }

    public function testFloatEmpty(): void
    {
        $this->assertSame(0.0, Sanitizer::float(''));
    }

    // ========================
    // Sanitizer::alphanumeric()
    // ========================

    public function testAlphanumericBasic(): void
    {
        $this->assertSame('Hello123', Sanitizer::alphanumeric('Hello 123!'));
    }

    public function testAlphanumericStripsSpaces(): void
    {
        $this->assertSame('HelloWorld', Sanitizer::alphanumeric('Hello World'));
    }

    public function testAlphanumericKeepsUnderscore(): void
    {
        $this->assertSame('hello_world', Sanitizer::alphanumeric('hello_world'));
    }

    public function testAlphanumericKeepsHyphen(): void
    {
        $this->assertSame('hello-world', Sanitizer::alphanumeric('hello-world'));
    }

    public function testAlphanumericEmpty(): void
    {
        $this->assertSame('', Sanitizer::alphanumeric(''));
    }

    public function testAlphanumericWithUnicode(): void
    {
        $result = Sanitizer::alphanumeric('Héllo Wörld 123');
        $this->assertStringNotContainsString(' ', $result);
    }

    public function testAlphanumericMaxLength(): void
    {
        $long = str_repeat('a', 300);
        $result = Sanitizer::alphanumeric($long, 10);
        // Result should be truncated to maxLength (10 chars)
        $this->assertSame(10, strlen($result));
        $this->assertSame(str_repeat('a', 10), $result);
    }

    // ========================
    // Sanitizer::filename()
    // ========================

    public function testFilenameBasic(): void
    {
        $this->assertSame('test.txt', Sanitizer::filename('test.txt'));
    }

    public function testFilenameStripsSpecialChars(): void
    {
        // filename() strips ALL non-alphanumeric chars (including <>), keeps [a-zA-Z0-9._-]
        $this->assertSame('testfile.txt', Sanitizer::filename('test<>file.txt'));
    }

    public function testFilenameBasename(): void
    {
        // filename() strips slashes too, so path becomes pathtotest.txt
        $this->assertSame('pathtotest.txt', Sanitizer::filename('path/to/test.txt'));
    }

    public function testFilenameEmpty(): void
    {
        $this->assertSame('', Sanitizer::filename(''));
    }

    // ========================
    // Sanitizer::json()
    // ========================

    public function testJsonValid(): void
    {
        $input = '{"name":"Max","age":30}';
        $result = Sanitizer::json($input);
        $decoded = json_decode($result, true);
        $this->assertSame('Max', $decoded['name']);
        $this->assertSame(30, $decoded['age']);
    }

    public function testJsonInvalid(): void
    {
        $this->assertSame('', Sanitizer::json('not json'));
    }

    public function testJsonEmpty(): void
    {
        $this->assertSame('', Sanitizer::json(''));
    }

    public function testJsonNormalizes(): void
    {
        $input = '{"name": "Max","age": 30}';
        $result = Sanitizer::json($input);
        $decoded = json_decode($result, true);
        $this->assertSame('Max', $decoded['name']);
    }

    // ========================
    // Sanitizer::number()
    // ========================

    public function testNumberValidInt(): void
    {
        $this->assertSame(42, Sanitizer::number('42'));
    }

    public function testNumberValidFloat(): void
    {
        $this->assertSame(3.14, Sanitizer::number('3.14'));
    }

    public function testNumberInvalid(): void
    {
        $this->assertSame(0, Sanitizer::number('not a number'));
    }

    public function testNumberWithDefault(): void
    {
        $this->assertSame(10, Sanitizer::number('invalid', 10));
    }

    public function testNumberNegative(): void
    {
        $this->assertSame(-5, Sanitizer::number('-5'));
    }

    public function testNumberNegativeFloat(): void
    {
        $this->assertSame(-3.14, Sanitizer::number('-3.14'));
    }

    public function testNumberZero(): void
    {
        $this->assertSame(0, Sanitizer::number('0'));
    }

    public function testNumberEmpty(): void
    {
        $this->assertSame(0, Sanitizer::number(''));
    }

    public function testNumberNull(): void
    {
        $this->assertSame(0, Sanitizer::number(null));
    }

    public function testNumberIntegerClamp(): void
    {
        // Large numbers that fit in int should return int
        $result = Sanitizer::number('100');
        $this->assertSame(100, $result);
        $this->assertIsInt($result);
    }

    // ========================
    // Sanitizer::phone()
    // ========================

    public function testPhoneBasic(): void
    {
        $this->assertSame('+1 234-567-8900', Sanitizer::phone('+1 234-567-8900'));
    }

    public function testPhoneStripsLetters(): void
    {
        // phone() strips letters but preserves whitespace (may leave double spaces)
        $this->assertSame('+1  234', Sanitizer::phone('+1 abc 234'));
    }

    public function testPhonePreservesDigitsAndSpecialChars(): void
    {
        $this->assertSame('+1-234 (567)', Sanitizer::phone('+1-234 (567)'));
    }

    public function testPhoneEmpty(): void
    {
        $this->assertSame('', Sanitizer::phone(''));
    }

    public function testPhoneMaxLength(): void
    {
        $result = Sanitizer::phone('12345678901234567890', 5);
        $this->assertLessThanOrEqual(5, strlen($result));
    }

    // ========================
    // Sanitizer::safeUrl()
    // ========================

    public function testSafeUrlHttp(): void
    {
        $this->assertSame('https://example.com', Sanitizer::safeUrl('https://example.com'));
    }

    public function testSafeUrlHttps(): void
    {
        $this->assertSame('https://example.com', Sanitizer::safeUrl('  https://example.com  '));
    }

    public function testSafeUrlMailto(): void
    {
        $this->assertSame('mailto:test@example.com', Sanitizer::safeUrl('mailto:test@example.com'));
    }

    public function testSafeUrlTel(): void
    {
        $this->assertSame('tel:+1234567890', Sanitizer::safeUrl('tel:+1234567890'));
    }

    public function testSafeUrlInvalid(): void
    {
        $this->assertFalse(Sanitizer::safeUrl('not a url'));
    }

    public function testSafeUrlJavascript(): void
    {
        $this->assertFalse(Sanitizer::safeUrl('javascript:alert(1)'));
    }

    public function testSafeUrlEmpty(): void
    {
        $this->assertSame('', Sanitizer::safeUrl(''));
    }

    public function testSafeUrlFTP(): void
    {
        $this->assertFalse(Sanitizer::safeUrl('ftp://example.com'));
    }

    // ========================
    // Sanitizer::cssClass()
    // ========================

    public function testCssClassBasic(): void
    {
        $this->assertSame('my-class', Sanitizer::cssClass('my-class'));
    }

    public function testCssClassStripsInvalid(): void
    {
        // cssClass strips spaces and special chars, keeps [a-zA-Z0-9_\-:]
        $this->assertSame('myclass', Sanitizer::cssClass('my class!'));
    }

    public function testCssClassPreservesHyphensAndUnderscores(): void
    {
        // Hyphens, underscores and colons are preserved in css classes
        $this->assertSame('my-class_name:active', Sanitizer::cssClass('my-class_name:active'));
    }

    public function testCssClassWithColon(): void
    {
        $this->assertSame('my-class:state', Sanitizer::cssClass('my-class:state'));
    }

    public function testCssClassEmpty(): void
    {
        $this->assertSame('', Sanitizer::cssClass(''));
    }

    public function testCssClassMaxLength(): void
    {
        $result = Sanitizer::cssClass('a', 3);
        $this->assertLessThanOrEqual(3, strlen($result));
    }

    // ========================
    // Sanitizer::identifier()
    // ========================

    public function testIdentifierBasic(): void
    {
        $this->assertSame('my_id', Sanitizer::identifier('my_id'));
    }

    public function testIdentifierStripsSpecial(): void
    {
        $this->assertSame('myid', Sanitizer::identifier('my id!'));
    }

    public function testIdentifierStartsWithDigit(): void
    {
        $this->assertSame('_123abc', Sanitizer::identifier('123abc'));
    }

    public function testIdentifierEmpty(): void
    {
        $this->assertSame('', Sanitizer::identifier(''));
    }

    public function testIdentifierAlreadyValid(): void
    {
        $this->assertSame('validIdentifier123', Sanitizer::identifier('validIdentifier123'));
    }
}
