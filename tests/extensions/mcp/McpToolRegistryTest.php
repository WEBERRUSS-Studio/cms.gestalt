<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use PHPUnit\Framework\TestCase;

/**
 * The MCP read-tool registry (MCP-03, catalog §4) — shape and absence.
 *
 * The registry is data: eight read/context tools, each with a description, an
 * input schema, the surface permission (mcp.read) and the domain permission
 * the tool checks before dispatch. These pins say the registry IS the catalog
 * slice — the right names, nothing else — and that no write-shaped tool ships
 * in this row's slice (the criterion's "absence asserted": no write tool
 * answers in MCP-03's catalog slice; §9's absent-tools list stays absent).
 *
 * The handlers are never invoked here — shape and absence are the contract;
 * behaviour is McpReadToolsTest's (endpoint-level, child process).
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

    /** @return array<string, array<string, mixed>> */
    private function registry(): array
    {
        require_once dirname(__DIR__, 3) . '/extensions/mcp/tools.php';
        $registry = mcp_tool_registry();
        $this->assertIsArray($registry);
        return $registry;
    }

    public function testTheRegistryIsTheCatalogSliceNoMoreNoLess(): void
    {
        $names = array_keys($this->registry());
        sort($names);
        $expected = self::CATALOG_TOOLS;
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
}
