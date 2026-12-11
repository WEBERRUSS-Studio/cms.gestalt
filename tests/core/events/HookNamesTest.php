<?php

declare(strict_types=1);

namespace gestalt\tests\core\events;

use gestalt\HookNames;
use PHPUnit\Framework\TestCase;

/**
 * HookNames — the wire contract.
 *
 * HookNameRegistryTest enforces that the registry is COMPLETE (every fired name is
 * declared, no call site spells its name as a literal) and TRUE (every declared name
 * fires). This file pins the other axis: the VALUES. A hook name is what an extension
 * subscribes to, so changing one is a compatibility act — it must be an intentional
 * edit to the map below, never a side effect of tidying a constant name.
 */
class HookNamesTest extends TestCase
{
    /**
     * The complete vocabulary as it is fired. Measured 2026-12-10 against every call
     * site in core/, modules/, extensions/, api/, site/ and the root entry points.
     *
     * @return array<string,string>
     */
    private function expected(): array
    {
        return [
            // content: entries
            'ENTRY_CREATED' => 'entry.created',
            'ENTRY_UPDATED' => 'entry.updated',
            'ENTRY_DELETED' => 'entry.deleted',
            'ENTRY_DUPLICATED' => 'entry.duplicated',
            'ENTRY_RESTORED' => 'entry.restored',
            'ENTRY_TRASHED' => 'entry.trashed',
            'ENTRY_TRANSLATED' => 'entry.translated',
            'ENTRY_TRANSLATION_DELETED' => 'entry.translation_deleted',
            'ENTRY_REVISION_CREATED' => 'entry.revisionCreated',
            'ENTRY_REVISION_RESTORED' => 'entry.revisionRestored',
            // content: pages
            'PAGE_CREATED' => 'page.created',
            'PAGE_UPDATED' => 'page.updated',
            'PAGE_DELETED' => 'page.deleted',
            'PAGE_TRANSLATED' => 'page.translated',
            'PAGE_TRANSLATION_DELETED' => 'page.translation_deleted',
            'PAGE_REVISION_CREATED' => 'page.revisionCreated',
            // blueprints
            'BLUEPRINT_FIELD_TYPE_REGISTER' => 'blueprint.field-type.register',
            // packages
            'EXTENSION_ACTIVATED' => 'extension.activated',
            'EXTENSION_DEACTIVATED' => 'extension.deactivated',
            'EXTENSION_UNINSTALLED' => 'extension.uninstalled',
            // authentication
            'AUTH_LOGIN' => 'auth.login',
            'AUTH_LOGOUT' => 'auth.logout',
            // self-update
            'UPDATE_CHECKED' => 'update.checked',
            'UPDATE_APPLIED' => 'update.applied',
            'UPDATE_FAILED' => 'update.failed',
            // uploads
            'FILE_AFTER_UPLOAD' => 'file.afterUpload',
            'FILE_BEFORE_DELETE' => 'file.beforeDelete',
            'FILE_AFTER_RENAME' => 'file.afterRename',
            'FILE_FOLDER_RENAMED' => 'file.folderRenamed',
            'FILE_FOLDER_DELETED' => 'file.folderDeleted',
            // rendered output (filters)
            'CONTENT_MARKDOWN' => 'content.markdown',
            'PAGE_HTML' => 'page.html',
            'TEMPLATE_FILE' => 'template.file',
            // API tokens
            'API_TOKEN_CREATED' => 'api-token.created',
            'API_TOKEN_REVOKED' => 'api-token.revoked',
            'API_TOKEN_ROTATED' => 'api-token.rotated',
            // CMS
            'CMS_EXTENSIONS_LOADED' => 'cms.extensions_loaded',
        ];
    }

    public function testTheRegistryIsThePinnedVocabulary(): void
    {
        $expected = $this->expected();
        ksort($expected);
        $actual = HookNames::all();
        ksort($actual);

        $this->assertSame(
            $expected,
            $actual,
            "the registry changed shape. A hook name is the string an extension binds to:\n"
                . "adding one is fine once something fires it (HookNameRegistryTest), renaming or\n"
                . "removing one is a compatibility act and belongs in its own decision record.\n"
                . "Update this map only when that decision has been made."
        );
    }

    /**
     * QUALITY-32: seventeen names were declared and never fired, ten of them
     * near-duplicates of a name that does fire under a different spelling —
     * ENTRY_AFTER_SAVE ('entry.afterSave') advertised while 'entry.updated' is what
     * actually runs. An author reading the registry subscribed to a listener that never
     * wakes up, and nothing anywhere said so. They are deleted, and this test keeps them
     * deleted: re-declaring one without firing it is what HookNameRegistryTest refuses,
     * re-declaring one WITH a dispatch is a decision about the contract, and the map
     * above makes that visible too.
     */
    public function testTheUnfiredNamesStayDeleted(): void
    {
        $gone = [
            'entry.beforeSave', 'entry.afterSave', 'entry.beforeDelete', 'entry.afterDelete',
            'collection.beforeCreate', 'collection.afterCreate',
            'blueprint.beforeParse', 'blueprint.afterParse',
            'extension.beforeActivate', 'extension.afterActivate',
            'extension.beforeDeactivate', 'extension.afterDeactivate',
            'page.beforeSave', 'page.afterSave',
            'file.beforeUpload', 'cms.bootstrap', 'cms.shutdown',
        ];

        $values = array_values(HookNames::all());
        $back = array_values(array_intersect($gone, $values));

        $this->assertSame(
            [],
            $back,
            'a name that nothing fired is back in the registry: ' . implode(', ', $back)
            . ' — fire it at the place it describes, or leave it undeclared'
        );
    }

    public function testEveryHookNameFollowsTheDomainActionShape(): void
    {
        foreach (HookNames::all() as $name => $value) {
            $this->assertMatchesRegularExpression(
                '/^[a-z]+[a-z0-9-]*(\.[a-zA-Z][a-zA-Z0-9_-]*)+$/',
                $value,
                "Hook name '{$value}' ({$name}) does not follow dot notation."
            );
        }
    }

    public function testNoTwoConstantsShareAName(): void
    {
        $values = array_values(HookNames::all());

        $this->assertCount(
            count(array_unique($values)),
            $values,
            'two constants answer the same hook string — one of them is a typo, and a listener'
                . ' registered under either spelling would still work while the registry lies'
        );
    }
}
