<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\Updater;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What an update package may overwrite, and what it may never touch.
 *
 * The failure this pins is not a missed file — it is a live installation whose
 * own state is replaced by the build host's. Measured 2026-11-26: the first
 * 0.1.0 artifact carried extensions/password/runtime/config.json (the frontend
 * gate's password_hash) and extensions/.settings.json, because the build copied
 * directories off the filesystem instead of asking git. Had that artifact been
 * published, every install that updated would have swapped its gate credential
 * for the build machine's, with the manifest signature and the package hash both
 * verifying. The updater's protection list was the last thing standing between
 * that build and those installs, and it did not cover those paths.
 *
 * Both directions are asserted on purpose. A test that only checked the
 * protected side would stay green if the list grew until the updater shipped
 * nothing — a release that updates no files looks identical to a successful one.
 */
class UpdaterUserOwnedTest extends TestCase
{
    /**
     * Paths that belong to the installation. An update must skip every one of them.
     *
     * @return array<string, array{string}>
     */
    public static function installationState(): array
    {
        return [
            'page content' => ['content/01.home/index.md'],
            'collection entry' => ['content/collections/news/2026-11-25.news.md'],
            'issued api tokens' => ['content/api_tokens.json'],
            'uploaded media' => ['uploads/3183_22a_f1.jpg'],
            'live site config' => ['site/config.php'],
            'environment overrides' => ['.env'],
            'runtime cache' => ['.cache/entry_cases.cache'],
            'log files' => ['.logs/2026-11.log'],
            'rate limit state' => ['.cache/rate_limits/.cleanup'],
            'extension activation state' => ['extensions/.settings.json'],
            'extension runtime config' => ['extensions/password/runtime/config.json'],
            // PILLAR-06 subtask 3, Decision 0025 in one sentence: an update never
            // writes an installation's state — into extensions OR into modules.
            // A module may keep merged runtime config exactly like the gate does.
            'module runtime config' => ['modules/content/runtime/config.json'],
            // the same path written by a Windows-side packer: the predicate
            // normalizes separators before it compares
            'backslash separators' => ['site\\config.php'],
        ];
    }

    /**
     * Release content. An update must be able to write every one of these —
     * over-protection would ship a release that updates nothing.
     *
     * @return array<string, array{string}>
     */
    public static function releaseContent(): array
    {
        return [
            'frontend entry' => ['index.php'],
            'core class' => ['core/extensions/extension.php'],
            'panel script' => ['panel/js/app.js'],
            'site template' => ['site/templates/home.php'],
            // the example config ships and updates; only the live one is protected
            'example site config' => ['site/config.example.php'],
            // the tracked default of the gate extension must update — only its
            // runtime/ override is the installation's
            'bundled extension default config' => ['extensions/password/config.json'],
            'bundled extension manifest' => ['extensions/hello-world/extension.json'],
            // first-party modules ship inside the release (Decision 0025, 0031 § 4),
            // so their tracked files update like any release file — only a module's
            // own runtime/ is the installation's
            'bundled module manifest' => ['modules/content/module.json'],
            'bundled module source' => ['modules/content/src/entries/collection.php'],
            'uploads guard file' => ['uploads/.htaccess'],
        ];
    }

    #[DataProvider('installationState')]
    public function testInstallationStateIsNeverOverwritten(string $path): void
    {
        $this->assertTrue(
            Updater::instance()->isUserOwnedFile($path),
            "an update package must not overwrite the installation's own file: {$path}"
        );
    }

    #[DataProvider('releaseContent')]
    public function testReleaseContentIsWrittenByAnUpdate(string $path): void
    {
        $this->assertFalse(
            Updater::instance()->isUserOwnedFile($path),
            "an update package must be able to update this release file: {$path}"
        );
    }

    /**
     * `content/` is protected whole, so a release never writes content on update.
     *
     * Stated as a test because it is a consequence installers will ask about: new
     * default content in a later release does not arrive by update. Skipping the
     * tree is the only rule that cannot destroy a customer's pages.
     */
    public function testNewDefaultContentDoesNotArriveByUpdate(): void
    {
        $this->assertTrue(Updater::instance()->isUserOwnedFile('content/collections/team/_config.yml'));
    }
}
