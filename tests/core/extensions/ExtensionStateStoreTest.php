<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ExtensionStateStore;
use gestalt\tests\TestCase;

/**
 * The activation-state persistence seam, split out of `ExtensionManager`
 * (QUALITY-08 split #2 — same class as the backup split, pure move).
 *
 * The seam is the FILE IO of the two state files (global activation settings,
 * per-user state): read shapes that must survive unreadable/corrupt files
 * (C39 — one SELinux-labelled settings file once took down every endpoint),
 * and the atomic-write shapes (C19 — temp file in the target's own directory).
 * The POLICY on top of the IO (merge semantics, multi-user fallback) stays in
 * the manager — it changes for activation reasons, not storage reasons.
 *
 * `ExtensionDeleteTest`, `ExtensionSettingsReadTest` and the activation tests
 * pin this IO end to end already; they run UNCHANGED across the move (that is
 * the characterization net). This file covers the seam directly: a corrupt
 * read degrades to "nothing activated", a write leaves no stray temp file,
 * the two files keep their shapes.
 */
final class ExtensionStateStoreTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/q08-store-' . uniqid();
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    public function testMissingUnreadableAndCorruptSettingsAllReadAsNothingActivated(): void
    {
        $store = $this->store($this->dir . '/.settings.json');

        $this->assertSame([], $store->readSettings(), 'no file is not an error — it is "nothing activated"');

        file_put_contents($this->dir . '/.settings.json', 'not json at all');
        $this->assertSame([], $store->readSettings(), 'a corrupt file must degrade, never throw');

        $unreadable = $this->dir . '/.settings.json';
        chmod($unreadable, 0000);
        if (!is_readable($unreadable)) {
            $this->assertSame(
                [],
                $store->readSettings(),
                'an unreadable file reads as "nothing activated" (C39) — the endpoint surface stays alive'
            );
        }
        chmod($unreadable, 0644);
    }

    public function testSettingsSurviveRoundTripAndLeaveNoStrayTempFile(): void
    {
        $store = $this->store($this->dir . '/.settings.json');
        $store->writeSettings(['demo' => ['activated' => true]]);

        $decoded = json_decode((string) file_get_contents($this->dir . '/.settings.json'), true);
        $this->assertSame(['demo' => ['activated' => true]], $decoded);

        $stray = array_values(array_filter(
            scandir($this->dir) ?: [],
            static fn (string $e): bool => $e !== '.settings.json'
                && (str_starts_with($e, '.settings.') || str_starts_with($e, '.atomic_'))
        ));
        $this->assertSame([], $stray, 'the atomic write renames its temp file — nothing is left behind (C19)');
    }

    public function testUserStateRoundTripsThroughItsOwnFile(): void
    {
        $store = $this->store($this->dir . '/.settings.json', $this->dir . '/user-state.json');

        $this->assertSame([], $store->readUserState(), 'no user-state file is "no per-user config"');

        $this->assertTrue($store->writeUserState(['demo' => ['default' => true, '7' => false]]));
        $this->assertSame(
            ['demo' => ['default' => true, '7' => false]],
            $store->readUserState(),
            'the per-user map survives its file exactly (fallback policy lives in the manager, not here)'
        );
    }

    public function testWriteSettingsCreatesTheExtensionsDirectoryWhenAbsent(): void
    {
        $missing = $this->dir . '/deeper/extensions';
        $store = new ExtensionStateStore($missing . '/.settings.json', $missing . '/user-state.json');

        $store->writeSettings(['x' => ['activated' => false]]);

        $this->assertFileExists($missing . '/.settings.json');
    }

    public function testTheUserStateWriteCannotBeRedirectedThroughAPredictableTempName(): void
    {
        // QUALITY-80, red first: the per-user writer rolled its own temp name —
        // `<target>.tmp`, fully predictable. The C19 tripwire scans for
        // uniqid() concatenation and cannot see a FIXED suffix: a local user
        // who pre-creates the name as a symlink to a canary gets the write
        // FOLLOWED onto the canary. The seam's tempnam name is unpredictable;
        // the redirect dies with the fixed name.
        $userState = $this->dir . '/user-state.json';
        $canary = $this->dir . '/canary.txt';
        file_put_contents($canary, 'THE CANARY BYTES');
        symlink($canary, $userState . '.tmp');

        $store = $this->store($this->dir . '/.settings.json', $userState);
        $this->assertTrue($store->writeUserState(['demo' => ['default' => true]]));

        $this->assertSame('THE CANARY BYTES', (string) file_get_contents($canary),
            'a pre-created temp symlink must not carry the write');
        $this->assertFalse(is_link($userState),
            'the state file is the file the write made — not a symlink moved into place');
        $this->assertSame(
            ['demo' => ['default' => true]],
            $store->readUserState(),
            'the round trip still works'
        );
    }

    public function testAFailedSettingsWriteLeavesNoTempBehind(): void
    {
        // The failure injection the AtomicWriteTest pattern uses: the target
        // name is taken by a directory — the rename refuses (EISDIR) and the
        // copy fallback refuses too. The writer rides the seam now, and the
        // seam unlinks on every failure path: no temp next to the target.
        $blocked = $this->dir . '/blocked-settings';
        mkdir($blocked, 0777, true);
        mkdir($blocked . '/isdir');

        $store = new ExtensionStateStore($blocked . '/isdir', $blocked . '/user-state.json');
        $store->writeSettings(['demo' => ['activated' => true]]);

        $this->assertSame([], glob($blocked . '/.atomic_*') ?: [],
            'the failed settings write left a temp next to the target');
        $this->assertSame([], glob($blocked . '/.settings.*') ?: [],
            'the failed settings write left a temp next to the target');
        $this->assertDirectoryExists($blocked . '/isdir',
            'the refusal leaves the blocked target in place');
    }

    public function testAFailedUserStateWriteLeavesNoTempBehind(): void
    {
        // The same injection on the per-user door: the seam refuses, the
        // writer answers false, and no temp — neither the seam's nor a fixed
        // `.tmp` — lands next to the target.
        $blocked = $this->dir . '/blocked-state';
        mkdir($blocked, 0777, true);
        mkdir($blocked . '/isdir');

        $store = new ExtensionStateStore($blocked . '/.settings.json', $blocked . '/isdir');
        $this->assertFalse($store->writeUserState(['demo' => ['default' => true]]));

        $this->assertSame([], glob($blocked . '/.atomic_*') ?: [],
            'the failed user-state write left a temp next to the target');
        $this->assertSame([], glob($blocked . '/*.tmp') ?: [],
            'the failed user-state write left a temp next to the target');
    }

    private function store(string $settingsFile, ?string $userStateFile = null): ExtensionStateStore
    {
        return new ExtensionStateStore($settingsFile, $userStateFile ?? $this->dir . '/user-state.json');
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink((string) $item->getPathname());
        }
        @rmdir($dir);
    }
}
