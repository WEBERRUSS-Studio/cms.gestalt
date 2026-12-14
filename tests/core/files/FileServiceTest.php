<?php

declare(strict_types=1);

namespace gestalt\tests\core\files;

use PHPUnit\Framework\TestCase;

/**
 * The uploads lifecycle operations that api/files/*.php used to carry inline
 * (PILLAR-07 subtask 2, file-lifecycle wave).
 *
 * The endpoints keep their paths, auth checks and CSRF validation untouched —
 * everything after the request gates (containment, existence checks, the
 * filesystem operations, the file-lifecycle hook dispatches and the response
 * shaping) lives here, so the operations are testable against a scratch root
 * instead of the installation's uploads/.
 *
 * Behaviour pins these tests reproduce from the endpoints verbatim:
 * - the exact status/message/data shapes the endpoints answered before the
 *   move (the panel renders them; tests/e2e/specs/40-files.spec.js and
 *   45-file-picker.spec.js stay the end-to-end proof, unmodified);
 * - containment compares whole path segments (PathValidator::isInsideRoot,
 *   security audit 2026-11-28 finding 3 — UploadsPathContainmentTest keeps
 *   the endpoints and this service on the same helper);
 * - the throw-on-invalid-path behaviour of delete.php/rename.php (their
 *   endpoints catch — or deliberately do not catch — \Exception exactly as
 *   before the move).
 *
 * store() is pinned here on its validation refusals only: move_uploaded_file()
 * cannot succeed outside a real upload request, so its success path stays the
 * e2e spec's pin (the C19/C22 source-shape tripwires follow the move and hold
 * the sanitizer-before-move ordering inside this service).
 */
final class FileServiceTest extends TestCase
{
    private string $instanceDir = '';
    private string $root = '';

    protected function setUp(): void
    {
        // The hook payloads build File objects, and File's constructor validates
        // its directory against UPLOADS_DIR whenever that resolves
        // (core/files/file.php) — so the scratch root lives INSIDE the real
        // uploads directory, runtime-generated like every other fixture
        // (decisions 0014/0016) and removed with the test. Escape targets stay
        // in the system temp dir, outside both roots.
        if (!is_dir(UPLOADS_DIR)) {
            mkdir(UPLOADS_DIR, 0755, true);
        }
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-fileservice-' . uniqid();
        $this->root = UPLOADS_DIR . '/.fileservice-' . uniqid();
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->instanceDir);
        $this->removeDir($this->root);
    }

    // ── list() ──────────────────────────────────────────────────────────────

    public function testListAnswersAnEmptyListing(): void
    {
        $result = \gestalt\FileService::list($this->root, '', '');

        $this->assertSame(200, $result['status']);
        $this->assertTrue($result['body']['success']);
        $this->assertSame([], $result['body']['data']['files']);
        $this->assertSame([], $result['body']['data']['folders']);
        $this->assertSame(0, $result['body']['data']['count']);
        $this->assertSame('/', $result['body']['data']['directory']);
        $this->assertSame('', $result['body']['data']['search']);
    }

    public function testListSeparatesFoldersFilesAndClassifiesTypes(): void
    {
        mkdir($this->root . '/studio', 0777, true);
        file_put_contents($this->root . '/photo.jpg', str_repeat('x', 512));
        file_put_contents($this->root . '/notes.txt', 'hello');
        file_put_contents($this->root . '/.htaccess', 'deny');
        file_put_contents($this->root . '/avatar_thumb.jpg', 'thumb');

        $result = \gestalt\FileService::list($this->root, '', '');
        $data = $result['body']['data'];

        $this->assertSame(['studio'], array_column($data['folders'], 'name'));
        $this->assertArrayHasKey('modifiedHuman', $data['folders'][0]);

        $names = array_column($data['files'], 'filename');
        // Dotfiles and generated thumbnails stay out of the listing.
        $this->assertEqualsCanonicalizing(['photo.jpg', 'notes.txt'], $names);

        $byName = array_column($data['files'], null, 'filename');
        $this->assertSame('image', $byName['photo.jpg']['type']);
        $this->assertTrue($byName['photo.jpg']['isImage']);
        $this->assertSame(512, $byName['photo.jpg']['size']);
        $this->assertSame('/uploads/photo.jpg', $byName['photo.jpg']['url']);
        $this->assertArrayHasKey('thumbnailUrl', $byName['photo.jpg']);
        $this->assertFalse($byName['photo.jpg']['hasThumbnail']);
        $this->assertSame('document', $byName['notes.txt']['type']);
        $this->assertFalse($byName['notes.txt']['isImage']);
        $this->assertSame(2, $data['count']);
    }

    public function testListSearchFilterAppliesToFoldersAndFiles(): void
    {
        mkdir($this->root . '/studio', 0777, true);
        file_put_contents($this->root . '/studio-shot.jpg', 'x');
        file_put_contents($this->root . '/other.txt', 'x');

        $data = \gestalt\FileService::list($this->root, '', 'studio')['body']['data'];

        $this->assertSame(['studio'], array_column($data['folders'], 'name'));
        $this->assertSame(['studio-shot.jpg'], array_column($data['files'], 'filename'));
    }

    public function testListRefusesADirectoryShapeItDoesNotAccept(): void
    {
        $result = \gestalt\FileService::list($this->root, '../outside', '');

        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid directory name', $result['body']['message']);
    }

    public function testListAnswers404ForAMissingDirectory(): void
    {
        $result = \gestalt\FileService::list($this->root, 'nope', '');

        $this->assertSame(404, $result['status']);
        $this->assertSame('Directory not found', $result['body']['message']);
    }

    public function testListRefusesASymlinkThatEscapesTheRoot(): void
    {
        mkdir($this->instanceDir . '/outside', 0777, true);
        symlink($this->instanceDir . '/outside', $this->root . '/escape');

        $result = \gestalt\FileService::list($this->root, 'escape', '');

        $this->assertSame(403, $result['status']);
        $this->assertSame('Access denied', $result['body']['message']);
    }

    // ── delete() ────────────────────────────────────────────────────────────

    public function testDeleteRemovesTheFile(): void
    {
        file_put_contents($this->root . '/a.txt', 'x');

        $result = \gestalt\FileService::delete($this->root, '', 'a.txt');

        $this->assertSame(200, $result['status']);
        $this->assertSame('file deleted successfully.', $result['body']['message']);
        $this->assertFileDoesNotExist($this->root . '/a.txt');
    }

    public function testDeleteRemovesAFileInsideASubdirectory(): void
    {
        mkdir($this->root . '/studio', 0777, true);
        file_put_contents($this->root . '/studio/a.txt', 'x');

        $result = \gestalt\FileService::delete($this->root, 'studio', 'a.txt');

        $this->assertSame(200, $result['status']);
        $this->assertFileDoesNotExist($this->root . '/studio/a.txt');
    }

    public function testDeleteAnswers404ForAMissingFile(): void
    {
        $result = \gestalt\FileService::delete($this->root, '', 'ghost.txt');

        $this->assertSame(404, $result['status']);
        $this->assertSame('file not found.', $result['body']['message']);
    }

    public function testDeleteThrowsOnAPathValidatorRefusal(): void
    {
        // delete.php had no try/catch around these throws before the move and
        // still has none after it — the service keeps the same contract.
        $this->expectException(\Exception::class);
        \gestalt\FileService::delete($this->root, '', '../escape.txt');
    }

    public function testDeleteThrowsOnAEscapingSubdirectory(): void
    {
        $this->expectException(\Exception::class);
        \gestalt\FileService::delete($this->root, '../outside', 'a.txt');
    }

    // ── makeFolder() ────────────────────────────────────────────────────────

    public function testMakeFolderCreatesTheFolder(): void
    {
        $result = \gestalt\FileService::makeFolder($this->root, '', 'studio');

        $this->assertSame(200, $result['status']);
        $this->assertSame('folder created successfully.', $result['body']['message']);
        $this->assertSame(
            ['name' => 'studio', 'path' => 'studio'],
            $result['body']['data']
        );
        $this->assertIsDir($this->root . '/studio');
    }

    public function testMakeFolderCreatesInsideAnExistingSubdirectory(): void
    {
        mkdir($this->root . '/studio', 0777, true);

        $result = \gestalt\FileService::makeFolder($this->root, 'studio', '2026');

        $this->assertSame(200, $result['status']);
        $this->assertSame('studio/2026', $result['body']['data']['path']);
    }

    public function testMakeFolderRefusesEmptyAndInvalidNames(): void
    {
        $empty = \gestalt\FileService::makeFolder($this->root, '', '');
        $this->assertSame(400, $empty['status']);
        $this->assertSame('Folder name is required.', $empty['body']['message']);

        $invalid = \gestalt\FileService::makeFolder($this->root, '', 'bad name!');
        $this->assertSame(400, $invalid['status']);
        $this->assertSame(
            'Invalid folder name. Use only letters, numbers, hyphens, and underscores.',
            $invalid['body']['message']
        );
    }

    public function testMakeFolderRefusesAnInvalidParentShape(): void
    {
        $result = \gestalt\FileService::makeFolder($this->root, '../outside', 'x');

        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid parent directory.', $result['body']['message']);
    }

    public function testMakeFolderAnswers404ForAMissingParent(): void
    {
        $result = \gestalt\FileService::makeFolder($this->root, 'nope', 'x');

        $this->assertSame(404, $result['status']);
        $this->assertSame('parent directory not found.', $result['body']['message']);
    }

    public function testMakeFolderAnswers409ForAnExistingName(): void
    {
        mkdir($this->root . '/studio', 0777, true);

        $result = \gestalt\FileService::makeFolder($this->root, '', 'studio');

        $this->assertSame(409, $result['status']);
        $this->assertSame('a file or folder with that name already exists.', $result['body']['message']);
    }

    public function testMakeFolderRefusesASymlinkedParentThatEscapesTheRoot(): void
    {
        mkdir($this->instanceDir . '/outside', 0777, true);
        symlink($this->instanceDir . '/outside', $this->root . '/escape');

        $result = \gestalt\FileService::makeFolder($this->root, 'escape', 'x');

        $this->assertSame(403, $result['status']);
        $this->assertSame('access denied.', $result['body']['message']);
    }

    // ── rename() ────────────────────────────────────────────────────────────

    public function testRenameMovesTheFile(): void
    {
        file_put_contents($this->root . '/old.txt', 'x');

        $result = \gestalt\FileService::rename($this->root, '', 'old.txt', 'new.txt');

        $this->assertSame(200, $result['status']);
        $this->assertSame('file renamed successfully.', $result['body']['message']);
        $this->assertSame(
            ['oldName' => 'old.txt', 'newName' => 'new.txt'],
            $result['body']['data']
        );
        $this->assertFileExists($this->root . '/new.txt');
        $this->assertFileDoesNotExist($this->root . '/old.txt');
    }

    public function testRenameAnswers404ForAMissingSource(): void
    {
        $result = \gestalt\FileService::rename($this->root, '', 'ghost.txt', 'new.txt');

        $this->assertSame(404, $result['status']);
        $this->assertSame('file not found.', $result['body']['message']);
    }

    public function testRenameAnswers409ForAnExistingTarget(): void
    {
        file_put_contents($this->root . '/old.txt', 'x');
        file_put_contents($this->root . '/new.txt', 'y');

        $result = \gestalt\FileService::rename($this->root, '', 'old.txt', 'new.txt');

        $this->assertSame(409, $result['status']);
        $this->assertSame('A file with that name already exists.', $result['body']['message']);
        $this->assertSame(['name' => 'filename already in use.'], $result['body']['errors']);
    }

    public function testRenameThrowsOnAPathValidatorRefusal(): void
    {
        // rename.php catches \Exception and answers 500 with the DEBUG-aware
        // message — the service throws the same exception with the same message.
        $this->expectException(\Exception::class);
        \gestalt\FileService::rename($this->root, '', 'ok.txt', '../escape.txt');
    }

    // ── renameFolder() ──────────────────────────────────────────────────────

    public function testRenameFolderRenamesTheFolder(): void
    {
        mkdir($this->root . '/studio', 0777, true);

        $result = \gestalt\FileService::renameFolder($this->root, 'studio', 'atelier');

        $this->assertSame(200, $result['status']);
        $this->assertSame('folder renamed successfully.', $result['body']['message']);
        $this->assertSame(
            ['oldPath' => 'studio', 'newPath' => 'atelier', 'name' => 'atelier'],
            $result['body']['data']
        );
        $this->assertIsDir($this->root . '/atelier');
    }

    public function testRenameFolderRefusesEmptyAndInvalidInput(): void
    {
        $emptyPath = \gestalt\FileService::renameFolder($this->root, '', 'x');
        $this->assertSame(400, $emptyPath['status']);
        $this->assertSame('Folder path is required.', $emptyPath['body']['message']);

        $emptyName = \gestalt\FileService::renameFolder($this->root, 'studio', '');
        $this->assertSame(400, $emptyName['status']);
        $this->assertSame('New name is required.', $emptyName['body']['message']);

        $invalidPath = \gestalt\FileService::renameFolder($this->root, '../outside', 'x');
        $this->assertSame(400, $invalidPath['status']);
        $this->assertSame('Invalid folder path.', $invalidPath['body']['message']);

        $invalidName = \gestalt\FileService::renameFolder($this->root, 'studio', 'bad name!');
        $this->assertSame(400, $invalidName['status']);
        $this->assertSame(
            'Invalid folder name. Use only letters, numbers, hyphens, and underscores.',
            $invalidName['body']['message']
        );
    }

    public function testRenameFolderAnswers403ForAMissingSource(): void
    {
        // folder-rename.php resolves the source before the existence check, so a
        // path that does not resolve at all answers 403 — the move keeps that order.
        $result = \gestalt\FileService::renameFolder($this->root, 'ghost', 'x');

        $this->assertSame(403, $result['status']);
        $this->assertSame('access denied.', $result['body']['message']);
    }

    public function testRenameFolderAnswers404WhenThePathIsAFile(): void
    {
        // The folder-path regex admits no dots, so the not-a-directory case is a
        // file WITHOUT an extension — the one shape that passes the regex, resolves
        // inside the root, and then fails the is_dir check.
        file_put_contents($this->root . '/note', 'x');

        $result = \gestalt\FileService::renameFolder($this->root, 'note', 'x');

        $this->assertSame(404, $result['status']);
        $this->assertSame('folder not found.', $result['body']['message']);
    }

    public function testRenameFolderAnswers409ForAnExistingTarget(): void
    {
        mkdir($this->root . '/studio', 0777, true);
        mkdir($this->root . '/atelier', 0777, true);

        $result = \gestalt\FileService::renameFolder($this->root, 'studio', 'atelier');

        $this->assertSame(409, $result['status']);
        $this->assertSame('a file or folder with that name already exists.', $result['body']['message']);
    }

    public function testRenameFolderRefusesASymlinkThatEscapesTheRoot(): void
    {
        mkdir($this->instanceDir . '/outside', 0777, true);
        symlink($this->instanceDir . '/outside', $this->root . '/escape');

        $result = \gestalt\FileService::renameFolder($this->root, 'escape', 'x');

        $this->assertSame(403, $result['status']);
        $this->assertSame('access denied.', $result['body']['message']);
    }

    // ── deleteFolder() ──────────────────────────────────────────────────────

    public function testDeleteFolderRemovesAnEmptyFolder(): void
    {
        mkdir($this->root . '/studio', 0777, true);

        $result = \gestalt\FileService::deleteFolder($this->root, 'studio', false);

        $this->assertSame(200, $result['status']);
        $this->assertSame('folder deleted successfully.', $result['body']['message']);
        $this->assertSame(['path' => 'studio'], $result['body']['data']);
        $this->assertFileDoesNotExist($this->root . '/studio');
    }

    public function testDeleteFolderRefusesANonEmptyFolderWithoutRecursive(): void
    {
        mkdir($this->root . '/studio', 0777, true);
        file_put_contents($this->root . '/studio/a.txt', 'x');

        $result = \gestalt\FileService::deleteFolder($this->root, 'studio', false);

        $this->assertSame(400, $result['status']);
        $this->assertSame(
            'folder is not empty. delete contents first or use recursive delete.',
            $result['body']['message']
        );
    }

    public function testDeleteFolderRecursiveRemovesTheWholeTree(): void
    {
        mkdir($this->root . '/studio/deep', 0777, true);
        file_put_contents($this->root . '/studio/a.txt', 'x');
        file_put_contents($this->root . '/studio/deep/b.txt', 'y');

        $result = \gestalt\FileService::deleteFolder($this->root, 'studio', true);

        $this->assertSame(200, $result['status']);
        $this->assertFileDoesNotExist($this->root . '/studio');
    }

    public function testDeleteFolderRefusesInvalidInput(): void
    {
        $empty = \gestalt\FileService::deleteFolder($this->root, '', false);
        $this->assertSame(400, $empty['status']);
        $this->assertSame('Folder path is required.', $empty['body']['message']);

        $invalid = \gestalt\FileService::deleteFolder($this->root, '../outside', false);
        $this->assertSame(400, $invalid['status']);
        $this->assertSame('Invalid folder path.', $invalid['body']['message']);
    }

    public function testDeleteFolderAnswers403ForAMissingFolder(): void
    {
        // folder-delete.php resolves the target before the existence check, so a
        // path that does not resolve at all answers 403 — the move keeps that order.
        $result = \gestalt\FileService::deleteFolder($this->root, 'ghost', false);

        $this->assertSame(403, $result['status']);
        $this->assertSame('Access denied.', $result['body']['message']);
    }

    public function testDeleteFolderAnswers404WhenThePathIsAFile(): void
    {
        // As in the rename test: no dots may appear in a folder path, so the
        // not-a-directory case is an extension-less file.
        file_put_contents($this->root . '/note', 'x');

        $result = \gestalt\FileService::deleteFolder($this->root, 'note', false);

        $this->assertSame(404, $result['status']);
        $this->assertSame('folder not found.', $result['body']['message']);
    }

    public function testDeleteFolderRefusesASymlinkThatEscapesTheRoot(): void
    {
        mkdir($this->instanceDir . '/outside', 0777, true);
        symlink($this->instanceDir . '/outside', $this->root . '/escape');

        $result = \gestalt\FileService::deleteFolder($this->root, 'escape', true);

        $this->assertSame(403, $result['status']);
        $this->assertSame('Access denied.', $result['body']['message']);
        // The tree outside uploads survives the refusal.
        $this->assertIsDir($this->instanceDir . '/outside');
    }

    // ── store() — validation refusals ───────────────────────────────────────

    /**
     * A fake $_FILES entry: the tmp file is a real temp file so finfo sniffs it.
     */
    private function uploadEntry(string $name, string $content): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'gestalt-upload');
        file_put_contents($tmp, $content);

        return [
            'name' => $name,
            'tmp_name' => $tmp,
            'size' => strlen($content),
            'type' => 'application/octet-stream',
            'error' => UPLOAD_ERR_OK,
        ];
    }

    private function uploadConfig(): array
    {
        return ['allowedExtensions' => ['jpg', 'svg', 'pdf'], 'maxFileSize' => 10485760];
    }

    public function testStoreRefusesADisallowedExtension(): void
    {
        $entry = $this->uploadEntry('payload.exe', 'x');

        $result = \gestalt\FileService::store($this->root, $entry, '', $this->uploadConfig());

        $this->assertSame(400, $result['status']);
        $this->assertSame('file type not allowed.', $result['body']['message']);
        $this->assertSame('Only jpg, svg, pdf files are allowed.', $result['body']['errors']['file']);
        $this->assertFileDoesNotExist($this->root . '/payload.exe');
        unlink($entry['tmp_name']);
    }

    public function testStoreRefusesAnOversizedFile(): void
    {
        $config = $this->uploadConfig();
        $config['maxFileSize'] = 4;
        $entry = $this->uploadEntry('big.jpg', str_repeat('x', 64));

        $result = \gestalt\FileService::store($this->root, $entry, '', $config);

        $this->assertSame(400, $result['status']);
        $this->assertSame('file too large.', $result['body']['message']);
        unlink($entry['tmp_name']);
    }

    public function testStoreRefusesAnExtensionThatMismatchesTheContent(): void
    {
        // A .jpg whose bytes are plain text: finfo answers text/plain, the
        // extension says image/jpeg — the C51 sniffing stays with the store.
        $entry = $this->uploadEntry('fake.jpg', 'not an image at all');

        $result = \gestalt\FileService::store($this->root, $entry, '', $this->uploadConfig());

        $this->assertSame(400, $result['status']);
        $this->assertSame(
            'file type mismatch. The file extension does not match its actual content.',
            $result['body']['message']
        );
        unlink($entry['tmp_name']);
    }

    public function testStoreRefusesAnAllowedExtensionWithoutAMapEntry(): void
    {
        // SEC-05 (assessment F8), measured before the fix: an operator-widened
        // allowlist extension with no UPLOAD_MIME_TYPES entry SKIPPED the finfo
        // gate entirely — .phar with any content passed. Fail closed now: the
        // gate cannot run without expectations, so it refuses and names both.
        $config = ['allowedExtensions' => ['phar'], 'maxFileSize' => 10485760];
        $entry = $this->uploadEntry('payload.phar', 'GIF89a not really a phar');

        $result = \gestalt\FileService::store($this->root, $entry, '', $config);

        $this->assertSame(400, $result['status']);
        $this->assertStringContainsString('phar', $result['body']['errors']['file'],
            'the refusal names the unmapped extension');
        $this->assertStringContainsString('map', $result['body']['errors']['file'],
            'the refusal names the missing map — the operator has to find the fix');
        $this->assertFileDoesNotExist($this->root . '/payload.phar',
            'an unmapped extension must never reach the store');
        unlink($entry['tmp_name']);
    }

    public function testStoreRefusesAnUnparseableSvg(): void
    {
        // A well-formed SVG carrying scripts is SANITIZED (the allowlist rebuild
        // in SanitizerTest), not rejected — the refusal branch answers markup that
        // cannot be parsed at all: the unterminated <script> the sanitizer's own
        // docblock names (a browser would close the element and run the content).
        // Measured 2026-12-06: finfo answers image/svg+xml for this content, so
        // the mime gate passes and the rejection is the sanitizer's.
        $svg = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>" . '<svg><script>alert(1)</script>';
        $entry = $this->uploadEntry('evil.svg', $svg);

        $result = \gestalt\FileService::store($this->root, $entry, '', $this->uploadConfig());

        $this->assertSame(400, $result['status']);
        $this->assertSame('SVG file contains dangerous content and was rejected.', $result['body']['message']);
        unlink($entry['tmp_name']);
    }

    public function testStoreRefusesAnInvalidSubdirectory(): void
    {
        // The refusal under test is the subdirectory one — in upload.php's
        // order, after the mime gate. Since SEC-05 an unmapped extension is
        // refused AT the gate, so the entry rides a mapped extension with
        // genuine bytes (1x1 GIF: finfo answers image/gif) to reach the
        // subdirectory check at all.
        $config = ['allowedExtensions' => ['gif'], 'maxFileSize' => 10485760];
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $entry = $this->uploadEntry('a.gif', $gif);

        $result = \gestalt\FileService::store($this->root, $entry, '../outside', $config);

        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid directory name', $result['body']['message']);
        unlink($entry['tmp_name']);
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function assertIsDir(string $path): void
    {
        $this->assertTrue(is_dir($path), $path . ' is not a directory');
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}