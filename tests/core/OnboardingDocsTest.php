<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-98 residual documentation pins.
 *
 * These are source-text gates for the measured first-hour and public-prose
 * residuals. They deliberately do not claim an installation was verified on
 * an operating system that was not exercised.
 */
final class OnboardingDocsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->root . '/' . $file);
    }

    public function testFreshClonePrerequisitesAreExplicitAndOrdered(): void
    {
        $agents = $this->read('AGENTS.md');
        $this->assertMatchesRegularExpression('/cp \.env\.example \.env.*source \.env/s', $agents);
        $this->assertMatchesRegularExpression('/gh issue create.*git push/s', $agents);
        $this->assertStringContainsString('local commits may come first', $agents);

        $readme = $this->read('README.md');
        $this->assertStringContainsString('create `.backups/` and `.cache/` first', $readme);
        $this->assertStringContainsString('mkdir -p .backups .cache', $readme);
    }

    public function testContributingCarriesTheBrowserFallbackAndAutoloaderExplanation(): void
    {
        $contributing = $this->read('CONTRIBUTING.md');
        $this->assertStringContainsString('npx playwright install chromium', $contributing);
        $this->assertStringContainsString('PSR-4', $contributing);
        $this->assertStringContainsString('nominal', $contributing);
    }

    public function testSkillAndGuardInventoryDescribeTheTrackedTree(): void
    {
        $skill = $this->read('.agents/skills/cms-gestalt-extension/SKILL.md');
        $this->assertMatchesRegularExpression(
            '/docs\/developer-guide\.md[\s\S]*?shipped in this repository/',
            $skill
        );

        $agents = $this->read('.agents/README.md');
        $this->assertStringContainsString('citation exceptions are explicit', $agents);
        $this->assertStringContainsString('path exceptions are empty', $agents);
    }

    public function testCurrentFeatureIndexAndNamedTestCommentsDropStaleIdentifiers(): void
    {
        $this->assertStringNotContainsString('modules/' . 'shop', $this->read('docs/features.md'));
        $this->assertStringNotContainsString('TASK-' . '13', $this->read('tests/core/ExtensionTrustStatementTest.php'));
        $this->assertStringNotContainsString('TASK-' . '14', $this->read('tests/core/RouterTemplateOverrideTest.php'));
    }

    public function testTrashDocumentationDistinguishesTrashFromRevisionHistory(): void
    {
        foreach (['docs/user-guide.md', 'docs/features.md'] as $file) {
            $text = (string) preg_replace('/\s+/', ' ', $this->read($file));

            $this->assertFalse(
                str_contains($text, 'a revision is recorded before a destructive delete'),
                $file . ' must not promise a trash revision that is not written'
            );
            $this->assertTrue(
                str_contains($text, 'Trash does not create a revision'),
                $file . ' must state that Trash creates no revision'
            );
            $this->assertTrue(
                str_contains($text, 'Earlier revisions remain separate in **History** when they exist'),
                $file . ' must distinguish earlier revisions from Trash'
            );
        }
    }

    public function testLiveFilesDoNotNameTheRetiredPublishHelper(): void
    {
        $files = [
            '.gitignore',
            '.htaccess',
            'jest.config.js',
            'tests/core/HtaccessSyntaxTest.php',
            'tests/e2e/lib/config.js',
            'tests/e2eInstanceCopyBoundary.test.js',
        ];
        $retiredScript = 'bin/publish-' . 'github.sh';

        foreach ($files as $file) {
            $this->assertStringNotContainsString($retiredScript, $this->read($file), $file);
        }
    }

    public function testHtaccessCommentNamesTheShippedNginxAssetExceptions(): void
    {
        $htaccess = $this->read('.htaccess');
        $this->assertStringContainsString('/site/js/', $htaccess);
        $this->assertStringContainsString('/site/fonts/', $htaccess);
        $this->assertStringNotContainsString('refuses the whole directory', $htaccess);
    }
}
