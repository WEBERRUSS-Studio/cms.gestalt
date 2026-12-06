<?php

declare(strict_types=1);

namespace gestalt\tests\core\events;

use gestalt\HookNames;
use PHPUnit\Framework\TestCase;

/**
 * HookNames-Tests.
 *
 * Testet die Existenz aller Hook-Namen-Konstanten und ihre Format.
 */
class HookNamesTest extends TestCase
{
    // ========================
    // Entry Lifecycle Hooks
    // ========================

    public function testEntryBeforeSaveHook(): void
    {
        $this->assertSame('entry.beforeSave', HookNames::ENTRY_BEFORE_SAVE);
    }

    public function testEntryAfterSaveHook(): void
    {
        $this->assertSame('entry.afterSave', HookNames::ENTRY_AFTER_SAVE);
    }

    public function testEntryBeforeDeleteHook(): void
    {
        $this->assertSame('entry.beforeDelete', HookNames::ENTRY_BEFORE_DELETE);
    }

    public function testEntryAfterDeleteHook(): void
    {
        $this->assertSame('entry.afterDelete', HookNames::ENTRY_AFTER_DELETE);
    }

    public function testEntryRevisionCreatedHook(): void
    {
        $this->assertSame('entry.revisionCreated', HookNames::ENTRY_REVISION_CREATED);
    }

    public function testEntryTrashedHook(): void
    {
        $this->assertSame('entry.trashed', HookNames::ENTRY_TRASHED);
    }

    // ========================
    // Collection Hooks
    // ========================

    public function testCollectionBeforeCreateHook(): void
    {
        $this->assertSame('collection.beforeCreate', HookNames::COLLECTION_BEFORE_CREATE);
    }

    public function testCollectionAfterCreateHook(): void
    {
        $this->assertSame('collection.afterCreate', HookNames::COLLECTION_AFTER_CREATE);
    }

    // ========================
    // Blueprint Hooks
    // ========================

    public function testBlueprintFieldTypeRegisterHook(): void
    {
        $this->assertSame('blueprint.field-type.register', HookNames::BLUEPRINT_FIELD_TYPE_REGISTER);
    }

    public function testBlueprintBeforeParseHook(): void
    {
        $this->assertSame('blueprint.beforeParse', HookNames::BLUEPRINT_BEFORE_PARSE);
    }

    public function testBlueprintAfterParseHook(): void
    {
        $this->assertSame('blueprint.afterParse', HookNames::BLUEPRINT_AFTER_PARSE);
    }

    // ========================
    // Extension Hooks
    // ========================

    public function testExtensionBeforeActivateHook(): void
    {
        $this->assertSame('extension.beforeActivate', HookNames::EXTENSION_BEFORE_ACTIVATE);
    }

    public function testExtensionAfterActivateHook(): void
    {
        $this->assertSame('extension.afterActivate', HookNames::EXTENSION_AFTER_ACTIVATE);
    }

    public function testExtensionBeforeDeactivateHook(): void
    {
        $this->assertSame('extension.beforeDeactivate', HookNames::EXTENSION_BEFORE_DEACTIVATE);
    }

    public function testExtensionAfterDeactivateHook(): void
    {
        $this->assertSame('extension.afterDeactivate', HookNames::EXTENSION_AFTER_DEACTIVATE);
    }

    // ========================
    // Page Hooks
    // ========================

    public function testPageBeforeSaveHook(): void
    {
        $this->assertSame('page.beforeSave', HookNames::PAGE_BEFORE_SAVE);
    }

    public function testPageAfterSaveHook(): void
    {
        $this->assertSame('page.afterSave', HookNames::PAGE_AFTER_SAVE);
    }

    public function testPageRevisionCreatedHook(): void
    {
        $this->assertSame('page.revisionCreated', HookNames::PAGE_REVISION_CREATED);
    }

    // ========================
    // File Hooks
    // ========================

    public function testFileBeforeUploadHook(): void
    {
        $this->assertSame('file.beforeUpload', HookNames::FILE_BEFORE_UPLOAD);
    }

    public function testFileAfterUploadHook(): void
    {
        $this->assertSame('file.afterUpload', HookNames::FILE_AFTER_UPLOAD);
    }

    // ========================
    // CMS Hooks
    // ========================

    public function testCmsExtensionsLoadedHook(): void
    {
        $this->assertSame('cms.extensions_loaded', HookNames::CMS_EXTENSIONS_LOADED);
    }

    public function testCmsBootstrapHook(): void
    {
        $this->assertSame('cms.bootstrap', HookNames::CMS_BOOTSTRAP);
    }

    public function testCmsShutdownHook(): void
    {
        $this->assertSame('cms.shutdown', HookNames::CMS_SHUTDOWN);
    }

    // ========================
    // API Token Hooks
    // ========================

    public function testApiTokenCreatedHook(): void
    {
        $this->assertSame('api-token.created', HookNames::API_TOKEN_CREATED);
    }

    public function testApiTokenRevokedHook(): void
    {
        $this->assertSame('api-token.revoked', HookNames::API_TOKEN_REVOKED);
    }

    public function testApiTokenRotatedHook(): void
    {
        $this->assertSame('api-token.rotated', HookNames::API_TOKEN_ROTATED);
    }

    // ========================
    // all() method
    // ========================

    public function testAllReturnsAllHooks(): void
    {
        $all = HookNames::all();
        $this->assertArrayHasKey('ENTRY_BEFORE_SAVE', $all);
        $this->assertArrayHasKey('ENTRY_AFTER_SAVE', $all);
        $this->assertArrayHasKey('BLUEPRINT_FIELD_TYPE_REGISTER', $all);
        $this->assertArrayHasKey('EXTENSION_AFTER_ACTIVATE', $all);
        $this->assertArrayHasKey('CMS_EXTENSIONS_LOADED', $all);
        $this->assertArrayHasKey('API_TOKEN_CREATED', $all);
        $this->assertArrayHasKey('API_TOKEN_REVOKED', $all);
        $this->assertArrayHasKey('API_TOKEN_ROTATED', $all);
        $this->assertArrayHasKey('FILE_AFTER_UPLOAD', $all);
        $this->assertArrayHasKey('FILE_BEFORE_DELETE', $all);
        $this->assertArrayHasKey('FILE_AFTER_RENAME', $all);
        $this->assertArrayHasKey('FILE_FOLDER_RENAMED', $all);
        $this->assertArrayHasKey('FILE_FOLDER_DELETED', $all);
        $this->assertArrayHasKey('CONTENT_MARKDOWN', $all);
        $this->assertArrayHasKey('PAGE_HTML', $all);
    }

    public function testAllReturnsCorrectCount(): void
    {
        $all = HookNames::all();
        // 20 base hooks + 3 API token hooks + 6 added for the file lifecycle
        // (upload, delete, rename, folder rename/delete) and the two content
        // output filters (rendered Markdown, rendered page) that extensions extend
        // without the core knowing who is listening, + 3 content-lifecycle hooks
        // the content bundle carries with it into modules/content/ (PILLAR-04
        // slice 1): entry revision, page revision, entry trash — registered here
        // so the boundary test's hook rule finds them in HookNames::all().
        $this->assertCount(32, $all);
    }

    // ========================
    // Naming convention
    // ========================

    public function testAllHookNamesFollowDotNotation(): void
    {
        $all = HookNames::all();
        foreach ($all as $name => $value) {
            $this->assertMatchesRegularExpression(
                '/^[a-z]+[a-z0-9-]*(\.[a-zA-Z][a-zA-Z0-9_-]*)+$/',
                $value,
                "Hook name '{$value}' ({$name}) does not follow dot notation."
            );
        }
    }
}
