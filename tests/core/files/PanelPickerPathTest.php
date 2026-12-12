<?php

declare(strict_types=1);

namespace gestalt\tests\core\files;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the file picker's directory navigation (task E30).
 *
 * The picker walks the uploads tree so a redactor can reach files inside a
 * subfolder (the studio originals live in uploads/studio/, decision B12).
 * Two things must stay true, and both are cheap to lose:
 *
 *   1. The panel only ever sends a directory shape the endpoint accepts. The
 *      containment decision stays on the server (core/files/file-service.php,
 *      behind api/files/index.php since PILLAR-07); the panel guard exists so a
 *      bad string is never sent, not so the panel is trusted. GODFILE-07 moved
 *      the shape declaration to the shared-rules seam (file-service-rules.php)
 *      — the pin follows the code.
 *   2. The picker strings come from the catalogue, in both locales.
 *
 * The behaviour itself is proven end-to-end in tests/e2e/specs/45-file-picker.spec.js.
 */
class PanelPickerPathTest extends TestCase
{
    private const APP_JS = __DIR__ . '/../../../panel/js/app.js';
    private const PICKER_JS = __DIR__ . '/../../../panel/js/components/revisionHistory.js';
    private const FILE_SERVICE = __DIR__ . '/../../../core/files/file-service-rules.php';
    private const EN = __DIR__ . '/../../../panel/translations/en.json';
    private const DE = __DIR__ . '/../../../panel/translations/de.json';

    /** The directory shape the listing accepts, as written in the service. */
    private const ENDPOINT_SHAPE = "/^[a-zA-Z0-9_-]+(\\/[a-zA-Z0-9_-]+)*$/";

    private static function appJs(): string
    {
        // The picker's sources: app.js plus the module the picker moved to
        // (GODFILE-22 stage 3, issue #171 — the scan follows the code, the
        // rule does not move).
        return (string) file_get_contents(self::APP_JS)
            ."\n"
            .(string) file_get_contents(self::PICKER_JS);
    }

    /**
     * @return array<string, string>
     */
    private static function catalog(string $path): array
    {
        $decoded = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($decoded, $path . ' is not valid JSON');
        return array_filter($decoded, 'is_string');
    }

    public function testPanelGuardUsesTheShapeTheEndpointAccepts(): void
    {
        $apiLine = $this->lineContaining((string) file_get_contents(self::FILE_SERVICE), self::ENDPOINT_SHAPE);
        $this->assertNotNull($apiLine, 'the service behind the endpoint must declare the directory shape it accepts');

        $apiClasses = $this->characterClasses((string) $apiLine);
        $this->assertNotEmpty($apiClasses, 'the endpoint validation must use a character class');

        // The panel guard is the line that decides before a request is sent.
        $panelLine = $this->lineContaining(self::appJs(), '.test(candidate)');
        $this->assertNotNull($panelLine, 'the picker must guard the directory before sending it');

        $panelClasses = $this->characterClasses((string) $panelLine);
        $this->assertNotEmpty($panelClasses, 'the panel guard must use a character class');

        // Every class the endpoint accepts must appear in the panel guard too:
        // a legal directory must never be refused in the UI.
        foreach ($apiClasses as $class) {
            $this->assertContains(
                $class,
                $panelClasses,
                'the panel guard must not reject what the endpoint accepts: [' . $class . ']'
            );
        }
    }

    public function testTraversalShapesAreNeverSentByThePanel(): void
    {
        $app = self::appJs();

        $this->assertMatchesRegularExpression(
            '/store\.set\("filePickerDir", candidate, \{ silent: true \}\);/',
            $app,
            'the picker stores the guarded value, not the raw argument'
        );

        // The directory is rebuilt from folder names the API returned, so no
        // caller-side concatenation can introduce a ".." segment.
        $this->assertStringContainsString(
            'const childDir = dir ? `${dir}/${folder.name}` : folder.name;',
            $app
        );
    }

    public function testPickerNavigationStringsExistInBothCatalogues(): void
    {
        $en = self::catalog(self::EN);
        $de = self::catalog(self::DE);
        $app = self::appJs();

        foreach (['file.picker_title', 'file.picker_folder', 'file.picker_path'] as $key) {
            $this->assertArrayHasKey($key, $en, 'en.json must carry ' . $key);
            $this->assertArrayHasKey($key, $de, 'de.json must carry ' . $key);
            $this->assertStringContainsString(
                'i18n.t("' . $key . '")',
                $app,
                'the picker must read ' . $key . ' from the catalogue'
            );
        }

        // The root label is the catalogue's, not a hard-coded path.
        $this->assertStringContainsString('i18n.t("files.root_label")', $app);
    }

    public function testThePickerLoadsTheDirectoryItShows(): void
    {
        $app = self::appJs();

        $this->assertStringContainsString('await store.loadFiles(dir);', $app, 'the picker must load the directory it shows');
        $this->assertStringContainsString('store.get("folders")', $app, 'the picker must know about folders');
        $this->assertStringContainsString('data-action="openFilePickerDir"', $app, 'a folder must be a navigation target');
        $this->assertStringContainsString(
            'registerAction("openFilePickerDir"',
            $app,
            'the action must be registered, otherwise the click is ignored'
        );
    }

    /**
     * The first line containing a literal fragment, or null when absent.
     */
    private function lineContaining(string $source, string $fragment): ?string
    {
        foreach (preg_split('/\r?\n/', $source) as $line) {
            if (str_contains($line, $fragment)) {
                return $line;
            }
        }
        return null;
    }

    /**
     * The character classes a line declares, in order of appearance.
     *
     * @return list<string>
     */
    private function characterClasses(string $line): array
    {
        preg_match_all('/\[([^\]]*)\]/', $line, $matches);
        return $matches[1] ?? [];
    }
}
