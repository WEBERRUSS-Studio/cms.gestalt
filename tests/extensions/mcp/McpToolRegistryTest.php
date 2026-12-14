<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use PHPUnit\Framework\TestCase;

/**
 * The MCP tool registries (MCP-03 read §4 + MCP-04 analysis §5) — shape and
 * absence.
 *
 * The registries are data: each tool with a description, an input schema, the
 * surface permission (mcp.read — catalog §2) and the domain permission the
 * tool checks before dispatch. These pins say the registries ARE the catalog
 * slices — the right names, nothing else — and that no write-shaped tool ships
 * in either slice (the criteria's "absence asserted": no write tool answers in
 * this row's catalog slices; §9's absent-tools list stays absent).
 *
 * The handlers are never invoked here — shape and absence are the contract;
 * behaviour is McpReadToolsTest's and McpAnalysisToolsTest's (endpoint-level,
 * child process).
 */
final class McpToolRegistryTest extends TestCase
{
    /** The catalog §4 tool names, verbatim. */
    private const CATALOG_TOOLS = [
        'list_collections',
        'list_entries',
        'get_entry',
        'list_pages',
        'get_page',
        'get_globals',
        'list_media',
        'read_blueprint',
    ];

    /** The catalog §5 analysis tool names, verbatim (MCP-04). */
    private const ANALYSIS_TOOLS = [
        'report_missing_fields',
        'report_missing_alt_texts',
        'report_locale_gaps',
        'report_stale_entries',
        'report_duplicates',
        'collection_overview',
    ];

    /** @return array<string, array<string, mixed>> */
    private function registry(): array
    {
        require_once dirname(__DIR__, 3) . '/extensions/mcp/tools.php';
        require_once dirname(__DIR__, 3) . '/extensions/mcp/analysis.php';
        $registry = array_merge(mcp_tool_registry(), mcp_analysis_registry());
        $this->assertIsArray($registry);
        return $registry;
    }

    public function testTheRegistryIsTheCatalogSliceNoMoreNoLess(): void
    {
        $names = array_keys($this->registry());
        sort($names);
        $expected = array_merge(self::CATALOG_TOOLS, self::ANALYSIS_TOOLS);
        sort($expected);
        $this->assertSame($expected, $names);
    }

    public function testEveryToolCarriesDescriptionSchemaAndPermissions(): void
    {
        foreach ($this->registry() as $name => $tool) {
            $this->assertNotEmpty($tool['description'] ?? '', $name . ' has a description');
            $this->assertIsArray($tool['inputSchema'] ?? null, $name . ' has an input schema');
            $this->assertSame(
                'mcp.read',
                $tool['permission'] ?? '',
                $name . ' surfaces under mcp.read (catalog §2)'
            );
            $this->assertNotEmpty($tool['domain'] ?? '', $name . ' checks a domain permission');
            $this->assertIsCallable($tool['handler'] ?? null, $name . ' has a handler');
        }
    }

    public function testEveryDomainPermissionIsAReadPermission(): void
    {
        // The read-only row: no tool checks a write permission. The write
        // permissions (entry.create, entry.edit, …) belong to MCP-05's tools.
        $readPerms = ['entry.view', 'page.view', 'file.view', 'collection.view'];
        foreach ($this->registry() as $name => $tool) {
            $this->assertContains(
                $tool['domain'] ?? '',
                $readPerms,
                $name . ' checks a read permission only'
            );
        }
    }

    public function testNoWriteShapedToolShipsInThisSlice(): void
    {
        // Catalog §9's absent-tools list, verbatim in spirit: publish, delete,
        // trash, restore, blueprint/collection editing, template/site access,
        // file upload/move/delete, user/token administration, site config,
        // extension management — none of these is a tool here.
        $writeVerbs = [
            'publish', 'unpublish', 'delete', 'trash', 'restore', 'create',
            'update', 'set', 'save', 'write', 'upload', 'move', 'rename',
            'flush', 'clear', 'import', 'export',
        ];
        foreach (array_keys($this->registry()) as $name) {
            foreach ($writeVerbs as $verb) {
                $this->assertStringNotContainsString(
                    $verb . '_',
                    $name,
                    'no write-shaped tool: ' . $name
                );
            }
        }
    }

    public function testTheInputSchemasDeclareTheirInputs(): void
    {
        // Each tool's schema names the properties the catalog gives it — the
        // shape an MCP client reads before it calls.
        $expected = [
            'list_collections' => ['locale'],
            'list_entries' => ['collection', 'locale', 'status', 'search', 'limit', 'page'],
            'get_entry' => ['collection', 'slug', 'locale'],
            'list_pages' => ['locale', 'limit', 'page'],
            'get_page' => ['slug', 'locale'],
            'get_globals' => ['locale'],
            'list_media' => ['limit', 'page'],
            'read_blueprint' => ['collection'],
            // The catalog §5 analysis inputs, verbatim (MCP-04).
            'report_missing_fields' => ['collection', 'locale', 'limit', 'page'],
            'report_missing_alt_texts' => ['limit', 'page'],
            'report_locale_gaps' => ['collection', 'defaultLocale', 'limit', 'page'],
            'report_stale_entries' => ['collection', 'days', 'limit', 'page'],
            'report_duplicates' => ['collection'],
            'collection_overview' => ['collection'],
        ];
        foreach ($expected as $name => $props) {
            $schema = $this->registry()[$name]['inputSchema'] ?? [];
            $actual = array_keys($schema['properties'] ?? []);
            sort($actual);
            $want = $props;
            sort($want);
            $this->assertSame($want, $actual, $name . ' input properties');
        }
    }

    public function testNoAnalysisToolAcceptsAWriteBackParameter(): void
    {
        // Criterion 4 (MCP-04): no report tool accepts a write-back parameter,
        // a fix flag or an apply step — the hand-off from analysis to drafting
        // is MCP-05's tools, never chained server-side. The exact-property pin
        // above carries the shape; this pin names the intent so a future edit
        // of the property list cannot quietly smuggle one in.
        $forbidden = ['fix', 'apply', 'write', 'writeBack', 'write_back', 'save', 'update', 'create'];
        foreach (self::ANALYSIS_TOOLS as $name) {
            $schema = $this->registry()[$name]['inputSchema'] ?? [];
            foreach (array_keys($schema['properties'] ?? []) as $property) {
                foreach ($forbidden as $verb) {
                    $this->assertStringNotContainsString(
                        strtolower($verb),
                        strtolower($property),
                        $name . ' accepts no write-back parameter: ' . $property
                    );
                }
            }
        }
    }

    /**
     * mcp_registry() is self-contained (QUALITY-70 root 2, red-first): the
     * function lives in analysis.php, so loading THAT file alone must make it
     * callable. Measured on the reversed-order suite run — a class loaded
     * analysis.php without writes.php, and mcp_registry() died with `Call to
     * undefined function mcp_write_registry()`. The child process is the
     * proof: no suite bootstrap, no earlier require, just the one file.
     */
    public function testAnalysisPhpAloneMakesMcpRegistryCallable(): void
    {
        $file = dirname(__DIR__, 3) . '/extensions/mcp/analysis.php';
        $code = 'require ' . var_export($file, true) . ';'
            . '$r = mcp_registry();'
            . 'echo count($r), PHP_EOL;';

        $proc = proc_open(
            [PHP_BINARY, '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($proc);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        $this->assertSame(0, $exit, 'analysis.php alone must carry mcp_registry(): ' . $stderr);
        $count = (int) trim($stdout);
        $this->assertGreaterThan(0, $count, 'the registry answers with its tools');
    }
}
