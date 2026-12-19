<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Required CI jobs must not turn a missing analysis tool into a green run.
 */
final class CiFailClosedTest extends TestCase
{
    private string $workflow;

    protected function setUp(): void
    {
        $this->workflow = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/ci.yml');
    }

    public function testPhpstanMissingAnalyzerFailsClosed(): void
    {
        $guard = '          if [ ! -x vendor/bin/phpstan ]; then' . "\n"
            . '            echo "::error::PHPStan missing after composer install"' . "\n"
            . '            exit 1' . "\n"
            . '          fi';

        $this->assertSame(1, substr_count($this->workflow, $guard));
        $this->assertSame(
            1,
            substr_count($this->workflow, 'if [ ! -x vendor/bin/phpstan ]; then'),
            'the PHPStan job must have only one missing-analyzer branch'
        );
        $this->assertStringNotContainsString('::warning::PHPStan missing', $this->workflow);
    }

    public function testRequiredRunsNameCandidateAndInvocation(): void
    {
        $this->assertSame(
            3,
            substr_count($this->workflow, 'echo "Candidate revision: $(git rev-parse HEAD)"'),
            'PHPUnit, coverage and PHPStan must each identify the candidate'
        );
        $this->assertStringContainsString(
            'echo "Running PHPStan: vendor/bin/phpstan analyse --no-progress --memory-limit=512M"',
            $this->workflow
        );
        $this->assertStringContainsString(
            'echo "Running PHPUnit: php vendor/bin/phpunit"',
            $this->workflow
        );
        $this->assertStringContainsString(
            'echo "Running PHPUnit coverage: php -d pcov.enabled=1 vendor/bin/phpunit"',
            $this->workflow
        );
    }

    public function testPhpunitJobsRefuseAMissingRunner(): void
    {
        $guard = '          if [ ! -x vendor/bin/phpunit ]; then' . "\n"
            . '            echo "::error::PHPUnit missing after composer install"' . "\n"
            . '            exit 1' . "\n"
            . '          fi';

        $this->assertSame(
            2,
            substr_count($this->workflow, $guard),
            'both the test and coverage jobs need an explicit missing-runner guard'
        );
    }
}
