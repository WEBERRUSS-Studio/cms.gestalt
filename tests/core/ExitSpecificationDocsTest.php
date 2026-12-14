<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * EXIT-05 — the docs describe the schema the builder produces.
 *
 * Decision 0061 normed the manifest schema field by field and declared the key
 * set closed at v1.0.0; the public specification (docs/exit-specification.md)
 * is that record's substance in public dress. The house doc-pin pattern
 * (ContentFormatDocsTest, ExtensionTrustStatementTest) says a statement that
 * must stay true gets a test — so the documented schema table is parsed and
 * compared against the builder's LIVE answer over the worked example's content
 * tree. Corrupting either side reddens this file: drop a documented field and
 * the builder carries an undocumented one; add a builder field and the docs
 * no longer describe the output.
 *
 * The example manifest is builder output, not hand-written — the second test
 * regenerates it from the committed fixture content and compares, so the
 * example a stranger follows is the builder's current answer. The builder is
 * self-contained end to end: content constants AND its own locale fixture
 * (docs/examples/exit/export/site-config.php) — a live install config, with
 * other locales than the example's, must not reach the manifest (QUALITY-60,
 * measured 2026-12-13: the untracked `site/config.php` of the dev host was
 * the suite's single failure).
 */
final class ExitSpecificationDocsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const SPEC = self::ROOT . '/docs/exit-specification.md';
    private const EXAMPLE_MANIFEST = self::ROOT . '/docs/examples/exit/export/manifest.json';
    private const BUILDER = self::ROOT . '/tests/fixtures/exit/build-example-manifest.php';

    /**
     * The documented schema, parsed from the specification's table:
     * top-level keys, plus the nested shape of each object field.
     *
     * @return array{top: list<string>, locale: list<string>, objects: array<string, list<string>>}
     */
    private function documentedSchema(): array
    {
        $spec = (string) file_get_contents(self::SPEC);
        self::assertNotFalse($spec, 'the exit specification is missing');
        self::assertStringContainsString('## The manifest schema', $spec,
            'the specification lost its schema section');

        $top = [];
        $locale = [];
        $objects = [];

        // Table rows: | `field` | type | rule |  (the field cell carries backticks,
        // arrays carry a [] suffix, dotted paths nest a parent — locale.default).
        foreach (preg_split('/\R/', $spec) ?: [] as $line) {
            if (!preg_match('/^\|\s*`([^`]+)`\s*\|/', $line, $m)) {
                continue;
            }
            $field = rtrim($m[1], '[]');
            $cells = array_map('trim', explode('|', $line));
            $rule = $cells[3] ?? '';

            if (str_contains($m[1], '.')) {
                [$parent, $child] = explode('.', $m[1], 2);
                // The dotted row implies its parent is a top-level key
                // (locale.default / locale.available ⇒ locale).
                $top[] = $parent;
                if ($parent === 'locale') {
                    $locale[] = $child;
                }
                continue;
            }

            $top[] = $field;

            // Object fields carry their shape in the rule column: `{url, file, …}`.
            if (preg_match('/\{([^}]*)\}/', $rule, $shape)) {
                $objects[$field] = array_values(array_filter(array_map(
                    static fn(string $f): string => trim(rtrim(trim($f), '[]'), ' '),
                    explode(',', $shape[1])
                )));
            }
        }

        self::assertNotEmpty($top, 'no schema table parsed from the specification');
        return ['top' => array_values(array_unique($top)), 'locale' => $locale, 'objects' => $objects];
    }

    /**
     * The builder's live answer, built from the example's committed content tree.
     */
    private function builderManifest(): array
    {
        self::assertFileExists(self::BUILDER, 'the example manifest builder is missing');
        $out = [];
        $exit = 0;
        exec('php ' . escapeshellarg(self::BUILDER) . ' 2>&1', $out, $exit);
        self::assertSame(0, $exit, "the example manifest builder failed:\n" . implode("\n", $out));
        $manifest = json_decode(implode("\n", $out), true);
        self::assertIsArray($manifest, 'the builder did not print a manifest');
        return $manifest;
    }

    public function testTheDocumentedTopLevelKeySetIsTheBuildersKeySet(): void
    {
        $documented = $this->documentedSchema();
        $builder = array_keys($this->builderManifest());

        // Both directions: a documented field the builder does not produce, and
        // a builder field the docs do not describe, are the same drift.
        $missingFromBuilder = array_values(array_diff($documented['top'], $builder));
        $missingFromDocs = array_values(array_diff($builder, $documented['top']));

        self::assertSame([], $missingFromBuilder,
            'the specification documents fields the builder does not produce: ' . implode(', ', $missingFromBuilder));
        self::assertSame([], $missingFromDocs,
            'the builder produces fields the specification does not document: ' . implode(', ', $missingFromDocs));
    }

    public function testTheDocumentedLocaleBlockIsTheBuildersLocaleBlock(): void
    {
        $documented = $this->documentedSchema();
        $manifest = $this->builderManifest();

        self::assertSame(
            ['default', 'available'],
            array_keys($manifest['locale']),
            'the builder\'s locale block drifted from {default, available}'
        );
        self::assertEqualsCanonicalizing($documented['locale'], array_keys($manifest['locale']),
            'the documented locale sub-fields do not match the builder\'s locale block');
    }

    public function testTheDocumentedObjectShapesAreTheBuildersObjectShapes(): void
    {
        $documented = $this->documentedSchema();
        $manifest = $this->builderManifest();

        foreach (['routes', 'collections', 'media'] as $field) {
            self::assertArrayHasKey($field, $documented['objects'],
                "the specification does not document the {$field}[] object shape");
            self::assertNotEmpty($manifest[$field] ?? [],
                "the example manifest's {$field}[] is empty — the example cannot pin its shape");

            $builderShape = array_keys($manifest[$field][0]);
            self::assertEqualsCanonicalizing(
                $documented['objects'][$field],
                $builderShape,
                "the documented {$field}[] shape does not match the builder's"
            );
        }

        // url_map carries no alias mechanism in v1 — the example's is empty by
        // construction, so its shape is documented, not builder-observable. The
        // pin holds the documented shape honest against the record instead.
        self::assertSame(['from', 'to'], $documented['objects']['url_map'] ?? [],
            'the documented url_map[] shape drifted from {from, to}');
        self::assertIsArray($manifest['url_map'], 'the builder\'s url_map is not an array');
    }

    public function testTheExampleCarriesItsOwnLocaleFixture(): void
    {
        // The builder's self-containment, pinned from the outside: the example
        // tree carries a locale fixture and the built locale block is exactly
        // that fixture — whatever the install's `site/config.php` says.
        $fixture = self::ROOT . '/docs/examples/exit/export/site-config.php';
        self::assertFileExists($fixture, 'the example lost its locale fixture');
        $config = include $fixture;
        self::assertIsArray($config);

        $manifest = $this->builderManifest();
        self::assertSame($config['locale']['default_locale'], $manifest['locale']['default'],
            'the example\'s built default locale is not its own fixture\'s');
        $expected = $config['locale']['available_locales'];
        $expected[] = $config['locale']['default_locale'];
        $expected = array_values(array_unique($expected));
        sort($expected);
        self::assertSame($expected, $manifest['locale']['available'],
            'the example\'s built available locales are not its own fixture\'s — '
            . 'an install config is reaching the example');
    }

    public function testTheExampleManifestIsTheBuildersCurrentAnswer(): void
    {
        $committed = json_decode((string) file_get_contents(self::EXAMPLE_MANIFEST), true);
        self::assertIsArray($committed, 'the example manifest.json is not valid JSON');

        $rebuilt = $this->builderManifest();

        // exported_at is a build timestamp — the one field that legitimately
        // differs between two runs. Everything else must be identical: the
        // example a stranger follows IS the builder's current answer.
        unset($committed['exported_at'], $rebuilt['exported_at']);
        self::assertSame($rebuilt, $committed,
            'the committed example manifest is not the builder\'s current output — regenerate it '
            . '(php tests/fixtures/exit/build-example-manifest.php > docs/examples/exit/export/manifest.json)');
    }
}