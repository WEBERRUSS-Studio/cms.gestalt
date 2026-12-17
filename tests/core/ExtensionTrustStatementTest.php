<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The extension trust boundary must be stated where it can be read — QUALITY-10.
 *
 * ZIP upload is arbitrary PHP execution by design: no marketplace, no
 * sandbox (Decisions 0006 and 0031 § 5 — the marketplace machinery is
 * deleted, not hidden). That is a deliberate, safe-by-authority choice, but
 * it was only written in decision records nobody reads at the moment of the
 * act. This row made the sentence part of the product: the developer guide
 * states it, the panel says it at the upload confirmation in both locales,
 * and AGENTS.md links it for every agent working in the tree.
 *
 * The test is the tripwire: if any of the three places loses the sentence —
 * a copy edit "simplifies" the confirmation, a docs rewrite drops the bullet
 * — the suite says which one went quiet. It asserts the boundary WORDS
 * (code execution, no sandbox), not one fixed phrasing.
 *
 * EXTUX-04 (Decision 0059) retired the panel's upload door: the lifecycle
 * acts and the install path are the operator channel's (cli/gestalt ext:*).
 * EXTUX-05 re-anchors the sentence on the surface that carries the act
 * today: the developer guide states it, the CLI prompts state it where the
 * operator consents (ext:install — the boundary sentence; ext:activate —
 * the execution note), the panel's operator notice names the server-level
 * boundary in both locales, and AGENTS.md links it for every agent working
 * in the tree. The tripwire follows the surface: it pins the statement
 * where it lives, not one fixed address — and the WORDS (code, sandbox),
 * not one fixed phrasing.
 */
final class ExtensionTrustStatementTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testThePanelStatesTheBoundaryInBothLocales(): void
    {
        foreach (['en', 'de'] as $locale) {
            $translations = json_decode(
                (string) file_get_contents(self::ROOT . "/panel/translations/{$locale}.json"),
                true,
                JSON_THROW_ON_ERROR
            );
            $notice = $translations['extension.managed_by_operator'] ?? '';

            $this->assertNotSame('', $notice, "extension.managed_by_operator missing in {$locale}.json");

            // The boundary the notice states: the lifecycle lives at the
            // server level — the panel is the settings door (EXTUX-04).
            $serverWord = $locale === 'en' ? 'server' : 'Server';
            $this->assertStringContainsString($serverWord, $notice, "the {$locale} notice must name the server-level boundary");
        }
    }

    /**
     * EXTUX-05: the consent moved to the CLI, it did not disappear — the
     * install confirm carries the boundary sentence and the activate
     * confirm carries the execution note. The pins read the prompt surfaces
     * (the BOUNDARY constant and the info calls), never the docblocks, and
     * assert the boundary WORDS, not one fixed phrasing.
     */
    public function testTheCliPromptsCarryTheBoundary(): void
    {
        $install = (string) file_get_contents(self::ROOT . '/cli/commands/ext-install-command.php');
        $activate = (string) file_get_contents(self::ROOT . '/cli/commands/ext-activate-command.php');

        $this->assertMatchesRegularExpression(
            '/\$console->info\(self::BOUNDARY\)/',
            $install,
            'the install confirm must print the boundary sentence'
        );
        $this->assertMatchesRegularExpression(
            "/const BOUNDARY = '([^']+)'/",
            $install,
            'the install command must carry the boundary sentence constant'
        );
        $boundary = preg_match("/const BOUNDARY = '([^']+)'/", $install, $m) === 1 ? $m[1] : '';
        $this->assertStringContainsString('code', $boundary, 'the boundary sentence must say an extension is code');
        $this->assertStringContainsString('sandbox', $boundary, 'the boundary sentence must say there is no sandbox');

        $this->assertMatchesRegularExpression(
            '/\$console->info\([^;]*\bcode\b[^;]*\);/',
            $activate,
            'the activate confirm must tell the operator that activation runs code'
        );
    }

    public function testTheDeveloperGuideStatesTheTrustBoundary(): void
    {
        $guide = (string) file_get_contents(self::ROOT . '/docs/developer-guide.md');

        $this->assertStringContainsString('Install means execution', $guide);
        $this->assertStringContainsString('no sandbox', $guide);
    }

    public function testTheDeveloperGuideCarriesTheServerHardeningGuidance(): void
    {
        // v1.2 TASK-13's shipped half: the trust statement says the product
        // builds no sandbox — the guidance for shrinking the blast radius on
        // the host belongs beside it, in the public guide, not in private
        // notes under .agents/. Measured 2026-12-11: docs/ named neither
        // disable_functions nor open_basedir anywhere; the recommendations
        // existed only in the ops zone’s extension-security note, which never
        // reaches a third-party install (the old publish-path allowlist).
        // Assert the knobs by name — the words an admin greps for — not one
        // fixed paragraph.
        $guide = (string) file_get_contents(self::ROOT . '/docs/developer-guide.md');

        $this->assertStringContainsString('disable_functions', $guide, 'the public guide must name the disable_functions recommendation');
        $this->assertStringContainsString('open_basedir', $guide, 'the public guide must name the open_basedir recommendation');
        $this->assertStringContainsString('php-fpm', strtolower($guide), 'the public guide must name per-pool isolation as the stronger option');
    }

    public function testAgentsMdLinksTheBoundaryForAgents(): void
    {
        $agents = (string) file_get_contents(self::ROOT . '/AGENTS.md');

        $this->assertStringContainsString('arbitrary PHP execution', $agents);
        $this->assertStringContainsString('ExtensionTrustStatementTest', $agents, 'AGENTS.md must point at the guard that keeps the sentence in place');
        // EXTUX-05: the trust line names the anchors the sentence lives on —
        // a line that points at a confirmation dialog that no longer exists
        // is worse than no line.
        $this->assertStringContainsString('ext:install', $agents, 'the trust line must name the CLI prompts');
        $this->assertStringContainsString('ext:activate', $agents);
    }
}
