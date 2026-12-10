<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;

/**
 * The main-field path validation must answer the manifests it was written
 * for (ARCH-01 finding 4).
 *
 * FILE_PATH_PATTERN was a broken regex — an unescaped `/` inside the
 * character class terminated the pattern, so preg_match() warned and
 * returned false for EVERY input — and the pattern also demanded a leading
 * dot, which no honest main path carries. Every third-party manifest with
 * `main: index.php` — the shape the field exists for — would have been
 * refused with "contains invalid characters". The bundled demos carry no
 * main field, which is why the defect stayed latent.
 *
 * The traversal half of the contract is pinned next to it: `..` is refused
 * by the strpos guard before the pattern ever runs.
 */
final class ManifestValidatorMainPathTest extends TestCase
{
    public function testAMainPathOfIndexPhpIsValidates(): void
    {
        $result = ManifestValidator::validateExtensionManifest([
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'main' => 'index.php',
        ]);

        $this->assertTrue($result['valid'], 'errors: ' . implode(' | ', $result['errors']));
        $this->assertSame([], $result['errors']);
    }

    public function testATraversalMainPathIsRefused(): void
    {
        $result = ManifestValidator::validateExtensionManifest([
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'main' => '../evil.php',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertContains(
            'Field "main" must not contain directory traversal sequences ("..").',
            $result['errors']
        );
    }

    public function testAPathWithUnsafeCharactersIsRefused(): void
    {
        $result = ManifestValidator::validateExtensionManifest([
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'main' => 'bad name?.php',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertContains(
            'Field "main" contains invalid characters for a file path.',
            $result['errors']
        );
    }

    public function testIsValidFilePathAnswersTheDocumentedContract(): void
    {
        // The public helper had zero callers and a pattern that answered
        // false to everything — fixed together with the constant; the
        // contract is pinned so the fix cannot rot back.
        $this->assertTrue(ManifestValidator::isValidFilePath('index.php'));
        $this->assertTrue(ManifestValidator::isValidFilePath('sub/dir/file-name_v2.php'));
        $this->assertFalse(ManifestValidator::isValidFilePath('../evil.php'));
        $this->assertFalse(ManifestValidator::isValidFilePath('bad name.php'));
        $this->assertFalse(ManifestValidator::isValidFilePath(''));
    }
}