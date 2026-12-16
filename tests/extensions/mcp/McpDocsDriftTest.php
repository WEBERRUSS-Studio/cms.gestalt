<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use PHPUnit\Framework\TestCase;

/**
 * MCP-07 — the docs describe the interface that ships.
 *
 * The developer guide's tool table is the human mirror of the live registry;
 * this gate compares the two in both directions, so a tool that exists but is
 * undocumented — or a documented tool that no longer exists — reddens the
 * suite instead of drifting unnoticed (the criterion's "cannot drift from the
 * docs unnoticed"). The table is extracted by its row shape, not by prose
 * matching: every `| \`name\` |` line inside the MCP section.
 *
 * The second half is the claim gate's tripwire: the landing page and the docs
 * index carried future-tense MCP claims ("MCP-ready", "Next: Native MCP
 * integration", "Not built yet", "no MCP interface") while the interface
 * ships. The corrected sentences are the present tense; these markers pin
 * that the correction stays corrected.
 */
final class McpDocsDriftTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** The registry files behind mcp_registry() — function files, no bootstrap. */
    private const REGISTRY_FILES = [
        '/extensions/mcp/tools.php',
        '/extensions/mcp/analysis.php',
        '/extensions/mcp/writes.php',
    ];

    public function testTheDeveloperGuideToolTableIsTheLiveRegistry(): void
    {
        $documented = $this->guideToolNames();
        $registry = $this->registryNames();

        $this->assertSame(
            $registry,
            $documented,
            'the developer-guide tool table and mcp_registry() must agree in both directions'
        );
        $this->assertGreaterThan(0, count($registry), 'the registry is not empty');
    }

    public function testTheSectionNamesNoMcpPermissionBeyondTheUniverse(): void
    {
        $section = $this->guideSection();
        preg_match_all('/`(mcp\.[a-z.]+)`/', $section, $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names);

        $this->assertSame(['mcp.draft.write', 'mcp.read'], $names);
    }

    public function testBothGuidesCarryTheSection(): void
    {
        foreach (['docs/user-guide.md', 'docs/developer-guide.md'] as $doc) {
            $contents = (string) file_get_contents(self::ROOT . '/' . $doc);
            $this->assertStringContainsString(
                '## The MCP editorial interface',
                $contents,
                "{$doc} lost its MCP section"
            );
        }
    }

    public function testTheCorrectedClaimsStayCorrected(): void
    {
        // The landing's future-tense MCP claims, pinned against returning.
        $landing = (string) file_get_contents(self::ROOT . '/extensions/default-design/templates/landing.php');
        $this->assertStringNotContainsString('MCP-ready', $landing);
        $this->assertStringNotContainsString('Next: Native MCP integration', $landing);
        // The docs index's "not built yet" / "no MCP interface" pair.
        $index = (string) file_get_contents(self::ROOT . '/docs/README.md');
        $this->assertStringNotContainsString('Not built yet', $index);
        $this->assertStringNotContainsString('no MCP interface', $index);
        // The claim gate's last two surfaces (MCP-07's DoD names them): the
        // root README and the roadmap stated the interface as unbuilt while
        // it ships — corrected deliberately, pinned against returning.
        $readme = (string) file_get_contents(self::ROOT . '/README.md');
        $this->assertStringNotContainsString('not built yet', $readme);
        $roadmap = (string) file_get_contents(self::ROOT . '/roadmap.md');
        $this->assertStringNotContainsString('nothing ships as MCP until then', $roadmap);
        // QUALITY-85 (2026-12-16): project.md carried the same species — "scoped
        // and planned, not built" while the extension ships and the catalog says
        // "shipped". The surface no gate covered is now covered.
        $project = (string) file_get_contents(self::ROOT . '/project.md');
        $this->assertStringNotContainsString('not built: a **Model Context Protocol', $project);
        $this->assertStringNotContainsString('scoped and planned, not built', $project);
    }

    // ── extraction ───────────────────────────────────────

    /** The MCP section of the developer guide, heading to the next heading. */
    private function guideSection(): string
    {
        $contents = (string) file_get_contents(self::ROOT . '/docs/developer-guide.md');
        $start = strpos($contents, '## The MCP editorial interface');
        $this->assertIsInt($start, 'the developer guide lost its MCP section');
        $rest = substr($contents, $start);
        $end = strpos($rest, "\n## ", 10);
        return $end === false ? $rest : substr($rest, 0, $end);
    }

    /** @return string[] the table's tool names, sorted */
    private function guideToolNames(): array
    {
        $section = $this->guideSection();
        preg_match_all('/^\|\s*`([a-z_]+)`\s*\|/m', $section, $matches);
        $names = $matches[1];
        sort($names);
        return $names;
    }

    /** @return string[] the registry's tool names, sorted */
    private function registryNames(): array
    {
        // QUALITY-70 root 2: load the registry files unconditionally — the
        // old `function_exists('mcp_registry')` lump-guard assumed all three
        // arrive together, but other classes load analysis.php alone, so a
        // reversed-order run reached mcp_registry() with writes.php never
        // loaded (undefined function). require_once is idempotent; the guard
        // bought nothing and lied about the state.
        foreach (self::REGISTRY_FILES as $file) {
            require_once self::ROOT . $file;
        }
        $names = array_keys(mcp_registry());
        sort($names);
        return $names;
    }
}