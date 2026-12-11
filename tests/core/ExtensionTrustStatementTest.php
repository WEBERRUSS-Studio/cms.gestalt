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
 */
final class ExtensionTrustStatementTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testTheUploadConfirmationNamesTheBoundaryInBothLocales(): void
    {
        foreach (['en', 'de'] as $locale) {
            $translations = json_decode(
                (string) file_get_contents(self::ROOT . "/panel/translations/{$locale}.json"),
                true,
                JSON_THROW_ON_ERROR
            );
            $confirm = $translations['extension.upload_confirm'] ?? '';

            $this->assertNotSame('', $confirm, "extension.upload_confirm missing in {$locale}.json");
            $this->assertStringContainsString('{name}', $confirm, "the confirmation must still name the package in {$locale}");

            // The boundary, in the language of the locale.
            $codeWord = $locale === 'en' ? 'code' : 'Code';
            $sandboxWord = $locale === 'en' ? 'sandbox' : 'Sandbox';
            $this->assertStringContainsString($codeWord, $confirm, "the {$locale} confirmation must say an extension is code");
            $this->assertStringContainsString($sandboxWord, $confirm, "the {$locale} confirmation must say there is no sandbox");
        }
    }

    public function testTheDeveloperGuideStatesTheTrustBoundary(): void
    {
        $guide = (string) file_get_contents(self::ROOT . '/docs/developer-guide.md');

        $this->assertStringContainsString('Upload means execution', $guide);
        $this->assertStringContainsString('no sandbox', $guide);
    }

    public function testTheDeveloperGuideCarriesTheServerHardeningGuidance(): void
    {
        // v1.2 TASK-13's shipped half: the trust statement says the product
        // builds no sandbox — the guidance for shrinking the blast radius on
        // the host belongs beside it, in the public guide, not in private
        // notes under .agents/. Measured 2026-12-11: docs/ named neither
        // disable_functions nor open_basedir anywhere; the recommendations
        // existed only in .agents/docs/extension-security.md, which never
        // reaches a third-party install (not in bin/publish-paths.txt).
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
    }
}
