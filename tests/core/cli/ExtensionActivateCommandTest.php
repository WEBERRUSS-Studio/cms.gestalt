<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\ExtensionActivateCommand;

require_once __DIR__ . '/ExtensionCommandTestBase.php';

/**
 * ext:activate — the toggle that executes code (EXTUX-02/03, Decision 0059).
 *
 * The confirm names the execution; the manager's guard decides compatibility
 * and dependencies — the command never re-decides, it prints the refusal
 * (blockers by name on stderr, exit 1). Success logs (E7).
 */
final class ExtensionActivateCommandTest extends ExtensionCommandTestBase
{
    public function testAnInvalidSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionActivateCommand($this->manager()), 'ext:activate', 'Bad Slug!');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('kebab-case', $err);
    }

    public function testAMissingSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionActivateCommand($this->manager()), 'ext:activate');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('kebab-case', $err);
    }

    public function testANotInstalledSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionActivateCommand($this->manager()), 'ext:activate', 'ghost');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not installed', $err);
    }

    public function testYesActivatesAndLogs(): void
    {
        $this->writeExtension('alpha');

        [$exit, $out] = $this->runCli(
            new ExtensionActivateCommand($this->manager()),
            'ext:activate',
            'alpha',
            '--yes'
        );

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('activated', $out);
        $this->assertStringContainsString('Extension activated', $this->logContents());
        // The activation state is in the temp settings file, not the real one.
        $settings = json_decode((string) file_get_contents($this->extensionsDir . '/.settings.json'), true);
        $this->assertTrue((bool) ($settings['alpha']['activated'] ?? false));
    }

    public function testTheConfirmNamesTheExecutionAndAPipeIsRefused(): void
    {
        $this->writeExtension('alpha');

        [$exit, $out, $err] = $this->runCli(
            new ExtensionActivateCommand($this->manager()),
            'ext:activate',
            'alpha'
            // no --yes; stdin is not a tty in the suite — ask() answers null
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('runs the extension', $out . $err);
        $this->assertStringContainsString('--yes', $err);
        // Refusal means no activation state and no log entry.
        $this->assertStringNotContainsString('Extension activated', $this->logContents());
        $settingsFile = $this->extensionsDir . '/.settings.json';
        $this->assertFileDoesNotExist($settingsFile);
    }

    public function testAnIncompatibleExtensionIsRefusedWithItsReason(): void
    {
        $this->writeExtension('future', ['gestalt_min_version' => '99.0.0']);

        [$exit, , $err] = $this->runCli(
            new ExtensionActivateCommand($this->manager()),
            'ext:activate',
            'future',
            '--yes'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not compatible', $err);
        $this->assertStringContainsString('99.0.0', $err);
    }

    public function testUnmetDependenciesAreNamedOnStderr(): void
    {
        $this->writeExtension('dependent', ['dependencies' => ['ghost-dep' => '>=1.0.0']]);

        [$exit, , $err] = $this->runCli(
            new ExtensionActivateCommand($this->manager()),
            'ext:activate',
            'dependent',
            '--yes'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('ghost-dep', $err);
        $this->assertStringContainsString('Unmet dependency', $err);
    }

    public function testASecondActivationIsRefusedAsAlreadyActivated(): void
    {
        $this->writeExtension('alpha');
        $manager = $this->manager();
        $this->assertTrue($manager->activate('alpha')['success']);

        [$exit, , $err] = $this->runCli(
            new ExtensionActivateCommand($manager),
            'ext:activate',
            'alpha',
            '--yes'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('already activated', $err);
    }
}
