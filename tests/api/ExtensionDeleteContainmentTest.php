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
 * The tripwire scans the manager and the lifecycle together, because the
 * containment moved between them (PILLAR-07 subtask 2): at least one of the
 * two must carry the segment-comparing helper, and neither may carry the
 * bare-prefix form — since the wiring landed the manager carries the
 * comparison, and the operator channel's ext:remove rides it.
 *
 * GODFILE-11 moved the lifecycle transitions (delete() included) to
 * core/extensions/extension-lifecycle.php behind the manager's zero-substitution
 * trait — the pin follows the code: the scan covers the trait file that now
 * carries delete() and its containment, the rule does not move.
 *
 * EXTUX-04 (Decision 0059) retired the panel's delete door
 * (api/extensions/delete.php): the tripwire stays for the manager and the
 * lifecycle, which the operator channel's ext:remove rides — the deletion
 * path the audit finding described still exists, its URL door does not.
 */
final class ExtensionDeleteContainmentTest extends TestCase
{
    /** @return list<string> */
    private static function sources(): array
    {
        $root = dirname(__DIR__, 2);

        return [
            'core/extensions/extension-manager.php' => (string) file_get_contents($root . '/core/extensions/extension-manager.php'),
            'core/extensions/extension-lifecycle.php' => (string) file_get_contents($root . '/core/extensions/extension-lifecycle.php'),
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
            'neither the manager nor the lifecycle compares extension containment with PathValidator::isInsideRoot(');
    }
}