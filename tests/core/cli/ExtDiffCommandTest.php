<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\ExtDiffCommand;

require_once __DIR__ . '/ExtensionCommandTestBase.php';

/**
 * ext:diff — the promotion-safety comparison (STG-03).
 *
 * Two installation trees in, slug/version/activation drift out: exit 0 when
 * the trees agree, 1 on any drift, 2 on a missing directory or short usage.
 * The JSON shape is the agent interface: stable keys, booleans as booleans,
 * both sides' values side by side.
 */
final class ExtDiffCommandTest extends ExtensionCommandTestBase
{
    private string $other = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = $this->tmp . '/extensions-b';
        mkdir($this->other, 0755, true);
    }

    public function testIdenticalTreesReportNoDrift(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('alpha', [], false, $this->other);

        [$exit, $out] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir, $this->other);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('No drift', $out);
    }

    public function testVersionDriftIsNamedAndFails(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('alpha', ['version' => '1.1.0'], false, $this->other);

        [$exit, $out] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir, $this->other);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('version:   alpha 1.0.0 -> 1.1.0', $out);
    }

    public function testActivationDriftIsNamedAndFails(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('alpha', [], false, $this->other);
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            (string) json_encode(['alpha' => ['activated' => true]])
        );

        [$exit, $out] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir, $this->other);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('activated: alpha active -> inactive', $out);
    }

    public function testSlugsOnlyOnOneSideAreListed(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('beta', [], false, $this->other);

        [$exit, $out] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir, $this->other);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('only in a: alpha', $out);
        $this->assertStringContainsString('only in b: beta', $out);
    }

    public function testTheJsonShapeIsTheAgentInterface(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('alpha', ['version' => '1.1.0'], false, $this->other);
        $this->writeExtension('beta', [], false, $this->other);

        [$exit, $out] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir, $this->other, '--json');

        $this->assertSame(1, $exit);
        $json = json_decode($out, true);
        $this->assertIsArray($json);
        $this->assertSame(
            ['a', 'b', 'drift', 'only_in_a', 'only_in_b', 'changed'],
            array_keys($json)
        );
        $this->assertTrue($json['drift']);
        $this->assertSame(['beta'], $json['only_in_b']);
        $this->assertSame([], $json['only_in_a']);
        $this->assertSame([
            [
                'slug' => 'alpha',
                'version_a' => '1.0.0',
                'version_b' => '1.1.0',
                'activated_a' => false,
                'activated_b' => false,
            ],
        ], $json['changed']);
    }

    public function testAJsonRunOnIdenticalTreesExitsZeroWithDriftFalse(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('alpha', [], false, $this->other);

        [$exit, $out] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir, $this->other, '--json');

        $this->assertSame(0, $exit);
        $this->assertFalse(json_decode($out, true)['drift']);
    }

    public function testAMissingDirectoryIsAUsageFailureNotADrift(): void
    {
        [$exit, $out, $err] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir, $this->tmp . '/nowhere');

        $this->assertSame(2, $exit);
        $this->assertStringContainsString('extension directory not found', $out . $err);
    }

    public function testShortUsageIsRefused(): void
    {
        [$exit, $out, $err] = $this->runCli(new ExtDiffCommand(), 'ext:diff', $this->extensionsDir);

        $this->assertSame(2, $exit);
        $this->assertStringContainsString('usage: ext:diff', $out . $err);
    }
}
