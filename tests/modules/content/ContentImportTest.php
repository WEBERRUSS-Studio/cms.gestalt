<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use PHPUnit\Framework\TestCase;

/**
 * v1.3 TASK-16 — the content-import seam.
 *
 * Naming correction recorded against the row's sketch: the product already
 * has a "migration" — core/update/migrator.php migrates THIS installation
 * between versions. Importing foreign content is a different act, so the
 * seam speaks `import`: interface `ContentImporter`, registry
 * `ImportRegistry`, door `cli/gestalt import` (the row's `make:plugin`
 * → `make:extension` precedent, Decision 0031 vocabulary again).
 *
 * Placement: the content module, not core/migrations — importers call the
 * content domain, and Core may not name domain work (Decision 0031).
 *
 * The seam exists so a package can add an importer (a Contentful or CSV
 * reader) without a core change — a test registers a foreign importer and
 * the registry answers it.
 */
final class ContentImportTest extends TestCase
{
    public function testTheBuiltInImportersArePresentByName(): void
    {
        \gestalt\ImportRegistry::registerBuiltins();

        $names = \gestalt\ImportRegistry::names();
        $this->assertContains('wordpress', $names);
        $this->assertContains('txt', $names);
    }

    public function testAnUnknownImporterIsNullNotNullAMagicEmptyOne(): void
    {
        $this->assertNull(\gestalt\ImportRegistry::get('does-not-exist'));
    }

    public function testAPackageSeamRegistersAForeignImporter(): void
    {
        \gestalt\ImportRegistry::register(new class implements \gestalt\ContentImporter {
            public function getName(): string
            {
                return 'seam-probe';
            }

            public function getDescription(): string
            {
                return 'Test importer standing in for a package.';
            }

            public function validateConfig(array $config): array
            {
                return [];
            }

            public function import(array $config): array
            {
                return [];
            }
        });

        $importer = \gestalt\ImportRegistry::get('seam-probe');
        $this->assertNotNull($importer);
        $this->assertSame('Test importer standing in for a package.', $importer->getDescription());
    }

    public function testBuiltinsRegisterIdempotently(): void
    {
        \gestalt\ImportRegistry::registerBuiltins();
        \gestalt\ImportRegistry::registerBuiltins();

        // Re-registration must not stack copies or drop the seam importer.
        $this->assertContains('seam-probe', \gestalt\ImportRegistry::names());
        $this->assertSame(
            count(array_unique(\gestalt\ImportRegistry::names())),
            count(\gestalt\ImportRegistry::names())
        );
    }
}
