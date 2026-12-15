<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The generated permission catalogue (API-04, Decision 0092 §5's posture:
 * the permission names are code-only today — the catalogue is the integrator's
 * first read of what the API can be asked to do).
 *
 * The house generated-docs pattern (ApiOpenApiDocsTest's): the artifact under
 * docs/ is generated, never hand-written, and the drift pin regenerates and
 * byte-compares — the catalogue and the gate cannot drift. One more arm: the
 * catalogue must carry EVERY name the gate holds, read from the gate's own
 * source independently of the builder — a builder that silently drops a name
 * reddens here too.
 *
 * Static scan throughout — no live install config (the QUALITY-60 posture).
 */
final class ApiPermissionsCatalogTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const CATALOG = self::ROOT . '/docs/api/permissions.md';

    private const BUILDER = self::ROOT . '/tests/fixtures/api/build-permissions-catalog.php';

    /** @return string the builder's current answer */
    private function built(): string
    {
        $out = [];
        $exit = 0;
        exec('php ' . escapeshellarg(self::BUILDER) . ' 2>&1', $out, $exit);
        self::assertSame(0, $exit, "the builder must exit clean:\n" . implode("\n", $out));

        return implode("\n", $out) . "\n";
    }

    public function testTheCommittedCatalogueIsTheBuildersCurrentAnswer(): void
    {
        $committed = (string) file_get_contents(self::CATALOG);

        $this->assertSame(
            $this->built(),
            $committed,
            'docs/api/permissions.md is generated — regenerate it with: '
            . '(php tests/fixtures/api/build-permissions-catalog.php > docs/api/permissions.md)'
        );
    }

    public function testTheCatalogueCarriesEveryNameTheGateHolds(): void
    {
        // The gate's own source, read independently of the builder.
        require_once self::ROOT . '/core/security/auth-permissions.php';
        $gate = new class {
            use \gestalt\AuthPermissions;
        };

        $catalogue = (string) file_get_contents(self::CATALOG);
        foreach ($gate->availableRoles() as $role) {
            foreach ($gate->getPermissions($role) as $permission) {
                $this->assertStringContainsString(
                    '`' . $permission . '`',
                    $catalogue,
                    "the catalogue must carry every name the gate holds: {$permission} ({$role})"
                );
            }
        }
    }

    public function testTheGuideLinksTheCatalogue(): void
    {
        $guide = (string) file_get_contents(self::ROOT . '/docs/developer-guide.md');

        $this->assertStringContainsString(
            'docs/api/permissions.md',
            $guide,
            'the catalogue is linked from the API docs — an integrator finds it where the wire is explained'
        );
    }
}