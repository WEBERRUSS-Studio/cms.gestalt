<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Every endpoint that names a collection or a page must ask the resource layer.
 *
 * The role map says what an action is (`entry.edit`); `resource_permissions` in
 * site/config.php says on WHICH collections/pages it is allowed. For the second
 * half to mean anything, the endpoints that resolve a named resource have to ask
 * it: six of them did (collections show/update/delete, entries create/update/
 * delete) while entries show/index/duplicate/translate/bulk-translate, all of
 * pages, revisions and trash resolved a name and asked only the role question
 * (security audit 2026-11-28, finding 5). With no block configured that made no
 * difference; the moment an operator armed one, every unguarded endpoint stayed
 * cross-collection — an editor restricted to `news` could still read, duplicate
 * and translate `legal` by naming it.
 *
 * Two read-only listings are still open and named as such in the audit record:
 * api/pages/index.php returns a page tree, and api/trash/index.php without a
 * `collection` parameter lists trashed entries across every collection. Both
 * expose titles of resources a restricted user should not see once a block is
 * armed; neither writes. Filtering the tree and the aggregate list is the
 * remaining work, not a hole in the write path.
 *
 * The check is over the source, like tests/api/ExtensionEndpointsAdminGateTest.php
 * and UploadsPathContainmentTest.php: it cannot be forgotten by a new endpoint,
 * because a new file that names a resource either calls the guard or has to be
 * added below with a reason.
 */
final class ResourcePermissionGateTest extends TestCase
{
    /**
     * Endpoints that resolve a named resource and are deliberately exempt — each
     * with the reason, so the exemption is a decision on the record and not a
     * hole.
     *
     * @var array<string,string> path => reason
     */
    private const EXEMPT = [
        'api/pages/create.php' => 'creates a new page: a resource block names existing resources, creation is governed by the page.create role permission',
        'api/collections/create.php' => 'creates a new collection: same rule as pages/create.php',
        'api/pages/index.php' => 'read-only page TREE; filtering a tree by resource block is not implemented — recorded as an open gap in the 2026-11-28 audit',
    ];

    /**
     * @return list<string> endpoint files under the resource-naming directories
     */
    private function endpointFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];

        foreach (['entries', 'pages', 'collections', 'blueprints', 'revisions', 'trash'] as $dir) {
            foreach (glob($root . '/api/' . $dir . '/*.php') ?: [] as $file) {
                if (basename($file) === 'bootstrap.php') {
                    continue;
                }
                $files[] = ltrim(str_replace($root, '', $file), '/');
            }
        }

        // SEC-17: api/search.php sits at the top level and resolves a named
        // collection (?collection=) plus the cross-collection read — the scan
        // family is the resource-naming shape, not the directory layout.
        $files[] = 'api/search.php';

        // SEC-21: this endpoint has named-collection and aggregate page/
        // collection branches, so it belongs to the same resource-gate scan.
        $files[] = 'api/locales/translations.php';

        sort($files);

        return $files;
    }

    public function testEveryNamedResourceEndpointAsksTheResourceLayer(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];

        foreach ($this->endpointFiles() as $relative) {
            if (isset(self::EXEMPT[$relative])) {
                continue;
            }

            $source = (string) file_get_contents($root . '/' . $relative);
            if (!preg_match('/Auth::(require|has)ResourcePermission\(/', $source)) {
                $missing[] = $relative;
            }
        }

        $this->assertSame(
            [],
            $missing,
            'endpoints naming a collection or page without a resource check: ' . implode(', ', $missing)
        );
    }

    /**
     * An exemption must stay a decision: if the file later gains a guard, remove
     * it from the map.
     */
    public function testEveryExemptionIsStillNeeded(): void
    {
        $root = dirname(__DIR__, 2);
        $stale = [];

        foreach (array_keys(self::EXEMPT) as $relative) {
            if (!is_file($root . '/' . $relative)) {
                $stale[] = $relative . ' (file no longer exists)';
                continue;
            }
            if (preg_match('/Auth::(require|has)ResourcePermission\(/', (string) file_get_contents($root . '/' . $relative))) {
                $stale[] = $relative . ' (now guarded — drop the exemption)';
            }
        }

        $this->assertSame([], $stale, 'stale exemptions: ' . implode(', ', $stale));
    }

    /**
     * The exemption list must be small and each entry must carry a reason, so a
     * future exemption cannot be added as a bare filename.
     */
    public function testExemptionsCarryAReason(): void
    {
        foreach (self::EXEMPT as $relative => $reason) {
            $this->assertNotEmpty($relative);
            $this->assertGreaterThanOrEqual(
                30,
                strlen($reason),
                "exemption {$relative} needs a real reason, not a stub"
            );
        }

        // Three, not more: two create endpoints (a new resource is not in a
        // block) and one tree listing. Shrink this number, never grow it.
        $this->assertCount(3, self::EXEMPT, 'the exemption set is reviewed on purpose — shrinking it is the goal');
    }
}
