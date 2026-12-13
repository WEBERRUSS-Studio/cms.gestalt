<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\ExtensionRemoveCommand;

require_once __DIR__ . '/ExtensionCommandTestBase.php';

/**
 * ext:remove — the removal door (EXTUX-02/03, Decision 0059).
 *
 * Destructive, so the confirm asks for the slug retyped and a pipe gets a
 * refusal that points at --yes — never silence. The delete runs the
 * lifecycle (deactivate, backup, settings, hook, tree); the state lives in
 * the backup, and the command says so.
 */
final class ExtensionRemoveCommandTest extends ExtensionCommandTestBase
{
    public function testAnInvalidSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionRemoveCommand($this->manager()), 'ext:remove', 'UPPER_Case');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('kebab-case', $err);
    }

    public function testANotInstalledSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionRemoveCommand($this->manager()), 'ext:remove', 'ghost');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not installed', $err);
    }

    public function testAPipeIsRefusedAndNothingIsDeleted(): void
    {
        $dir = $this->writeExtension('alpha');

        [$exit, , $err] = $this->runCli(
            new ExtensionRemoveCommand($this->manager()),
            'ext:remove',
            'alpha'
            // no --yes; stdin is not a tty in the suite — ask() answers null
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('nothing removed', $err);
        $this->assertStringContainsString('--yes', $err);
        $this->assertFileExists($dir . '/extension.json');
        $this->assertStringNotContainsString('Extension removed', $this->logContents());
    }

    public function testYesRemovesTheTreeAndLogsTheStateBackup(): void
    {
        $dir = $this->writeExtension('alpha', [], true);

        [$exit, $out] = $this->runCli(
            new ExtensionRemoveCommand($this->manager()),
            'ext:remove',
            'alpha',
            '--yes'
        );

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('deleted successfully', $out);
        // The state-backup note is part of the answer (E3's recovery story).
        $this->assertStringContainsString('backup', strtolower($out));
        $this->assertFileDoesNotExist($dir);
        $this->assertStringContainsString('Extension removed', $this->logContents());
        // The backup landed beside the instance root, as the lifecycle puts it.
        $this->assertDirectoryExists($this->tmp . '/.backups/extensions');
        $settings = json_decode((string) file_get_contents($this->extensionsDir . '/.settings.json'), true);
        $this->assertArrayNotHasKey('alpha', $settings ?: []);
    }

    public function testRemovingAnActiveExtensionDeactivatesFirst(): void
    {
        $dir = $this->writeExtension('alpha');
        $manager = $this->manager();
        $this->assertTrue($manager->activate('alpha')['success']);

        [$exit] = $this->runCli(new ExtensionRemoveCommand($manager), 'ext:remove', 'alpha', '--yes');

        $this->assertSame(0, $exit);
        $this->assertFileDoesNotExist($dir);
        // The lifecycle logged the deactivation cascade before the removal.
        $this->assertStringContainsString('Extension removed', $this->logContents());
    }
}
