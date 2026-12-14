<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * DES-02 — the site/ ↔ extensions/ boundary is a tripwire, not prose.
 *
 * Decision 0067 D1: `site/` is the installation's identity — an overlay of
 * templates, components and config, not a fork with reusable code inside.
 * Nothing enforced that until now: measured drift across the private site
 * trees (2026-12-13) is the evidence — the product ships only the config
 * pair at the site root, one project's site adds `urls.php`, the studio's
 * own site adds `blocks.php`/`icons.php`/`urls.php`. Same shape as
 * MarketplaceStaysGoneTest: the contract answers red by itself.
 *
 * The site-root PHP allow-list, each with its one-line reason:
 *  - config.php        — the identity itself: the installation's live configuration.
 *  - config.example.php — its shipped template, same identity role, reviewed copy.
 *  - urls.php          — a hand-written route table: some sites spell URLs procedurally.
 *  - icons.php         — site-local icon helpers (measured in the studio's tree).
 *  - blocks.php        — site-local block registration (measured in the studio's tree);
 *                       carries the two-registration-surface question (site blocks.php vs
 *                       the extension block registry) — recorded here, not silently moved.
 * A sixth name means a new deliberate decision: add it to this list, with a reason,
 * in the change that adds the file.
 *
 * The three scans (root allow-list, no class declarations under templates/ and
 * components/, no reusable-code markers in site/) run against the product's own
 * site/ and prove themselves against a planted temporary tree — the scanner
 * cannot pass vacuously. Cross-tree claims are about private site trees; this
 * test runs on the product repo's site/ alone.
 */
final class SiteContractTest extends TestCase
{
    /** @var list<string> filenames allowed at the site/ root */
    private const SITE_ROOT_ALLOW_LIST = [
        'config.php',
        'config.example.php',
        'urls.php',
        'icons.php',
        'blocks.php',
    ];

    public function testSiteRootCarriesOnlyAllowListedPhp(): void
    {
        $violations = $this->unallowedListedRootPhp($this->productSite());

        $this->assertSame(
            [],
            $violations,
            "site/ root PHP outside the allow-list breaks the site contract (decision 0067 D1): \n"
                . implode("\n", $violations)
        );
    }

    public function testNoClassDeclarationUnderTemplatesOrComponents(): void
    {
        $templates = $this->productSite() . '/templates';
        $components = $this->productSite() . '/components';
        $this->assertDirectoryExists($templates, 'the product site ships templates');

        $violations = array_merge(
            $this->classDeclarations($templates),
            is_dir($components) ? $this->classDeclarations($components) : []
        );

        $this->assertSame(
            [],
            $violations,
            "templates render, they do not define types:\n" . implode("\n", $violations)
        );
    }

    public function testSiteCarriesNoReusableCodeMarkers(): void
    {
        $violations = $this->reusableCodeMarkers($this->productSite());

        $this->assertSame(
            [],
            $violations,
            "site/ holds identity, not a package — reusable code belongs in extensions/ or modules/:\n"
                . implode("\n", $violations)
        );
    }

    public function testTheScannersFireOnAPlantedViolation(): void
    {
        // Anti-vacuity: a planted tree trips all three scans, each named.
        // Without this the three pins above could pass because the scanner
        // found nothing to look at.
        $tree = $this->plantViolatingSite();

        $this->assertSame(
            ['site/probe.php — not on the allow-list'],
            $this->unallowedListedRootPhp($tree)
        );
        $this->assertNotEmpty($this->classDeclarations($tree . '/templates'));
        $this->assertNotEmpty($this->reusableCodeMarkers($tree));

        $this->removeTree($tree);
    }

    public function testTheAllowListMatchesItsDocumentedReasons(): void
    {
        // Every allow-list name must carry its one-line reason in the
        // docblock above — the list is a decision record, not a list of names.
        $doc = (string) file_get_contents(__FILE__);
        foreach (self::SITE_ROOT_ALLOW_LIST as $name) {
            $this->assertMatchesRegularExpression(
                '/- ' . preg_quote($name, '/') . '\s+—\s+\S/',
                $doc,
                $name . ' sits on the allow-list without a recorded reason'
            );
        }
    }

    /** @return list<string> root PHP files outside the allow-list */
    private function unallowedListedRootPhp(string $siteDir): array
    {
        $violations = [];
        foreach (glob($siteDir . '/*.php') ?: [] as $file) {
            $name = basename($file);
            if (!in_array($name, self::SITE_ROOT_ALLOW_LIST, true)) {
                $violations[] = 'site/' . $name . ' — not on the allow-list';
            }
        }

        return $violations;
    }

    /** @return list<string> type declarations inside one directory tree */
    private function classDeclarations(string $dir): array
    {
        $violations = [];

        foreach ($this->phpFiles($dir) as $file) {
            $tokens = token_get_all((string) file_get_contents($file));
            $count = count($tokens);
            for ($i = 0; $i < $count; $i++) {
                if (!is_array($tokens[$i])) {
                    continue;
                }
                $kind = match ($tokens[$i][0]) {
                    T_CLASS => $this->isBareClass($tokens, $i) ? 'class' : null,
                    T_INTERFACE => 'interface',
                    T_TRAIT => 'trait',
                    T_ENUM => 'enum',
                    default => null,
                };
                if ($kind !== null) {
                    $violations[] = $file . ':' . $tokens[$i][2] . ' — ' . $kind . ' declaration';
                }
            }
        }

        return $violations;
    }

    /** `Foo::class` is a reference, not a declaration — anonymous `new class` is one. */
    private function isBareClass(array $tokens, int $index): bool
    {
        for ($k = $index - 1; $k >= 0; $k--) {
            if (is_array($tokens[$k]) && in_array($tokens[$k][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return !is_array($tokens[$k]) || $tokens[$k][0] !== T_DOUBLE_COLON;
        }

        return true;
    }

    /** @return list<string> composer.json or namespace declarations under site/ */
    private function reusableCodeMarkers(string $siteDir): array
    {
        $violations = [];

        if (is_file($siteDir . '/composer.json')) {
            $violations[] = 'site/composer.json — a package manifest inside the identity overlay';
        }

        foreach ($this->phpFiles($siteDir) as $file) {
            $tokens = token_get_all((string) file_get_contents($file));
            foreach ($tokens as $token) {
                if (is_array($token) && $token[0] === T_NAMESPACE) {
                    $violations[] = $file . ':' . $token[2] . ' — namespace declaration';
                    break;
                }
            }
        }

        return $violations;
    }

    /** @return list<string> every .php file under a directory, recursive */
    private function phpFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    private function productSite(): string
    {
        return dirname(__DIR__, 2) . '/site';
    }

    /** A planted site/ that violates all three clauses, for the anti-vacuity pin. */
    private function plantViolatingSite(): string
    {
        $tree = sys_get_temp_dir() . '/site-contract-probe-' . uniqid();
        mkdir($tree . '/templates', 0777, true);
        file_put_contents($tree . '/config.php', "<?php\nreturn [];\n");
        file_put_contents($tree . '/probe.php', "<?php\nreturn [];\n");
        file_put_contents($tree . '/templates/typed.php', "<?php\nclass Widget {}\n");
        file_put_contents($tree . '/composer.json', "{}\n");

        return $tree;
    }

    private function removeTree(string $tree): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($tree, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($tree);
    }
}
