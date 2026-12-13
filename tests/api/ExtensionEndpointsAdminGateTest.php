<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Every endpoint under api/extensions/ reads or changes state that runs with
 * full server privileges. The extension audit of 2026-09-22 found
 * upload.php gated on Auth::require() alone, so any logged-in role (author,
 * editor) could push arbitrary PHP through the ZIP pipeline. All sibling
 * endpoints already require the admin permission; this tripwire keeps the
 * set closed instead of letting the next endpoint drift open again.
 *
 * EXTUX-04 (Decision 0059) deleted the lifecycle endpoints (upload,
 * generate, activate, deactivate, delete, user-state) — the glob pins
 * whatever remains (list, settings, show); the rule does not move with the
 * file set.
 */
final class ExtensionEndpointsAdminGateTest extends TestCase
{
    public function testEveryExtensionEndpointRequiresAdmin(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];

        foreach (glob($root . '/api/extensions/*.php') ?: [] as $file) {
            if (!is_file($file) || basename($file) === 'bootstrap.php') {
                continue;
            }

            $source = (string) file_get_contents($file);
            if (!preg_match('/Auth::requirePermission\(\s*[\'"]admin[\'"]\s*\)/', $source)) {
                $missing[] = basename($file);
            }
        }

        $this->assertSame([], $missing, 'extension endpoints without an admin gate: ' . implode(', ', $missing));
    }
}
