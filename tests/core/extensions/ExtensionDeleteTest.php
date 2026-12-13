<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use gestalt\ExtensionManager;

/**
 * ExtensionManager::delete() — the deletion lifecycle behind the retired
 * api/extensions/delete.php (PILLAR-07 subtask 2) and today's
 * `cli/gestalt ext:remove` (EXTUX-04, Decision 0059).
 *
 * What the endpoint used to carry inline, in order: slug shape -> discovery ->
 * deactivate -> containment -> backup -> uninstall (settings, hook, event) ->
 * recursive file deletion -> retention cleanup -> the message. These tests pin
 * the pieces that decide an operator's outcome: the extension tree and its
 * settings are gone, the backup exists and is named in the message, unknown
 * slugs answer 404, and a path resolving outside the extensions directory —
 * the relocated or symlinked extension of security-audit finding 3 — is
 * refused with 400 and the outside tree survives the refusal.
 *
 * Isolation pattern as in ExtensionLifecycleHookTest: a reflection-built
 * manager with the three path properties injected into a scratch instance
 * directory, so discovery, settings and backups never touch the repository.
 * Backups land beside the extensions dir (its dirname), inside the scratch
 * instance, and tearDown removes the whole tree.
 */
final class ExtensionDeleteTest extends TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';
    private string $settingsFile = '';
    private string $slug = '';

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-extdelete-' . uniqid();
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->settingsFile = $this->extensionsDir . '/.settings.json';

        // Kebab-case: the slug gate refuses every other shape.
        $this->slug = 'doomed-' . substr(md5(uniqid('', true)), 0, 6);

        $extDir = $this->extensionsDir . '/' . $this->slug;
        mkdir($extDir . '/runtime', 0777, true);
        file_put_contents($extDir . '/extension.json', json_encode([
            'name' => 'Doomed',
            'slug' => $this->slug,
            'version' => '1.0.0',
            // <= core version: keeps any compatibility gate out of the way.
            'minimum_cms_version' => '0.1.0',
        ]));
        file_put_contents($extDir . '/runtime/config.json', '{"enabled":true}');
        file_put_contents($extDir . '/index.php', "<?php\n");
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->instanceDir);
    }

    public function testDeleteRemovesTheExtensionTree(): void
    {
        $result = $this->manager()->delete($this->slug);

        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(200, $result['status']);
        $this->assertFileDoesNotExist($this->extensionsDir . '/' . $this->slug);
        // The recursive part: the runtime subdirectory went with it.
        $this->assertFileDoesNotExist($this->extensionsDir . '/' . $this->slug . '/runtime/config.json');
    }

    public function testDeleteReportsTheBackupItCreated(): void
    {
        $result = $this->manager()->delete($this->slug);

        $this->assertTrue($result['success'], $result['message']);
        $this->assertStringContainsString('Extension deleted successfully.', $result['message']);
        $this->assertStringContainsString('Backup created at', $result['message']);

        $backupDir = $this->instanceDir . '/.backups/extensions';
        $backups = glob($backupDir . '/' . $this->slug . '_*') ?: [];
        $this->assertCount(1, $backups, 'exactly one backup of the deleted extension');

        // The backup is a real copy of the tree, not an empty directory.
        $this->assertFileExists($backups[0] . '/extension.json');
        $this->assertFileExists($backups[0] . '/runtime/config.json');
    }

    public function testDeleteRemovesTheSettings(): void
    {
        $manager = $this->manager();
        $manager->updateSettings($this->slug, ['color' => 'blue']);
        $this->assertStringContainsString(
            $this->slug,
            (string) file_get_contents($this->settingsFile),
            'precondition: the settings file carries the extension'
        );

        $result = $manager->delete($this->slug);

        $this->assertTrue($result['success'], $result['message']);
        $raw = is_file($this->settingsFile) ? (string) file_get_contents($this->settingsFile) : '';
        $this->assertStringNotContainsString($this->slug, $raw, 'uninstall() removes the settings entry');
    }

    public function testDeleteAnswers404ForAnUnknownSlug(): void
    {
        $result = $this->manager()->delete('ghost-ext');

        $this->assertFalse($result['success']);
        $this->assertSame(404, $result['status']);
        $this->assertSame('Extension not found.', $result['message']);
    }

    public function testDeleteRefusesAnEmptyOrNonKebabSlug(): void
    {
        $manager = $this->manager();

        $empty = $manager->delete('');
        $this->assertSame(400, $empty['status']);
        $this->assertSame('Extension slug is required.', $empty['message']);

        $bad = $manager->delete('Bad_Slug');
        $this->assertSame(400, $bad['status']);
        $this->assertSame('Invalid extension slug. Must be kebab-case.', $bad['message']);
    }

    public function testDeleteRefusesASymlinkThatEscapesTheExtensionsDir(): void
    {
        // The finding-3 shape: a discovered extension whose directory resolves
        // outside the extensions dir. The endpoint's bare prefix let "a" pass
        // inside "ab"; segment comparison refuses it here.
        mkdir($this->instanceDir . '/outside', 0777, true);
        file_put_contents($this->instanceDir . '/outside/extension.json', json_encode([
            'name' => 'Sneaky',
            'slug' => 'sneaky',
            'version' => '1.0.0',
        ]));
        symlink($this->instanceDir . '/outside', $this->extensionsDir . '/sneaky');

        $result = $this->manager()->delete('sneaky');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid extension path.', $result['message']);
        // The tree outside survives the refusal — nothing was backed up or deleted.
        $this->assertFileExists($this->instanceDir . '/outside/extension.json');
    }

    private function manager(): ExtensionManager
    {
        $reflection = new ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->settingsFile,
            'userStateFile' => $this->instanceDir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}