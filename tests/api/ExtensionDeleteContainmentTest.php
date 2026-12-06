<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Extension deletion must compare whole path segments.
 *
 * api/extensions/delete.php guarded its backup-and-delete with
 *
 *     strpos($realExtensionPath, $realExtensionsDir) !== 0
 *
 * — the bare-prefix form that security audit 2026-11-28 (finding 3) removed
 * from the files endpoints: with root <parent>/extensions it also accepts a
 * sibling whose name merely starts with the root name, such as
 * <parent>/extensions-backup, so an extension directory resolving into such a
 * sibling passes the check and gets recursive-deleted. Reachability is
 * narrower than finding 3's (admin-only, and it needs a relocated or symlinked
 * extension directory to resolve outside), which is why it survived that audit;
 * the PILLAR-07 investigation found it while moving the endpoint's logic behind
 * ExtensionManager::delete().
 *
 * The tripwire scans the endpoint and the manager together, because the
 * containment moves between them (PILLAR-07 subtask 2): at least one of the
 * two must carry the segment-comparing helper, and neither may carry the
 * bare-prefix form.
 */
final class ExtensionDeleteContainmentTest extends TestCase
{
    /** @return list<string> */
    private static function sources(): array
    {
        $root = dirname(__DIR__, 2);

        return [
            'api/extensions/delete.php' => (string) file_get_contents($root . '/api/extensions/delete.php'),
            'core/extensions/extension-manager.php' => (string) file_get_contents($root . '/core/extensions/extension-manager.php'),
        ];
    }

    public function testNoExtensionDeletionPathComparesContainmentWithABarePrefix(): void
    {
        $violations = [];
        foreach (self::sources() as $relative => $source) {
            if (preg_match('/strpos\(\s*\$real[A-Za-z_]*\s*,\s*\$real/', $source)) {
                $violations[] = $relative;
            }
        }

        $this->assertSame([], $violations,
            'extension containment compared with a bare prefix: ' . implode(', ', $violations));
    }

    public function testTheSegmentComparingHelperGuardsExtensionDeletion(): void
    {
        $carriesHelper = false;
        foreach (self::sources() as $source) {
            if (str_contains($source, 'PathValidator::isInsideRoot(')) {
                $carriesHelper = true;
            }
        }

        $this->assertTrue($carriesHelper,
            'neither the endpoint nor the manager compares extension containment with PathValidator::isInsideRoot(');
    }
}