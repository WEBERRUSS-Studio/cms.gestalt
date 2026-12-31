<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * One canonical product identity (PRD-05's posture).
 *
 * The measured tangle: three shipped manifests carried `https://gestalt.dev`
 * as their website and `gestalt` as their author, while the other five named
 * the studio and its domain — the identity surface grew with every shipped
 * extension and answered four ways at once. The decision settles it: the
 * canonical product name is `cms.gestalt`; the Composer package keeps
 * `gestalt/cms` (a package name is an ecosystem identifier, not the market
 * name — keep and say why); the npm name holds the panel's JavaScript test
 * tooling only (`private: true`); every shipped website value is
 * `https://weberruss.studio` or absent by design; the author field carries
 * the studio.
 *
 * The sweep is pinned so the identity surface cannot drift back: a new
 * manifest that ships another website reddens here, and so does one whose
 * author is not the studio.
 */
final class ManifestIdentityTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const TARGET_WEBSITE = 'https://weberruss.studio';

    private const STUDIO = 'WEBERRUSS Studio';

    /** @return list<array<string,mixed>> every bundled manifest, keyed by its extension dir */
    private function manifests(): array
    {
        $out = [];
        foreach (glob(self::ROOT . '/extensions/*/extension.json') ?: [] as $file) {
            $decoded = json_decode((string) file_get_contents($file), true);
            $this->assertIsArray($decoded, $file . ' must be valid JSON');
            $out[basename(dirname($file))] = $decoded;
        }
        $this->assertNotEmpty($out, 'the sweep found no manifests at all');

        return $out;
    }

    public function testEveryShippedWebsiteValueIsTheTargetOrAbsent(): void
    {
        foreach ($this->manifests() as $extension => $manifest) {
            if (!array_key_exists('website', $manifest)) {
                continue; // silent by design — the author carries the attribution
            }
            $this->assertSame(
                self::TARGET_WEBSITE,
                $manifest['website'],
                "{$extension}: the one website value across shipped manifests is "
                . self::TARGET_WEBSITE . ' — or the manifest ships none'
            );
        }
    }

    public function testEveryShippedManifestAuthorCarriesTheStudio(): void
    {
        foreach ($this->manifests() as $extension => $manifest) {
            $this->assertSame(
                self::STUDIO,
                $manifest['author'] ?? null,
                "{$extension}: the author field carries the studio"
            );
        }
    }

    public function testTheComposerPackageKeepsItsEcosystemName(): void
    {
        $composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true);
        $this->assertIsArray($composer);

        // The keep-and-say-why: the package name is an ecosystem identifier
        // (Packagist, lockfiles, every composer require line), not the market
        // name — the identity paragraph beside it says why (README).
        $this->assertSame('gestalt/cms', $composer['name']);
    }

    public function testTheNpmPackageIsDevToolingOnly(): void
    {
        $pkg = json_decode((string) file_get_contents(self::ROOT . '/package.json'), true);
        $this->assertIsArray($pkg);

        $this->assertSame('cms.gestalt', $pkg['name']);
        $this->assertTrue($pkg['private'] ?? false,
            'npm holds the panel JavaScript test tooling — it is not a distribution channel');
    }

    public function testTheReadmeCarriesTheIdentityParagraph(): void
    {
        $readme = (string) file_get_contents(self::ROOT . '/README.md');

        // The tangle answered in one place: product name, Composer package,
        // npm scope, studio domain, update source.
        foreach ([
            'cms.gestalt',
            'gestalt/cms',
            'cms.gestalt',
            self::TARGET_WEBSITE,
            'github.com/WEBERRUSS-Studio/cms.gestalt/releases',
        ] as $fact) {
            $this->assertStringContainsString($fact, $readme);
        }
    }
}