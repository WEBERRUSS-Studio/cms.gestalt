<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * Pins the coverage <source> scope in phpunit.xml.dist to the layers that
 * carry the project — ARCH-10.
 *
 * Why this test exists: Decision 0031 moved the content domain from `core/`
 * into `modules/content`, but the coverage report kept scanning `core/` only
 * (and excluded `core/extensions`, `core/helpers.php`, `core/autoloader.php`).
 * A `core/`-only percentage reported as the project's was measuring the
 * foundation while the domain it reports on sat outside the scope — the
 * number could move without any shipped behaviour changing.
 *
 * The scope is a decision, so it is pinned in both directions: dropping one
 * of the three layers from `<include>` fails here, and so does silently
 * pulling one back out through `<exclude>`. `api/` is deliberately not in
 * PHPUnit's scope — its 81 endpoint files are transport whose wire behaviour
 * is pinned by the Playwright suite (tests/e2e/) and whose gate shape is
 * pinned by ApiGateCoverageTest; scoring them at PHPUnit's zero percent would
 * report transport as untested code rather than as an accepted boundary
 * (PILLAR-07 classification). Changing that decision means editing this test
 * — which is the recorded reason the scope needs.
 */
class CoverageScopeTest extends TestCase
{
    /**
     * The layers the coverage report must include, sorted.
     *
     * @var list<string>
     */
    private const EXPECTED_INCLUDES = ['core', 'extensions', 'modules'];

    private static ?SimpleXMLElement $source = null;

    public static function setUpBeforeClass(): void
    {
        $path = dirname(__DIR__, 2) . '/phpunit.xml.dist';
        self::assertFileExists($path);
        $xml = new SimpleXMLElement($path, LIBXML_NOERROR, true);
        self::$source = $xml->source ?? null;
    }

    public function testCoverageScopeIncludesEveryPackageLayer(): void
    {
        $this->assertInstanceOf(SimpleXMLElement::class, self::$source);

        $includes = [];
        foreach (self::$source->include->directory as $node) {
            $includes[] = trim((string) $node);
        }
        sort($includes);

        $this->assertSame(
            self::EXPECTED_INCLUDES,
            $includes,
            'Coverage must report core/, modules/ and extensions/ — the layers the project'
                . ' ships. A core/-only number is the foundation\'s coverage, not the'
                . ' product\'s (ARCH-10).'
        );
    }

    public function testNoLayerIsPulledBackOutOfScopeByAnExclude(): void
    {
        $excludes = [];
        if (isset(self::$source->exclude)) {
            foreach (self::$source->exclude->directory as $node) {
                $excludes[] = trim((string) $node);
            }
            foreach (self::$source->exclude->file as $node) {
                $excludes[] = trim((string) $node);
            }
        }

        // The three historical excludes (core/extensions, core/helpers.php,
        // core/autoloader.php) carried no recorded reason and each layer they
        // name has a mirroring test; an exclude may return only together with
        // an edit of this test, which is where its reason gets recorded.
        $this->assertSame(
            [],
            $excludes,
            'Every <exclude> entry in phpunit.xml.dist must be justified by an edit of this test.'
        );
    }

    public function testApiTransportIsDeliberatelyOutsidePhpUnitCoverage(): void
    {
        $this->assertInstanceOf(SimpleXMLElement::class, self::$source);

        foreach (self::$source->include->directory as $node) {
            $this->assertNotSame(
                'api',
                trim((string) $node),
                'api/ is pinned to stay out of PHPUnit coverage: its endpoints are E2E-tested'
                    . ' wire (tests/e2e) and gate-scanned by ApiGateCoverageTest. Include it'
                    . ' here only with a recorded decision.'
            );
        }
    }
}
