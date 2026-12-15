<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use PHPUnit\Framework\TestCase;

/**
 * MCP-08 — the tool catalogue meets the shipped endpoint.
 *
 * The catalogue (docs/mcp-tool-catalog.md) was normed as the v1 contract
 * (Decision 0056) while the endpoint did not exist yet; its status line
 * still said "Not built yet" after MCP-01…07 all merged. This gate keeps
 * the two together in the directions that matter:
 *
 *  1. The status line states the shipped truth with a version stamp —
 *     prose that freezes its own date stops lying later.
 *  2. The catalogue's tool names (§4…§6) and the live registry agree in
 *     BOTH directions (the developer-guide habit, McpDocsDriftTest, on
 *     the catalogue).
 *  3. The §6 write tools' response-shape promises pair with the
 *     implementation's actual returns, read from the source: a catalogue
 *     row never promises a key the implementation does not return
 *     (subset), its top-level key matches the handler's success return,
 *     and a row WITHOUT the open marker "…" lists every key the
 *     implementation returns (the completeness rule — the
 *     create_page_draft contradiction lived exactly there: the row
 *     listed two keys, the projection returns four). The runtime truth
 *     for the row's own tool is asserted in McpDraftWriteTest's page
 *     round trip against this very file.
 *
 * Mutation proofs (MCP-08's acceptance): a projection key the row names
 * removed → red; an implementation key the complete row omits added →
 * red; a registry name the catalogue lacks planted → red.
 */
final class McpCatalogueDriftTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** The registry files behind mcp_registry() — function files, no bootstrap. */
    private const REGISTRY_FILES = [
        '/extensions/mcp/tools.php',
        '/extensions/mcp/analysis.php',
        '/extensions/mcp/writes.php',
    ];

    /** Every MCP implementation file the shape readers may need. */
    private const IMPL_FILES = [
        '/extensions/mcp/tools.php',
        '/extensions/mcp/analysis.php',
        '/extensions/mcp/writes.php',
        '/extensions/mcp/writes-entries.php',
        '/extensions/mcp/writes-pages.php',
        '/extensions/mcp/media.php',
    ];

    public function testTheStatusLineStatesTheShippedTruthWithAStamp(): void
    {
        $catalog = (string) file_get_contents(self::ROOT . '/docs/mcp-tool-catalog.md');

        $this->assertStringNotContainsString(
            'Not built yet',
            $catalog,
            'the endpoint ships (extensions/mcp/api.php, MCP-01…07 merged) — '
            . 'the future-tense status line is the guide-is-a-bug case'
        );
        $this->assertMatchesRegularExpression(
            '/as of the 0\.1\.0 release line/i',
            $catalog,
            'the catalogue carries a version stamp — prose that freezes its '
            . 'own date stops lying later (MCP-08)'
        );
    }

    public function testTheCatalogueToolNamesAreTheLiveRegistry(): void
    {
        $catalog = (string) file_get_contents(self::ROOT . '/docs/mcp-tool-catalog.md');
        $documented = $this->catalogueToolNames($catalog);
        $registry = $this->registryNames();

        $this->assertSame(
            $registry,
            $documented,
            'the catalogue\'s tool tables (§4…§6) and mcp_registry() must agree '
            . 'in both directions — a tool that exists but is not catalogued, or '
            . 'a catalogued tool that no longer exists, reddens this gate'
        );
        $this->assertGreaterThan(0, count($registry), 'the registry is not empty');
    }

    public function testTheWriteShapePromisesMatchTheImplementationsReturns(): void
    {
        $catalog = (string) file_get_contents(self::ROOT . '/docs/mcp-tool-catalog.md');
        $rows = $this->writeToolRows($catalog);

        $this->assertGreaterThan(0, count($rows), 'the §6 table is not empty');

        foreach ($rows as $tool => $row) {
            [$actualTop, $actualKeys] = $this->implementationShape($tool);

            $this->assertSame(
                $row['top'],
                $actualTop,
                $tool . ': the catalogue promises the "' . $row['top'] . '" shape, the handler returns "' . $actualTop . '"'
            );
            foreach ($row['keys'] as $key) {
                $this->assertContains(
                    $key,
                    $actualKeys,
                    $tool . ': the catalogue promises "' . $key . '" but the implementation does not return it'
                );
            }
            if (!$row['open']) {
                $this->assertSame(
                    [],
                    array_values(array_diff($actualKeys, $row['keys'])),
                    $tool . ': the catalogue row is complete (no "…") but the implementation '
                    . 'returns more — list every key or mark the row open'
                );
            }
        }
    }

    /**
     * The implementation's actual shape for a write tool, read from the
     * source — never from a mapping declared here (a mapping would drift
     * with the code it is meant to check).
     *
     * @return array{0: string, 1: string[]}
     */
    private function implementationShape(string $tool): array
    {
        $projection = $this->projectionOf($tool);

        if ($projection !== null) {
            // The success return names the projection and the top key:
            // return ['entry' => mcp_entry_projection($entry)];
            $body = $this->functionBodyForAnyFile('mcp_tool_' . $tool);
            $pattern = "/'(\\w+)'\s*=>\s*" . preg_quote($projection, '/') . '\(/';
            $this->assertMatchesRegularExpression(
                $pattern,
                $body,
                $tool . ': the handler no longer returns through ' . $projection . ' — re-tell this gate'
            );
            preg_match($pattern, $body, $m);

            $file = $projection === 'mcp_entry_projection'
                ? '/extensions/mcp/writes-entries.php'
                : '/extensions/mcp/writes-pages.php';
            $keys = $this->shapeKeysOf($this->functionBody($file, $projection));

            return [$m[1], $keys];
        }

        if ($tool === 'set_media_metadata') {
            // The inline return: ['media' => ['file' => …, …]] — the last
            // `return [` in the handler is the success shape (the refusal
            // paths return through mcp_not_found, no array literal).
            $body = $this->functionBody('/extensions/mcp/media.php', 'mcp_tool_set_media_metadata');
            $last = strrpos($body, 'return [');
            $this->assertNotFalse($last, 'the media handler\'s success return moved — re-tell this gate');
            $keys = $this->shapeKeysOf(substr($body, $last));
            $this->assertNotEmpty($keys, 'the media return shape has no keys');

            return [array_shift($keys), $keys];
        }

        $this->fail('a §6 write tool has no shape rule in this gate: ' . $tool);
    }

    /** The projection a write tool's success return rides — null: inline shape. */
    private function projectionOf(string $tool): ?string
    {
        return match ($tool) {
            'create_entry_draft', 'update_entry_draft', 'set_translation_draft' => 'mcp_entry_projection',
            'create_page_draft', 'update_page_draft' => 'mcp_page_projection',
            'set_media_metadata' => null,
            default => $this->fail('unknown §6 tool: ' . $tool),
        };
    }

    /**
     * The keys of an array-literal block: line-leading 'key' => entries,
     * comments stripped. One key per line is the tree's own style (the
     * projections, the media return); the gate fails loudly when a shape
     * stops being readable rather than passing silently.
     *
     * @return string[]
     */
    private function shapeKeysOf(string $block): array
    {
        $block = (string) preg_replace('!//.*$!m', '', $block);
        $block = (string) preg_replace('!/\\*.*?\\*/!s', '', $block);

        preg_match_all("/^[ \\t]*'(\\w+)'\\s*=>/m", $block, $m);
        $keys = array_values(array_unique($m[1]));

        $this->assertNotEmpty(
            $keys,
            'the shape block has no readable line-leading keys — the parse rule '
            . 'and the code style drifted apart; re-tell the gate'
        );

        return $keys;
    }

    private function functionBody(string $file, string $function): string
    {
        $source = (string) file_get_contents(self::ROOT . $file);
        $start = strpos($source, 'function ' . $function . '(');
        $this->assertNotFalse($start, $function . ' is not in ' . $file);
        $brace = strpos($source, '{', $start);
        $this->assertNotFalse($brace);
        $depth = 0;
        $end = $brace;
        for ($i = $brace, $n = strlen($source); $i < $n; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    $end = $i;
                    break;
                }
            }
        }
        return substr($source, $brace, $end - $brace + 1);
    }

    private function functionBodyForAnyFile(string $handler): string
    {
        foreach (self::IMPL_FILES as $file) {
            $source = (string) file_get_contents(self::ROOT . $file);
            if (str_contains($source, 'function ' . $handler . '(')) {
                return $this->functionBody($file, $handler);
            }
        }
        $this->fail($handler . ' is not in any MCP implementation file');
    }

    /** @return string[] */
    private function catalogueToolNames(string $catalog): array
    {
        // The §4…§6 tables: every `| \`name\` |` row between "## 4." and
        // "## 7." — the same row-shape extraction McpDocsDriftTest uses on
        // the developer guide.
        $start = strpos($catalog, '## 4.');
        $end = strpos($catalog, '## 7.');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $section = substr($catalog, $start, $end - $start);

        preg_match_all('/^\|\s*`([a-z_]+)`\s*\|/m', $section, $m);
        $names = $m[1];
        sort($names);
        return $names;
    }

    /**
     * The §6 rows: tool => [top, keys, open]. The output cell carries the
     * shape promise, e.g. `{ page: { slug, status: null, … } }`.
     *
     * @return array<string, array{top: string, keys: string[], open: bool}>
     */
    private function writeToolRows(string $catalog): array
    {
        $start = strpos($catalog, '## 6.');
        $end = strpos($catalog, '## 7.');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $section = substr($catalog, $start, $end - $start);

        preg_match_all('/^\|\s*`([a-z_]+)`\s*\|[^|]*\|\s*`([^`]+)`/m', $section, $m, PREG_SET_ORDER);

        $rows = [];
        foreach ($m as $match) {
            $tool = $match[1];
            $shape = $match[2];

            preg_match('/^\{\s*(\w+):\s*\{(.*)\}\s*\}$/s', $shape, $sm);
            $this->assertNotFalse($sm, $tool . ': the output cell is not a { top: { … } } shape: ' . $shape);

            $inner = rtrim($sm[2]);
            $open = str_contains($inner, '…');
            if ($open) {
                $inner = (string) preg_replace('/…\s*$/', '', $inner);
            }
            $keys = [];
            foreach (explode(',', $inner) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                // 'status: "draft"' names the key 'status'
                $keys[] = preg_split('/\s*:\s*/', $part)[0];
            }

            $rows[$tool] = ['top' => $sm[1], 'keys' => $keys, 'open' => $open];
        }

        return $rows;
    }

    /** @return string[] */
    private function registryNames(): array
    {
        foreach (self::REGISTRY_FILES as $file) {
            require_once self::ROOT . $file;
        }
        $names = array_keys(mcp_registry());
        sort($names);
        return $names;
    }
}
