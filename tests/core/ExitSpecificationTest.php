<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * EXTUX-independent tripwire for Decision 0061: the exit manifest's example
 * fixture validates against the normed schema — the schema is executable
 * contract, and a fixture that drifts from the record is a failed decision,
 * not a warning.
 */
final class ExitSpecificationTest extends TestCase
{
    private const FORMAT = 'cms-gestalt-exit';

    private static function manifest(): array
    {
        $path = __DIR__ . '/../fixtures/exit/manifest-v1.example.json';
        self::assertFileExists($path, 'the exit manifest example fixture is missing');
        $decoded = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($decoded, 'the example fixture is not valid JSON');
        return $decoded;
    }

    public function testTheFixtureCarriesTheFormatIdentity(): void
    {
        $manifest = self::manifest();
        self::assertSame(self::FORMAT, $manifest['format'] ?? null);
        self::assertSame('public', $manifest['profile'] ?? null);
    }

    public function testTheVersionIsSemver(): void
    {
        $manifest = self::manifest();
        $version = $manifest['format_version'] ?? null;
        self::assertIsString($version);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version,
            'format_version must be semver — "additive = minor" needs the minor digit');
    }

    public function testTheClosedKeySetIsComplete(): void
    {
        $manifest = self::manifest();
        $expected = [
            'format', 'format_version', 'gestalt_version', 'exported_at', 'profile',
            'locale', 'routes', 'collections', 'media', 'url_map', 'lossy',
        ];
        foreach ($expected as $key) {
            self::assertArrayHasKey($key, $manifest, "the normed v1.0.0 key set is missing: {$key}");
        }
        // The key set is closed at v1.0.0 — an additive field arrives with a
        // minor bump and a new record; an unlisted key here would be a schema
        // drift the record never accepted.
        self::assertSame($expected, array_keys($manifest),
            'the example fixture carries keys outside the normed v1.0.0 key set');
    }

    public function testLocaleBlockCarriesDefaultAndAvailable(): void
    {
        $manifest = self::manifest();
        $locale = $manifest['locale'] ?? [];
        self::assertArrayHasKey('default', $locale);
        self::assertArrayHasKey('available', $locale);
        self::assertIsString($locale['default']);
        self::assertContains($locale['default'], $locale['available']);
    }

    public function testRouteObjectsCarryTheNormedFields(): void
    {
        $manifest = self::manifest();
        self::assertNotEmpty($manifest['routes']);
        foreach ($manifest['routes'] as $route) {
            foreach (['url', 'file', 'source', 'kind', 'locale', 'status'] as $field) {
                self::assertArrayHasKey($field, $route, "a route object is missing: {$field}");
            }
            self::assertContains($route['kind'], ['page', 'entry']);
            self::assertSame('published', $route['status']);
        }
    }

    public function testCollectionObjectsCarryNameFieldsEntries(): void
    {
        $manifest = self::manifest();
        foreach ($manifest['collections'] as $collection) {
            self::assertArrayHasKey('name', $collection);
            self::assertArrayHasKey('fields', $collection);
            self::assertArrayHasKey('entries', $collection);
            self::assertIsArray($collection['fields']);
            self::assertIsInt($collection['entries']);
        }
    }

    public function testMediaObjectsCarryPathHashBytesAltUsedBy(): void
    {
        $manifest = self::manifest();
        foreach ($manifest['media'] as $media) {
            foreach (['path', 'sha256', 'bytes', 'alt', 'used_by'] as $field) {
                self::assertArrayHasKey($field, $media, "a media object is missing: {$field}");
            }
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $media['sha256']);
            self::assertIsArray($media['used_by']);
        }
    }

    public function testUrlMapObjectsCarryFromAndTo(): void
    {
        $manifest = self::manifest();
        self::assertNotEmpty($manifest['url_map'], 'the URL map exists to be reproduced — v1 carries one');
        foreach ($manifest['url_map'] as $alias) {
            self::assertArrayHasKey('from', $alias);
            self::assertArrayHasKey('to', $alias);
        }
    }

    public function testTheLossListIsNonEmptyAndNamesEveryDynamicFeature(): void
    {
        $manifest = self::manifest();
        self::assertNotEmpty($manifest['lossy'], 'lossy is mandatory — a profile that loses
nothing says so by losing less, but v1 loses the list below');
        $joined = implode("\n", $manifest['lossy']);
        foreach (['search', 'forms', 'users', 'api-tokens', 'webhooks', 'password-gate', 'panel-editing'] as $feature) {
            self::assertStringContainsString($feature, $joined,
                "the exhaustive public-profile loss list is missing: {$feature}");
        }
    }

    public function testTheManifestNeverCarriesSecrets(): void
    {
        $raw = (string) file_get_contents(__DIR__ . '/../fixtures/exit/manifest-v1.example.json');
        foreach (['password_hash', 'api_token', 'secret', 'config.php'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $raw,
                "the manifest never carries secrets — found: {$forbidden}");
        }
    }
}
