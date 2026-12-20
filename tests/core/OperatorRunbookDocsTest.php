<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * OPR-20 — the operator runbook describes the doctor behavior it ships.
 */
final class OperatorRunbookDocsTest extends TestCase
{
    public function testSchedulingAndLogVolumeBehaviorIsDocumented(): void
    {
        $runbook = (string) file_get_contents(BASE_PATH . '/docs/operator-runbook.md');

        foreach ([
            'unparseable publish_at',
            'YYYY-MM-DDTHH:MM',
            'doctor.log_warn_mb',
            '100 MiB',
            'largest',
            'php cli/gestalt doctor',
            '../site/config.example.php',
        ] as $needle) {
            $this->assertStringContainsString($needle, $runbook, "the runbook must name {$needle}");
        }

        $config = (string) file_get_contents(BASE_PATH . '/site/config.example.php');
        $this->assertStringContainsString("'doctor'", $config);
        $this->assertStringContainsString("'log_warn_mb'", $config);
    }

    public function testDocumentedDoctorCommandsAreInTheShippedRegistry(): void
    {
        $commands = require BASE_PATH . '/cli/bootstrap.php';
        $runbook = (string) file_get_contents(BASE_PATH . '/docs/operator-runbook.md');

        foreach (['doctor', 'publish:scheduled'] as $name) {
            $this->assertContains($name, $commands->names());
            $this->assertStringContainsString('php cli/gestalt ' . $name, $runbook);
        }
    }
}
