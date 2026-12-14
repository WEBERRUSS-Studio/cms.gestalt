<?php

declare(strict_types=1);

namespace gestalt\tests\core\files;

use gestalt\File;
use gestalt\ImageVariants;
use gestalt\tests\TestCase;
use gestalt\Application;

/**
 * The asset-variant generator (EDT-03, Decision 0077).
 *
 * The arms are chosen so they hold with and without GD — this host runs
 * without it (the ThumbnailGateWireTest measurement), and GD absence is a
 * supported production posture, not a test concession:
 *
 *  - naming, presets, geometry, the hash self-heal, prune and purge are
 *    pure or filesystem legs — they run everywhere;
 *  - the one GD leg (the actual rescale) is pinned by its graceful skip:
 *    without GD the answer is the original path; with GD the variant file
 *    lands and is answered. Both branches are asserted, so neither host
 *    silently skips the arm.
 *
 * The image fixture is size-dependent (measured 2026-12-14: this host has
 * no GD, the CI runners do — one assumption can't serve both):
 *
 *  - GD present: real `imagegif` bytes. The 11-byte forged GIF parses in
 *    `getimagesize` but a FULL decoder refuses it, and the generator's
 *    correct graceful fallback then hides the generation arm — so the GD
 *    branch only means anything over decodable bytes;
 *  - GD absent: the 11-byte forged GIF (header + screen descriptor +
 *    trailer) — getimagesize parses its size without GD, and the
 *    generator's gate reads real dimensions before any GD call.
 *
 * A 4×4 source is bigger than the tiny presets, so the never-upscale
 * guard and the generation path are both reachable with test-sized bytes.
 *
 * Config injection follows ClientIpTest: one ReflectionProperty on
 * Application::$config, the original restored in tearDown.
 */
final class ImageVariantsTest extends TestCase
{
    /** The 4×4 source lives in a dot-named scratch under UPLOADS_DIR. */
    private string $scratch = '';

    /** @var array<string,mixed> */
    private array $originalConfig = [];

    protected function setUp(): void
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        $this->originalConfig = (array) $property->getValue(Application::instance());

        $this->scratch = '.edt03-' . bin2hex(random_bytes(6));
        mkdir(UPLOADS_DIR . '/' . $this->scratch, 0775, true);
        file_put_contents($this->sourceFs(), $this->gifBytes(4));
    }

    protected function tearDown(): void
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $this->originalConfig);

        $this->removeTree(UPLOADS_DIR . '/' . $this->scratch);
        $this->removeTree(UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch);
    }

    private function sourceFs(): string
    {
        return UPLOADS_DIR . '/' . $this->scratch . '/photo.gif';
    }

    private function sourcePortable(): string
    {
        return '/uploads/' . $this->scratch . '/photo.gif';
    }

    /**
     * Fixture bytes for an N×N GIF — real when this process has GD (the
     * generation leg's decoder refuses the forged shape, and the correct
     * graceful fallback would hide the arm), forged when it has none.
     */
    private function gifBytes(int $px): string
    {
        if (function_exists('imagegif')) {
            $im = imagecreatetruecolor($px, $px);
            imagefill($im, 0, 0, imagecolorallocate($im, 37, 99, 235));
            ob_start();
            imagegif($im);
            $bytes = (string) ob_get_clean();
            imagedestroy($im);
            return $bytes;
        }
        // header + screen descriptor + trailer — getimagesize reads the
        // size without any GD.
        return "GIF89a" . chr($px) . chr(0) . chr($px) . chr(0) . chr(0) . chr(0) . "\x3b";
    }

    /** @param array<string,array<int,int>|int> $presets */
    private function declarePresets(array $presets): void
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        $config = (array) $property->getValue(Application::instance());
        $config['assets']['variants']['presets'] = $presets;
        $property->setValue(Application::instance(), $config);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (iterator_to_array(new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        ), false) as $entry) {
            /** @var \SplFileInfo $entry */
            if ($entry->isFile()) {
                @unlink($entry->getPathname());
            }
        }
        @rmdir($dir);
    }

    // ── presets: declarations in, geometry decisions out ───────────────

    public function testAPresetDeclarationNormalizesFitAndCoverAndDropsGarbage(): void
    {
        $this->assertSame(['width' => 800, 'height' => null], ImageVariants::normalizePreset(800));
        $this->assertSame(
            ['width' => 1600, 'height' => 900],
            ImageVariants::normalizePreset(['width' => 1600, 'height' => 900])
        );
        $this->assertNull(ImageVariants::normalizePreset(0));
        $this->assertNull(ImageVariants::normalizePreset('800'));
        $this->assertNull(ImageVariants::normalizePreset(['width' => 800]));
    }

    public function testPresetsReadTheDeclaredMapAndDropUnusableNames(): void
    {
        $this->declarePresets([
            'card' => 800,
            'hero' => ['width' => 1600, 'height' => 900],
            'not a name' => 800,
            'broken' => 'eight hundred',
        ]);

        $presets = ImageVariants::presets();
        $this->assertSame(['card', 'hero'], array_keys($presets));
    }

    // ── the image value: two shapes, one reader ─────────────────────────

    public function testTheBarePathStaysAPathAndTheJsonShapeSplits(): void
    {
        $this->assertSame(
            ['path' => '/uploads/x.jpg', 'focus' => null],
            ImageVariants::parseValue('/uploads/x.jpg')
        );
        $parsed = ImageVariants::parseValue('{"path":"/uploads/x.jpg","focus":[0.2,0.8]}');
        $this->assertSame('/uploads/x.jpg', $parsed['path']);
        $this->assertSame([0.2, 0.8], $parsed['focus']);
    }

    public function testFocusCoordinatesClampAndGarbageJsonStandsAsItself(): void
    {
        $parsed = ImageVariants::parseValue('{"path":"/uploads/x.jpg","focus":[1.4,-0.5]}');
        $this->assertSame([1.0, 0.0], $parsed['focus']);

        // Not our shape — the string stands; validators give the verdict.
        $this->assertSame(
            ['path' => '{not json', 'focus' => null],
            ImageVariants::parseValue('{not json')
        );
        $this->assertSame(
            ['path' => '/uploads/x.jpg', 'focus' => [0.5, 0.5]],
            ImageVariants::parseValue(['path' => '/uploads/x.jpg', 'focus' => [0.5, 0.5]])
        );
    }

    public function testCanonicalValueNormalizesTheJsonShapeAndKeepsOldVerdicts(): void
    {
        $canonical = ImageVariants::canonicalValue('{"path":"https://cdn.example/x.jpg","focus":[2,-1]}');
        $decoded = json_decode($canonical, true);
        $this->assertSame('https://cdn.example/x.jpg', $decoded['path']);
        $this->assertSame([1.0, 0.0], array_map('floatval', $decoded['focus']));

        // focus absent or unusable: the shape degrades to the path.
        $this->assertSame(
            'https://cdn.example/x.jpg',
            ImageVariants::canonicalValue('{"path":"https://cdn.example/x.jpg"}')
        );
        // one door judges the shape: the URL AND the portable path pass —
        // the validator accepts both, the sanitizer may not empty what the
        // validator let through (the retired safeUrl-only rule did exactly
        // that to the /uploads/ values the shipped entries store).
        $this->assertSame('https://cdn.example/x.jpg', ImageVariants::canonicalValue('https://cdn.example/x.jpg'));
        $this->assertSame('/uploads/x.jpg', ImageVariants::canonicalValue('/uploads/x.jpg'));
        $this->assertSame('', ImageVariants::canonicalValue('not-a-url'));
        $this->assertSame('', ImageVariants::canonicalValue('{oops'));
        $this->assertSame('', ImageVariants::canonicalValue('{"path":"/uploads/x.exe"}'));
    }

    public function testTheFenceRoundTripsTheJsonShapeByteIdentical(): void
    {
        // The stored value rides the blocks-field grammar (the writer emits
        // a block scalar for a `{`-leading string, the reader hands back the
        // string) — the round trip must not need a new storage format.
        $value = '{"path":"/uploads/x.jpg","focus":[0.25,0.75]}';
        $file = renderBlockFields(['title' => 'x', 'image' => $value]);
        $fields = \gestalt\utils\ContentReader::read($file);
        $this->assertSame($value, $fields['image']);
    }

    // ── geometry: the crop decision is pure ─────────────────────────────

    public function testTheCropRegionTakesThePresetAspectAnchoredAtTheFocus(): void
    {
        $rect = ImageVariants::cropRect(200, 100, 50, 50, 0.5, 0.5);
        $this->assertSame(['x' => 50.0, 'y' => 0.0, 'w' => 100.0, 'h' => 100.0], $rect);

        // focus clamps at the edges — the region never leaves the source.
        $left = ImageVariants::cropRect(200, 100, 50, 50, 0.0, 0.5);
        $right = ImageVariants::cropRect(200, 100, 50, 50, 1.0, 0.5);
        $this->assertSame(0.0, $left['x']);
        $this->assertSame(100.0, $right['x']);

        $portrait = ImageVariants::cropRect(100, 200, 100, 50, 0.5, 1.0);
        $this->assertSame(150.0, $portrait['y']);
        $this->assertSame(50.0, $portrait['h']);
    }

    // ── naming: the content hash is the self-heal ───────────────────────

    public function testVariantNamesCarryTheHashThePresetAndForCoverTheFocus(): void
    {
        $hash = substr(hash('xxh128', (string) file_get_contents($this->sourceFs())), 0, 8);

        $this->assertSame(
            'photo@' . $hash . '-card-w.jpg',
            ImageVariants::variantName('photo', $hash, 'card', ['width' => 2, 'height' => null], null, $this->sourceFs())
        );
        $this->assertSame(
            'photo@' . $hash . '-hero-3x2-f70x30.jpg',
            ImageVariants::variantName('photo', $hash, 'hero', ['width' => 3, 'height' => 2], [0.7, 0.3], $this->sourceFs())
        );
    }

    // ── url(): every fallback answers the source path, never a ghost URL ──

    public function testAnUndeclaredPresetAnswersTheOriginalPath(): void
    {
        $this->declarePresets([]);
        $this->assertSame(
            $this->sourcePortable(),
            ImageVariants::url($this->sourcePortable(), 'card')
        );
    }

    public function testExternalValuesMissingSourcesAndUpscalingAllAnswerThePath(): void
    {
        $this->declarePresets(['card' => 2]);

        $this->assertSame('https://cdn.example/x.jpg', ImageVariants::url('https://cdn.example/x.jpg', 'card'));
        $this->assertSame('/uploads/nowhere.gif', ImageVariants::url('/uploads/nowhere.gif', 'card'));
        // the source is 4×4; a preset of 8 would upscale — it never does.
        $this->declarePresets(['big' => 8]);
        $this->assertSame($this->sourcePortable(), ImageVariants::url($this->sourcePortable(), 'big'));
    }

    public function testAPlantedVariantIsAnsweredWithoutTouchingGd(): void
    {
        $this->declarePresets(['card' => 2]);
        $hash = substr(hash('xxh128', (string) file_get_contents($this->sourceFs())), 0, 8);
        $variantDir = UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch;
        mkdir($variantDir, 0775, true);
        file_put_contents($variantDir . '/photo@' . $hash . '-card-w.jpg', 'planted bytes');

        $this->assertSame(
            '/uploads/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch . '/photo@' . $hash . '-card-w.jpg',
            ImageVariants::url($this->sourcePortable(), 'card')
        );
    }

    public function testGenerationRunsWhereGdExistsAndSkipsGracefullyWhereItDoesNot(): void
    {
        $this->declarePresets(['card' => 2]);
        $url = ImageVariants::url($this->sourcePortable(), 'card');

        if (function_exists('imagejpeg')) {
            $this->assertNotSame($this->sourcePortable(), $url, 'GD is present: the variant must be answered');
            $this->assertFileExists(UPLOADS_DIR . '/' . substr($url, strlen('/uploads/')));
        } else {
            // GD absent is the supported skip: the answer stays the original
            // and nothing is written into the variant directory.
            $this->assertSame($this->sourcePortable(), $url);
            $this->assertDirectoryDoesNotExist(UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch);
        }
    }

    public function testAChangedSourceHashNeverMatchesTheOldVariant(): void
    {
        // the self-heal: rewrite the source bytes at the SAME name, the old
        // variant file simply stops being addressable — a new generation
        // run names the new hash and prunes the old.
        $this->declarePresets(['card' => 2]);
        $oldHash = substr(hash('xxh128', (string) file_get_contents($this->sourceFs())), 0, 8);
        $variantDir = UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch;
        mkdir($variantDir, 0775, true);
        file_put_contents($variantDir . '/photo@' . $oldHash . '-card-w.jpg', 'stale');

        file_put_contents($this->sourceFs(), $this->gifBytes(6));
        $newHash = substr(hash('xxh128', (string) file_get_contents($this->sourceFs())), 0, 8);
        $this->assertNotSame($oldHash, $newHash);

        $url = ImageVariants::url($this->sourcePortable(), 'card');
        if (function_exists('imagejpeg')) {
            $this->assertStringContainsString('@' . $newHash . '-', $url);
            $this->assertFileDoesNotExist($variantDir . '/photo@' . $oldHash . '-card-w.jpg',
                'the prune after a successful generation removes the stale-hash file');
        } else {
            $this->assertSame($this->sourcePortable(), $url);
        }
    }

    // ── prune and purge: dead bytes leave, live bytes stay ──────────────

    public function testPruneRemovesOnlyOlderHashesOfTheSamePreset(): void
    {
        $variantDir = UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch;
        mkdir($variantDir, 0775, true);
        $stale = $variantDir . '/photo@deadbeef-card-w.jpg';
        $otherPreset = $variantDir . '/photo@deadbeef-hero-3x2-f50x50.jpg';
        $current = $variantDir . '/photo@cafebabe-card-w.jpg';
        foreach ([$stale, $otherPreset, $current] as $file) {
            file_put_contents($file, 'x');
        }

        $removed = ImageVariants::pruneOlderHashes('photo', 'card', 'cafebabe', $this->scratch);

        $this->assertSame(1, $removed);
        $this->assertFileDoesNotExist($stale);
        $this->assertFileExists($otherPreset, 'another preset of the same source stays');
        $this->assertFileExists($current);
    }

    public function testPurgeForTakesEveryVariantOfOneSourceName(): void
    {
        $variantDir = UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch;
        mkdir($variantDir, 0775, true);
        file_put_contents($variantDir . '/photo@deadbeef-card-w.jpg', 'x');
        file_put_contents($variantDir . '/photob@deadbeef-card-w.jpg', 'x'); // prefix neighbour

        $removed = ImageVariants::purgeFor($this->scratch . '/photo.gif');

        $this->assertSame(1, $removed);
        $this->assertFileDoesNotExist($variantDir . '/photo@deadbeef-card-w.jpg');
        $this->assertFileExists($variantDir . '/photob@deadbeef-card-w.jpg',
            'purge matches the exact base name, not a prefix');
    }

    public function testDeletingTheFileTakesItsVariantsWithIt(): void
    {
        $variantDir = UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/' . $this->scratch;
        mkdir($variantDir, 0775, true);
        file_put_contents($variantDir . '/photo@deadbeef-card-w.jpg', 'x');

        $file = new File(UPLOADS_DIR . '/' . $this->scratch, 'photo.gif');
        $this->assertTrue($file->delete());

        $this->assertFileDoesNotExist($variantDir . '/photo@deadbeef-card-w.jpg',
            'the variant tree is named by the source hash — an orphan is dead bytes');
        $this->assertFileDoesNotExist($this->sourceFs());
    }

    // ── the containment leg: portable paths resolve, shapes do not ──────

    public function testTraversalShapesNeverResolveToAFilesystemPath(): void
    {
        $this->assertNull(ImageVariants::uploadsPath('/uploads/../../site/config.php'));
        $this->assertNull(ImageVariants::uploadsPath("/uploads/a\0b.gif"));
        $this->assertNull(ImageVariants::uploadsPath('/etc/passwd'));
        $this->assertSame(
            UPLOADS_DIR . '/' . $this->scratch . '/photo.gif',
            ImageVariants::uploadsPath($this->sourcePortable())
        );
    }

    public function testTheProtectedTreeNeverEntersTheVariantMachinery(): void
    {
        // MEDIA-06 (Decision 0077 rule 6): a public-pool variant of a
        // protected original is a back door no deny rule re-closes — the
        // generator must refuse the reference, and the reference stays the
        // render-time-rewritten shape the protected-media door signs.
        $this->assertNull(ImageVariants::uploadsPath('/uploads/protected/studio/book.gif'));

        $protectedDir = UPLOADS_DIR . '/protected/.edt03-probe-' . bin2hex(random_bytes(5));
        mkdir($protectedDir, 0775, true);
        try {
            file_put_contents($protectedDir . '/book.gif', "GIF89a" . chr(4) . chr(0) . chr(4) . chr(0) . chr(0) . chr(0) . "\x3b");
            $this->declarePresets(['card' => 2]);

            $answer = ImageVariants::url('/uploads/protected/' . basename($protectedDir) . '/book.gif', 'card');
            $this->assertSame('/uploads/protected/' . basename($protectedDir) . '/book.gif', $answer);
            $this->assertDirectoryDoesNotExist(
                UPLOADS_DIR . '/' . ImageVariants::VARIANT_DIR . '/protected/' . basename($protectedDir)
            );
        } finally {
            @unlink($protectedDir . '/book.gif');
            @rmdir($protectedDir);
            @rmdir(UPLOADS_DIR . '/protected');
        }
    }

    // ── the view arm: entry-view answers the PATH of either shape ───────

    public function testTheTemplateHelperAnswersThePathOfBothShapes(): void
    {
        $this->assertSame('/uploads/x.jpg', image_value_path('/uploads/x.jpg'));
        $this->assertSame('/uploads/x.jpg', image_value_path('{"path":"/uploads/x.jpg","focus":[0.5,0.5]}'));
    }
}
