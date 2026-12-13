<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\ExtensionDeactivateCommand;

require_once __DIR__ . '/ExtensionCommandTestBase.php';

/**
 * ext:deactivate — the incident command (EXTUX-02/03, Decision 0059).
 *
 * No confirm: stopping code is the safe direction, and this is the only door
 * (the panel customer has no toggle at all). Success logs (E7).
 */
final class ExtensionDeactivateCommandTest extends ExtensionCommandTestBase
{
    public function testAnInvalidSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionDeactivateCommand($this->manager()), 'ext:deactivate', 'Nope_1');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('kebab-case', $err);
    }

    public function testANotInstalledSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionDeactivateCommand($this->manager()), 'ext:deactivate', 'ghost');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    public function testDeactivateStopsAnActiveExtensionAndLogs(): void
    {
        $this->writeExtension('alpha');
        $manager = $this->manager();
        $this->assertTrue($manager->activate('alpha')['success']);

        [$exit, $out] = $this->runCli(new ExtensionDeactivateCommand($manager), 'ext:deactivate', 'alpha');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('deactivated', $out);
        $this->assertStringContainsString('Extension deactivated', $this->logContents());
        $settings = json_decode((string) file_get_contents($this->extensionsDir . '/.settings.json'), true);
        $this->assertFalse((bool) ($settings['alpha']['activated'] ?? false));
    }

    public function testDeactivatingAnInactiveExtensionIsRefused(): void
    {
        $this->writeExtension('alpha');

        [$exit, , $err] = $this->runCli(
            new ExtensionDeactivateCommand($this->manager()),
            'ext:deactivate',
            'alpha'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not activated', $err);
        $this->assertStringNotContainsString('Extension deactivated', $this->logContents());
    }
}
