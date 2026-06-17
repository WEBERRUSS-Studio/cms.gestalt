<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * Tests for input validation helper functions.
 */
class ValidationTest extends TestCase
{
    /**
     * Test validateEntryId with valid inputs.
     */
    public function testValidateEntryIdWithValidInputs(): void
    {
        $this->assertEquals('about', validateEntryId('about'));
        $this->assertEquals('contact-us', validateEntryId('contact-us'));
        $this->assertEquals('2024-01-15.my-entry', validateEntryId('2024-01-15.my-entry'));
        $this->assertEquals('2024-01-15_my-entry', validateEntryId('2024-01-15_my-entry'));
        $this->assertEquals('my-entry', validateEntryId('my-entry'));
        $this->assertNull(validateEntryId('MY-ENTRY')); // Uppercase not allowed
        $this->assertEquals('my-entry.en', validateEntryId('my-entry.en'));
    }

    /**
     * Test validateEntryId with invalid inputs.
     */
    public function testValidateEntryIdWithInvalidInputs(): void
    {
        $this->assertNull(validateEntryId(''));
        $this->assertNull(validateEntryId('   '));
        $this->assertNull(validateEntryId('../config.php'));
        $this->assertNull(validateEntryId('../../etc/passwd'));
        $this->assertNull(validateEntryId('path/to/file'));
        $this->assertNull(validateEntryId('file\\path'));
        $this->assertNull(validateEntryId('UPPERCASE'));
        $this->assertNull(validateEntryId('has spaces'));
        $this->assertNull(validateEntryId('has@symbol'));
        $this->assertNull(validateEntryId('has#hash'));
        $this->assertNull(validateEntryId(str_repeat('a', 201))); // Too long
    }

    /**
     * Test validateFilename with valid inputs.
     */
    public function testValidateFilenameWithValidInputs(): void
    {
        $this->assertEquals('image.jpg', validateFilename('image.jpg'));
        $this->assertEquals('document.pdf', validateFilename('document.pdf'));
        $this->assertEquals('file-name.png', validateFilename('file-name.png'));
        $this->assertEquals('file_name.png', validateFilename('file_name.png'));
        $this->assertEquals('ARCHIVE.ZIP', validateFilename('ARCHIVE.ZIP'));
    }

    /**
     * Test validateFilename with invalid inputs.
     */
    public function testValidateFilenameWithInvalidInputs(): void
    {
        $this->assertNull(validateFilename(''));
        $this->assertNull(validateFilename('   '));
        $this->assertNull(validateFilename('../config.php'));
        $this->assertNull(validateFilename('../../etc/passwd'));
        $this->assertNull(validateFilename('path/to/file'));
        $this->assertNull(validateFilename('file\\path'));
        $this->assertNull(validateFilename('file name.jpg')); // Spaces not allowed
        $this->assertNull(validateFilename('file@name.jpg')); // Special chars not allowed
        $this->assertNull(validateFilename('file#name.jpg')); // Special chars not allowed
    }
}
