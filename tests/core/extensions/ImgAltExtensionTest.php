<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Events;
use gestalt\ExtensionHookWiring;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;

/**
 * img-alt — the reference extension (PILLAR-03 subtask 4, decision 0031).
 *
 * One documented hook (the content.markdown filter, Decision 0010's
 * flagship), config through config.json < runtime/config.json, no domain,
 * no route, no template code. Four doors are checked here:
 *
 *  1. the transformation itself — the hook file returns the callable and
 *     the callable fills empty alt text from the file name;
 *  2. the shipped manifest passes the extension schema of the one
 *     validator (decision 0031 §4);
 *  3. the manager wiring in both directions: activate() → the filter runs;
 *     discovered-but-deactivated → inert (a deactivated extension must
 *     change nothing — P3 DoD);
 *  4. the shipped files answer the BundledExtensionManifestTest door
 *     (README, changelog, version == changelog head — checked there, not
 *     duplicated here).
 *
 * Isolation follows ExtensionHookLoadOnceTest: every run gets its own temp
 * extensions/ and .settings.json; the repository's extensions/ is only ever
 * read (copied out), never written. Events listeners and the manager's hook
 * caches are process-global — resetProcessGlobals() in setUp/tearDown keeps
 * one test's registration from leaking into the next.
 */
class ImgAltExtensionTest extends TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir()
            . '/gestalt-img-alt-' . substr(md5(uniqid('', true)), 0, 8);
        $this->extensionsDir = $this->instanceDir . '/extensions';
        mkdir($this->extensionsDir, 0777, true);

        $this->resetProcessGlobals();
    }

    protected function tearDown(): void
    {
        $this->resetProcessGlobals();
        $this->removeDir($this->instanceDir);
    }

    // ========================
    // 1. The transformation
    // ========================

    public function testEmptyAltIsFilledFromTheFileName(): void
    {
        $hook = $this->hookCallable();

        $html = $hook('<img src="/media/sunset-beach.jpg" alt="">');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Sunset beach"', $html);
        $this->assertStringContainsString('src="/media/sunset-beach.jpg"', $html);
    }

    public function testNonEmptyAltIsNeverTouched(): void
    {
        $hook = $this->hookCallable();

        $html = $hook('<img src="/media/x.jpg" alt="A cat sleeping">');

        $this->assertNull($html, 'a non-empty alt is the author\'s — the filter returns null (no change)');
    }

    public function testMultipleImagesOnlyEmptyAltsAreFilled(): void
    {
        $hook = $this->hookCallable();

        $html = $hook(
            '<img src="/media/sunset-beach.jpg" alt="">'
            . '<img src="/media/cat.jpg" alt="A cat">'
        );

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Sunset beach"', $html);
        $this->assertStringContainsString('alt="A cat"', $html);
    }

    public function testQueryFragmentAndExtensionAreStrippedFromTheDerivation(): void
    {
        $hook = $this->hookCallable();

        $html = $hook('<img src="/media/photo.jpeg?v=2#anchor" alt="">');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Photo"', $html);
    }

    public function testHtmlEscapedSrcIsDecodedAndReEscaped(): void
    {
        $hook = $this->hookCallable();

        $html = $hook('<img src="/media/cat &amp; dog.jpg" alt="">');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Cat &amp; dog"', $html);
    }

    public function testSeparatorsAndDotsCollapseToTheSeparator(): void
    {
        $hook = $this->hookCallable();

        $html = $hook('<img src="/media/hero_banner.v2.jpg" alt="">');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Hero banner v2"', $html);
    }

    public function testCapitalizeFalseKeepsTheDerivedTextLowercase(): void
    {
        $hook = $this->hookCallable(['capitalize' => false]);

        $html = $hook('<img src="/media/sunset-beach.jpg" alt="">');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="sunset beach"', $html);
    }

    public function testSeparatorIsConfigurable(): void
    {
        $hook = $this->hookCallable(['separator' => '-']);

        $html = $hook('<img src="/media/sunset_beach.jpg" alt="">');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Sunset-beach"', $html);
    }

    public function testEmptyDerivationLeavesTheTagAlone(): void
    {
        $hook = $this->hookCallable();

        // No file name in the src, and no src at all: an invented alt would
        // be worse than an empty one, so both tags stay untouched.
        $this->assertNull($hook('<img src="/" alt="">'));
        $this->assertNull($hook('<img alt="">'));
    }

    public function testHtmlWithoutImagesIsUntouched(): void
    {
        $hook = $this->hookCallable();

        $this->assertNull($hook('<p>No images here — <em>just text</em>.</p>'));
    }

    public function testMissingAltAttributeGetsOne(): void
    {
        $hook = $this->hookCallable();

        $html = $hook('<img src="/media/sunset-beach.jpg">');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Sunset beach"', $html);
    }

    public function testSingleQuotedEmptyAltIsFilledWithoutDuplicatingTheAttribute(): void
    {
        $hook = $this->hookCallable();

        $html = $hook('<img src="/media/sunset-beach.jpg" alt=\'\'>');

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Sunset beach"', $html);
        $this->assertStringNotContainsString("alt=''", $html);
        $this->assertSame(1, substr_count($html, 'alt='), 'the empty alt must be replaced, not duplicated');
    }

    // ========================
    // 2. The shipped manifest
    // ========================

    public function testTheShippedManifestPassesTheExtensionSchema(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(BASE_PATH . '/extensions/img-alt/extension.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $result = ManifestValidator::validateManifest($manifest, ManifestValidator::KIND_EXTENSION);

        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
        $this->assertSame(
            'hooks/content-markdown.php',
            $manifest['hooks']['content.markdown'] ?? null,
            'the manifest wires exactly one hook: the content.markdown filter'
        );
        $this->assertFileExists(BASE_PATH . '/extensions/img-alt/hooks/content-markdown.php');
    }

    public function testTheCommittedConfigHoldsTheDocumentedKnobs(): void
    {
        $config = json_decode(
            (string) file_get_contents(BASE_PATH . '/extensions/img-alt/config.json'),
            true,
            16,
            JSON_THROW_ON_ERROR
        );

        $this->assertIsArray($config);
        $this->assertArrayHasKey('capitalize', $config);
        $this->assertArrayHasKey('separator', $config);
    }

    // ========================
    // 3. The manager wiring
    // ========================

    public function testActivatedExtensionFillsAltThroughTheManager(): void
    {
        $this->copyShippedExtension();
        $manager = $this->manager();

        $result = $manager->activate('img-alt');
        $this->assertTrue($result['success'], $result['message'] ?? '');

        $html = $manager->filterEvent(
            HookNames::CONTENT_MARKDOWN,
            '<img src="/media/sunset-beach.jpg" alt="">'
        );

        $this->assertIsString($html);
        $this->assertStringContainsString('alt="Sunset beach"', $html);
    }

    public function testDeactivatedExtensionChangesNothing(): void
    {
        $this->copyShippedExtension();
        $manager = $this->manager();

        // Discovered, never activated: the settings file stays empty.
        $input = '<img src="/media/sunset-beach.jpg" alt="">';
        $html = $manager->filterEvent(HookNames::CONTENT_MARKDOWN, $input);

        $this->assertSame($input, $html, 'a deactivated extension must change nothing');
        $this->assertCount(
            0,
            Events::getListeners(HookNames::CONTENT_MARKDOWN),
            'a deactivated extension must not register its hook'
        );
    }

    // ========================
    // Helpers
    // ========================

    /**
     * A fresh copy of the shipped hook file, required as a plain require:
     * the file declares no functions (closure only), so re-requiring it in
     * the same process is safe and every test gets its own config surface.
     *
     * @param array<string, mixed>|null $runtimeConfig merged over config.json
     */
    private function hookCallable(?array $runtimeConfig = null): callable
    {
        $dir = $this->instanceDir . '/unit-' . substr(md5(uniqid('', true)), 0, 6) . '/img-alt';
        $this->copyDirectory(BASE_PATH . '/extensions/img-alt', $dir);

        if ($runtimeConfig !== null) {
            mkdir($dir . '/runtime', 0777, true);
            file_put_contents($dir . '/runtime/config.json', json_encode($runtimeConfig));
        }

        $callback = require $dir . '/hooks/content-markdown.php';
        $this->assertIsCallable($callback, 'the hook file must return a callable');

        return $callback;
    }

    private function copyShippedExtension(): void
    {
        $this->copyDirectory(
            BASE_PATH . '/extensions/img-alt',
            $this->extensionsDir . '/img-alt'
        );
    }

    private function copyDirectory(string $source, string $dest): void
    {
        mkdir($dest, 0777, true);

        foreach (scandir($source) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $srcPath = $source . DIRECTORY_SEPARATOR . $entry;
            $dstPath = $dest . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($srcPath)) {
                $this->copyDirectory($srcPath, $dstPath);
            } else {
                copy($srcPath, $dstPath);
            }
        }
    }

    /**
     * ExtensionManager on an isolated instance — never the repository's
     * extensions/ settings (same pattern as ExtensionHookLoadOnceTest).
     */
    private function manager(): ExtensionManager
    {
        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->extensionsDir . '/.settings.json',
            'userStateFile' => $this->instanceDir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    /**
     * Events listeners and the manager's hook caches are process-global.
     * Reset them so one test's registration cannot make the next test's
     * "deactivated = inert" assertion pass for the wrong reason.
     */
    private function resetProcessGlobals(): void
    {
        foreach (Events::getListeners(HookNames::CONTENT_MARKDOWN) as $item) {
            Events::removeListener(HookNames::CONTENT_MARKDOWN, $item['listener']);
        }

        // The process-global hook caches live in the wiring since QUALITY-08
        // split #5 (pure move); the reset mechanism is unchanged.
        $reflection = new \ReflectionClass(ExtensionHookWiring::class);
        foreach (['manifestHooksLoaded', 'manifestHookFiles'] as $property) {
            $reflection->getProperty($property)->setValue(null, []);
        }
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
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
