<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\PathValidator;
use PHPUnit\Framework\TestCase;

/**
 * PathValidator-Tests.
 *
 * Testet alle statischen Methoden der PathValidator-Klasse:
 * validate, sanitize, validateFilename, validateDirectory, safeFilePath.
 */
class PathValidatorTest extends TestCase
{
    protected ?string $tempDir = null;
    protected ?string $subDir = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/gestalt-pv-test-' . uniqid();
        mkdir($this->tempDir, 0777, true);
        mkdir($this->tempDir . '/subdir', 0777, true);
        file_put_contents($this->tempDir . '/testfile.txt', 'test content');
        file_put_contents($this->tempDir . '/subdir/nested.txt', 'nested content');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    protected function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            // Symlinks to directories: remove the symlink itself, don't recurse
            if (is_link($path)) {
                @unlink($path);
                continue;
            }
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    // ========================
    // PathValidator::validate() — Safe Paths
    // ========================

    // These three work in the system temp dir, which is not an install root, so
    // they name it explicitly. Before the fail-closed change (audit finding 12)
    // they passed with no root at all — the validator accepted any path once the
    // pattern checks were done, which is the behaviour these calls used to lean on.

    public function testValidateExistingFile(): void
    {
        $result = PathValidator::validate($this->tempDir . '/testfile.txt', $this->tempDir);
        $this->assertTrue($result['valid']);
        $this->assertArrayHasKey('sanitizedPath', $result);
    }

    public function testValidateExistingDirectory(): void
    {
        $result = PathValidator::validate($this->tempDir . '/subdir', $this->tempDir);
        $this->assertTrue($result['valid']);
    }

    public function testValidateNonExistentFile(): void
    {
        $result = PathValidator::validate($this->tempDir . '/nonexistent.txt', $this->tempDir);
        // Should be valid if parent directory exists
        $this->assertTrue($result['valid']);
    }

    public function testValidateRelativePath(): void
    {
        // BASE_PATH is already defined by bootstrap.php — use it as-is.
        // The test verifies that relative paths are resolved against BASE_PATH.
        $result = PathValidator::validate('testfile.txt');
        $this->assertTrue($result['valid']);
    }

    public function testValidateAbsoluteOutsideAllowedRoot(): void
    {
        // PathValidator without init() allows any path that passes pattern checks
        // But with init() it checks against allowed roots
        PathValidator::init($this->tempDir);
        $result = PathValidator::validate('/etc/passwd');
        $this->assertFalse($result['valid']);
        $this->assertArrayHasKey('message', $result);
    }

    // ========================
    // PathValidator::validate() — Traversal Attacks
    // ========================

    public function testValidatePathTraversalBasic(): void
    {
        $result = PathValidator::validate('../../../etc/passwd');
        $this->assertFalse($result['valid']);
        $this->assertArrayHasKey('message', $result);
    }

    public function testValidatePathTraversalInSubdir(): void
    {
        $result = PathValidator::validate('subdir/../../../etc/passwd');
        $this->assertFalse($result['valid']);
    }

    public function testValidatePathTraversalEncoded(): void
    {
        $result = PathValidator::validate('subdir%2e%2e%2fetc/passwd');
        // %2e is a URL-encoded dot
        $this->assertFalse($result['valid']);
    }

    public function testValidatePathTraversalMixedCase(): void
    {
        $result = PathValidator::validate('..%2F..%2Fetc%2Fpasswd');
        $this->assertFalse($result['valid']);
    }

    // ========================
    // PathValidator::validate() — Null Bytes
    // ========================

    public function testValidateNullByteInPath(): void
    {
        $result = PathValidator::validate("test\x00.php");
        $this->assertFalse($result['valid']);
    }

    public function testValidateNullByteAtEnd(): void
    {
        $result = PathValidator::validate("test.php\x00");
        $this->assertFalse($result['valid']);
    }

    // ========================
    // PathValidator::validate() — Symlink Attacks
    // ========================

    public function testValidateSymlinkOutsideRoot(): void
    {
        // Create a symlink that points outside the allowed root
        $symlinkPath = $this->tempDir . '/symlink';
        if (function_exists('symlink')) {
            symlink('/etc', $symlinkPath);
            PathValidator::init($this->tempDir);
            $result = PathValidator::validate($symlinkPath);
            // Symlinks are resolved via realpath() — should fail if outside allowed root
            $this->assertFalse($result['valid']);
        } else {
            $this->markTestSkipped('symlink() not available');
        }
    }

    // ========================
    // PathValidator::validate() — Edge Cases
    // ========================

    public function testValidateEmptyPath(): void
    {
        $result = PathValidator::validate('');
        $this->assertFalse($result['valid']);
        $this->assertArrayHasKey('message', $result);
        $this->assertStringContainsString('empty', strtolower($result['message']));
    }

    public function testValidateJustDot(): void
    {
        $result = PathValidator::validate('.');
        $this->assertFalse($result['valid']);
    }

    public function testValidateDotDotDot(): void
    {
        $result = PathValidator::validate('...');
        $this->assertFalse($result['valid']);
    }

    public function testValidateValidFilename(): void
    {
        $result = PathValidator::validate('test.txt');
        $this->assertTrue($result['valid']);
    }

    public function testValidateValidRelativePath(): void
    {
        $result = PathValidator::validate('subdir/nested.txt');
        $this->assertTrue($result['valid']);
    }

    public function testValidateWithAllowedRootOverride(): void
    {
        PathValidator::init($this->tempDir);
        $result = PathValidator::validate('/tmp/somefile.txt', '/tmp');
        $this->assertTrue($result['valid']);
    }

    // ========================
    // PathValidator::sanitize()
    // ========================

    public function testSanitizeBasic(): void
    {
        $this->assertSame('test.txt', PathValidator::sanitize('test.txt'));
    }

    public function testSanitizePathTraversal(): void
    {
        $result = PathValidator::sanitize('../../../etc/passwd');
        $this->assertStringNotContainsString('..', $result);
    }

    public function testSanitizeNullBytes(): void
    {
        $result = PathValidator::sanitize("test\x00.php");
        $this->assertStringNotContainsString("\0", $result);
    }

    public function testSanitizeWindowsBackslashes(): void
    {
        $result = PathValidator::sanitize('path\\to\\file.txt');
        $this->assertStringNotContainsString('\\', $result);
    }

    public function testSanitizeCurrentDirReferences(): void
    {
        $result = PathValidator::sanitize('./test.txt');
        $this->assertStringNotContainsString('./', $result);
    }

    public function testSanitizeParentDirReferences(): void
    {
        $result = PathValidator::sanitize('../test.txt');
        $this->assertStringNotContainsString('..', $result);
    }

    public function testSanitizeMixedSlashes(): void
    {
        $result = PathValidator::sanitize('path/to\\file.txt');
        $this->assertStringNotContainsString('\\', $result);
    }

    public function testSanitizeEmptyString(): void
    {
        $this->assertSame('', PathValidator::sanitize(''));
    }

    public function testSanitizeSpecialCharacters(): void
    {
        $result = PathValidator::sanitize('test<>file.txt');
        $this->assertStringNotContainsString('<', $result);
        $this->assertStringNotContainsString('>', $result);
    }

    public function testSanitizeWhitespace(): void
    {
        $result = PathValidator::sanitize('  test.txt  ');
        $this->assertSame('test.txt', $result);
    }

    public function testSanitizeMultipleDots(): void
    {
        $result = PathValidator::sanitize('test...txt');
        $this->assertSame('test...txt', $result);
    }

    public function testSanitizeOnlySpecialChars(): void
    {
        $result = PathValidator::sanitize('!@#$%^&*()');
        $this->assertSame('', $result);
    }

    // ========================
    // PathValidator::validateFilename()
    // ========================

    public function testValidateFilenameBasic(): void
    {
        $result = PathValidator::validateFilename('test.txt');
        $this->assertTrue($result['valid']);
        $this->assertArrayHasKey('sanitizedFilename', $result);
    }

    public function testValidateFilenameWithHyphen(): void
    {
        $result = PathValidator::validateFilename('my-file.txt');
        $this->assertTrue($result['valid']);
    }

    public function testValidateFilenameWithUnderscore(): void
    {
        $result = PathValidator::validateFilename('my_file.txt');
        $this->assertTrue($result['valid']);
    }

    public function testValidateFilenameEmpty(): void
    {
        $result = PathValidator::validateFilename('');
        $this->assertFalse($result['valid']);
    }

    public function testValidateFilenameWithSlash(): void
    {
        $result = PathValidator::validateFilename('path/to/file.txt');
        $this->assertFalse($result['valid']);
    }

    public function testValidateFilenameWithBackslash(): void
    {
        $result = PathValidator::validateFilename('path\\to\\file.txt');
        $this->assertFalse($result['valid']);
    }

    public function testValidateFilenameHidden(): void
    {
        $result = PathValidator::validateFilename('.hidden');
        $this->assertFalse($result['valid']);
    }

    public function testValidateFilenameWithSpecialChars(): void
    {
        $result = PathValidator::validateFilename('test<file>.txt');
        $this->assertFalse($result['valid']);
    }

    public function testValidateFilenameWithSpace(): void
    {
        $result = PathValidator::validateFilename('test file.txt');
        $this->assertFalse($result['valid']);
    }

    public function testValidateFilenameWithDoubleExtension(): void
    {
        $result = PathValidator::validateFilename('test.tar.gz');
        $this->assertTrue($result['valid']);
    }

    public function testValidateFilenameLongPart(): void
    {
        // A filename part longer than 50 chars should fail
        $longPart = str_repeat('a', 51);
        $result = PathValidator::validateFilename('test.' . $longPart);
        $this->assertFalse($result['valid']);
    }

    public function testValidateFilenameValidDoubleExtension(): void
    {
        $result = PathValidator::validateFilename('test.txt');
        $this->assertTrue($result['valid']);
    }

    public function testValidateFilenameStripsPath(): void
    {
        $result = PathValidator::validateFilename('path/to/test.txt');
        $this->assertFalse($result['valid']);
    }

    // ========================
    // PathValidator::validateDirectory()
    // ========================

    public function testValidateDirectoryBasic(): void
    {
        $result = PathValidator::validateDirectory('subdir', $this->tempDir);
        $this->assertTrue($result['valid']);
    }

    public function testValidateDirectoryEmpty(): void
    {
        $result = PathValidator::validateDirectory('');
        $this->assertFalse($result['valid']);
    }

    public function testValidateDirectoryWithSpecialChars(): void
    {
        $result = PathValidator::validateDirectory('dir with spaces', $this->tempDir);
        $this->assertFalse($result['valid']);
    }

    public function testValidateDirectoryWithDot(): void
    {
        $result = PathValidator::validateDirectory('dir.with.dots', $this->tempDir);
        $this->assertFalse($result['valid']);
    }

    public function testValidateDirectoryValidSimpleName(): void
    {
        // validateDirectory requires the directory to actually exist on disk
        $existingDir = rtrim($this->tempDir, '\\/\\') . '/test_subdir';
        mkdir($existingDir, 0755, true);
        $result = PathValidator::validateDirectory(basename($existingDir), $this->tempDir);
        $this->assertTrue($result['valid']);
        rmdir($existingDir);
    }

    public function testValidateDirectoryNonExistent(): void
    {
        // Non-existent directory returns invalid even with valid name
        $result = PathValidator::validateDirectory('nonexistent_dir', $this->tempDir);
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('does not exist', $result['message']);
    }

    public function testValidateDirectoryWithAllowedRoot(): void
    {
        // Use tempDir itself which exists
        $result = PathValidator::validateDirectory(basename($this->tempDir), dirname($this->tempDir));
        $this->assertArrayHasKey('sanitizedPath', $result);
    }

    public function testValidateDirectoryOutsideRoot(): void
    {
        $result = PathValidator::validateDirectory('etc', '/var');
        $this->assertFalse($result['valid']);
    }

    // ========================
    // PathValidator::safeFilePath()
    // ========================

    public function testSafeFilePathBasic(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir, 'test.txt');
        $this->assertTrue($result['valid']);
        $this->assertArrayHasKey('path', $result);
        $this->assertStringContainsString('test.txt', $result['path']);
    }

    public function testSafeFilePathInvalidBaseDir(): void
    {
        $result = PathValidator::safeFilePath('/nonexistent', 'test.txt');
        $this->assertFalse($result['valid']);
    }

    public function testSafeFilePathInvalidFilename(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir, '../etc/passwd');
        $this->assertFalse($result['valid']);
    }

    public function testSafeFilePathHiddenFile(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir, '.hidden');
        $this->assertFalse($result['valid']);
    }

    public function testSafeFilePathSpecialChars(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir, 'test<file>.txt');
        $this->assertFalse($result['valid']);
    }

    public function testSafeFilePathValidNewFile(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir, 'newfile.txt');
        $this->assertTrue($result['valid']);
        $this->assertArrayHasKey('path', $result);
    }

    public function testSafeFilePathSymlinkOutside(): void
    {
        // Create a symlink inside the temp dir pointing outside
        $symlinkDir = $this->tempDir . '/link_dir';
        if (function_exists('symlink')) {
            symlink('/etc', $symlinkDir);
            $result = PathValidator::safeFilePath($symlinkDir, 'test.txt');
            $this->assertFalse($result['valid']);
        } else {
            $this->markTestSkipped('symlink() not available');
        }
    }

    public function testSafeFilePathNullByteInFilename(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir, "test\x00.txt");
        $this->assertFalse($result['valid']);
    }

    public function testSafeFilePathPathTraversalInFilename(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir, '../etc/passwd');
        $this->assertFalse($result['valid']);
    }

    public function testSafeFilePathValidNestedDirectory(): void
    {
        $result = PathValidator::safeFilePath($this->tempDir . '/subdir', 'nested.txt');
        $this->assertTrue($result['valid']);
        $this->assertStringContainsString('subdir', $result['path']);
        $this->assertStringContainsString('nested.txt', $result['path']);
    }

    // ========================
    // PathValidator::init() — Allowed Roots
    // ========================

    public function testInitWithDefaultRoots(): void
    {
        // init() with no roots uses BASE_PATH and UPLOADS_DIR
        // This should not throw
        PathValidator::init([]);
        $result = PathValidator::validate('test.txt');
        // With empty init, pattern checks still apply
        $this->assertIsArray($result);
    }

    public function testInitWithNonExistentDir(): void
    {
        PathValidator::init(['/nonexistent/directory']);
        // Should not throw: an unresolvable root simply yields no root.

        // What "no root" means since db1ce10 — and it is not "everything is
        // allowed". isInAllowedRoots() refuses when there is no root, and
        // validate() still has its own BASE_PATH confinement branch for callers
        // that pass no explicit $allowedRoot, so a path inside the install stays
        // valid while a path outside it is refused. Before the fix the empty
        // root list meant the opposite: any path that passed the pattern checks
        // was valid, /etc/passwd included.
        $inside = PathValidator::validate('core/version.php');
        $this->assertIsArray($inside);
        $this->assertTrue(
            $inside['valid'],
            'no resolvable root set must not invalidate the install itself — validate() confines to BASE_PATH'
        );

        $outside = PathValidator::validate('/etc/passwd');
        $this->assertFalse(
            $outside['valid'],
            'a configured-but-unresolvable root set must still refuse a path outside the install'
        );
    }

    public function testInitWithMultipleRoots(): void
    {
        PathValidator::init([$this->tempDir, sys_get_temp_dir()]);
        $result = PathValidator::validate(sys_get_temp_dir() . '/test.txt');
        // Should be valid since /tmp is in allowed roots
        $this->assertTrue($result['valid']);
    }

    // ========================
    // PathValidator::safeSubdirPath()
    // ========================

    public function testSafeSubdirPathResolvesInsideSubdir(): void
    {
        mkdir($this->tempDir . '/case-studies');
        file_put_contents($this->tempDir . '/case-studies/a.png', 'x');

        $result = PathValidator::safeSubdirPath($this->tempDir, 'case-studies', 'a.png');
        $this->assertTrue($result['valid']);
        $this->assertStringContainsString('case-studies' . DIRECTORY_SEPARATOR . 'a.png', $result['path']);
    }

    public function testSafeSubdirPathEmptySubdirEqualsBase(): void
    {
        file_put_contents($this->tempDir . '/a.txt', 'x');

        $result = PathValidator::safeSubdirPath($this->tempDir, '', 'a.txt');
        $this->assertTrue($result['valid'], 'the base directory itself must stay valid (subdir omitted)');
    }

    public function testSafeSubdirPathRejectsTraversal(): void
    {
        mkdir($this->tempDir . '/sub');
        file_put_contents($this->tempDir . '/a.txt', 'x');

        $result = PathValidator::safeSubdirPath($this->tempDir, '../', 'a.txt');
        $this->assertFalse($result['valid']);
    }

    public function testSafeSubdirPathRejectsFilenameWithSlash(): void
    {
        mkdir($this->tempDir . '/sub');

        $result = PathValidator::safeSubdirPath($this->tempDir, 'sub', 'no/slash.png');
        $this->assertFalse($result['valid']);
    }

    public function testSafeSubdirPathRejectsNonexistentSubdir(): void
    {
        $result = PathValidator::safeSubdirPath($this->tempDir, 'does-not-exist', 'a.png');
        $this->assertFalse($result['valid']);
    }

    // ========================
    // PathValidator::isInsideRoot()
    // ========================

    /**
     * A bare prefix test (strpos($path, $root) === 0) also accepts a SIBLING
     * directory whose name merely starts with the root name. With root
     * <tmp>/uploads the path <tmp>/uploads-backup passes it, and the four
     * api/files endpoints that used that test could then delete, rename or
     * create a directory outside uploads (security audit 2026-11-28, finding 3).
     */
    public function testIsInsideRootRejectsSiblingDirectorySharingTheRootName(): void
    {
        $root = $this->tempDir . '/uploads';
        mkdir($root . '/fotos', 0777, true);
        mkdir($root . '-backup/fotos', 0777, true);

        $this->assertFalse(
            PathValidator::isInsideRoot((string) realpath($root . '-backup'), (string) realpath($root)),
            'a sibling of uploads is not inside uploads'
        );
        $this->assertFalse(
            PathValidator::isInsideRoot((string) realpath($root . '-backup/fotos'), (string) realpath($root)),
            'a directory below such a sibling is not inside uploads either'
        );
    }

    public function testIsInsideRootAcceptsTheRootItselfAndItsChildren(): void
    {
        $root = $this->tempDir . '/uploads';
        mkdir($root . '/fotos', 0777, true);

        $this->assertTrue(PathValidator::isInsideRoot((string) realpath($root), (string) realpath($root)));
        $this->assertTrue(PathValidator::isInsideRoot((string) realpath($root . '/fotos'), (string) realpath($root)));
    }

    public function testIsInsideRootComparesResolvedPathsOnly(): void
    {
        // The caller resolves first (realpath) — the helper never re-resolves,
        // so a symlink pointing outside the root stays outside.
        $root = $this->tempDir . '/uploads';
        $outside = $this->tempDir . '/outside';
        mkdir($root, 0777, true);
        mkdir($outside, 0777, true);

        $this->assertFalse(PathValidator::isInsideRoot($root . '/../outside', $root));
    }

    public function testIsInsideRootRejectsAnEmptyRoot(): void
    {
        // realpath() returns false when the root does not exist — a fresh
        // install has no uploads/ at all. A caller that casts that to string
        // would otherwise let EVERY path count as inside.
        $this->assertFalse(PathValidator::isInsideRoot('/var/www/uploads/x', ''));
        $this->assertFalse(PathValidator::isInsideRoot('', '/var/www/uploads'));
    }

    // ========================
    // PathValidator::validate() — the root set must never default to "everything"
    // ========================

    /**
     * Clear the static root registry.
     *
     * The validator holds its roots in static state, so one test calling init()
     * leaves them set for every later test in the process — which is how
     * testValidateAbsoluteOutsideAllowedRoot could pass while the default stayed
     * open: it tested the configured case, and nothing tested the unconfigured one.
     */
    private function resetRoots(): void
    {
        $class = new \ReflectionClass(PathValidator::class);

        $roots = $class->getProperty('allowedRoots');
        $roots->setValue(null, []);

        // Both, or the registry reads as "configured, and deliberately empty"
        // instead of "never configured" — a different state with a different answer.
        if ($class->hasProperty('initialized')) {
            $class->getProperty('initialized')->setValue(null, false);
        }
    }

    public function testAnAbsolutePathOutsideTheInstallIsRefusedWithoutInit(): void
    {
        $this->resetRoots();

        $result = PathValidator::validate('/etc/passwd');

        $this->assertFalse(
            $result['valid'],
            'a validator nobody configured must deny a path outside the install, not allow it'
        );
    }

    public function testAnUnconfiguredValidatorStillConfinesPathsToTheInstall(): void
    {
        $this->resetRoots();

        // Relative to BASE_PATH — the normal call shape in the app.
        $this->assertTrue(PathValidator::validate('core/version.php')['valid']);
        $this->assertFalse(PathValidator::validate('/etc/passwd')['valid']);
    }

    public function testAPathOutsideTheInstallMustNameItsRootExplicitly(): void
    {
        $this->resetRoots();

        $outside = PathValidator::validate($this->tempDir . '/testfile.txt');
        $this->assertFalse(
            $outside['valid'],
            'the system temp dir is not an install root — a caller working there has to say so'
        );

        $explicit = PathValidator::validate($this->tempDir . '/testfile.txt', $this->tempDir);
        $this->assertTrue($explicit['valid']);
    }
}
