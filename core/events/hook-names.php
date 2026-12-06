<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Hook Names
 *
 * Central registry of event/hook names used throughout gestalt CMS.
 * Using constants prevents typos and enables IDE autocompletion.
 *
 * All event names follow the pattern: {domain}.{action}
 */
class HookNames
{
    // ========================
    // Entry Lifecycle
    // ========================

    /**
     * Dispatched before an entry is saved.
     * Data: ['entry' => Entry, 'data' => array]
     */
    public const ENTRY_BEFORE_SAVE = 'entry.beforeSave';

    /**
     * Dispatched after an entry is saved.
     * Data: ['entry' => Entry, 'data' => array]
     */
    public const ENTRY_AFTER_SAVE = 'entry.afterSave';

    /**
     * Dispatched before an entry is deleted.
     * Data: ['entry' => Entry]
     */
    public const ENTRY_BEFORE_DELETE = 'entry.beforeDelete';

    /**
     * Dispatched after an entry is deleted.
     * Data: ['entry' => Entry]
     */
    public const ENTRY_AFTER_DELETE = 'entry.afterDelete';

    /**
     * Dispatched after a new entry revision was created.
     * Data: ['collection' => string, 'entry' => string, 'version' => int, 'by' => string, 'summary' => string]
     */
    public const ENTRY_REVISION_CREATED = 'entry.revisionCreated';

    /**
     * Dispatched after an entry was moved to the trash.
     * Data: ['collection' => string, 'entry' => string, 'filename' => string, 'by' => string]
     */
    public const ENTRY_TRASHED = 'entry.trashed';

    // ========================
    // Collection
    // ========================

    /**
     * Dispatched before a collection is created.
     * Data: ['config' => array]
     */
    public const COLLECTION_BEFORE_CREATE = 'collection.beforeCreate';

    /**
     * Dispatched after a collection is created.
     * Data: ['collection' => Collection]
     */
    public const COLLECTION_AFTER_CREATE = 'collection.afterCreate';

    // ========================
    // Blueprint
    // ========================

    /**
     * Dispatched when a field type is registered.
     * Data: ['type' => string, 'config' => array]
     */
    public const BLUEPRINT_FIELD_TYPE_REGISTER = 'blueprint.field-type.register';

    /**
     * Dispatched before a blueprint is parsed.
     * Data: ['config' => array]
     */
    public const BLUEPRINT_BEFORE_PARSE = 'blueprint.beforeParse';

    /**
     * Dispatched after a blueprint is parsed.
     * Data: ['blueprint' => Blueprint]
     */
    public const BLUEPRINT_AFTER_PARSE = 'blueprint.afterParse';

    // ========================
    // Extension
    // ========================

    /**
     * Dispatched before a extension is activated.
     * Data: ['extension' => Extension]
     */
    public const EXTENSION_BEFORE_ACTIVATE = 'extension.beforeActivate';

    /**
     * Dispatched after a extension is activated.
     * Data: ['extension' => Extension]
     */
    public const EXTENSION_AFTER_ACTIVATE = 'extension.afterActivate';

    /**
     * Dispatched before a extension is deactivated.
     * Data: ['extension' => Extension]
     */
    public const EXTENSION_BEFORE_DEACTIVATE = 'extension.beforeDeactivate';

    /**
     * Dispatched after a extension is deactivated.
     * Data: ['extension' => Extension]
     */
    public const EXTENSION_AFTER_DEACTIVATE = 'extension.afterDeactivate';

    // ========================
    // Page
    // ========================

    /**
     * Dispatched before a page is saved.
     * Data: ['page' => Page, 'data' => array]
     */
    public const PAGE_BEFORE_SAVE = 'page.beforeSave';

    /**
     * Dispatched after a page is saved.
     * Data: ['page' => Page, 'data' => array]
     */
    public const PAGE_AFTER_SAVE = 'page.afterSave';

    /**
     * Dispatched after a new page revision was created.
     * Data: ['page' => string, 'version' => int, 'by' => string, 'summary' => string]
     */
    public const PAGE_REVISION_CREATED = 'page.revisionCreated';

    // ========================
    // File
    // ========================

    /**
     * Dispatched before a file is uploaded.
     * Data: ['filename' => string, 'mimeType' => string]
     */
    public const FILE_BEFORE_UPLOAD = 'file.beforeUpload';

    /**
     * Dispatched after a file is uploaded.
     * Data: ['file' => File]
     */
    public const FILE_AFTER_UPLOAD = 'file.afterUpload';

    /**
     * Dispatched before an uploaded file is deleted.
     * Listeners may clean up derived artefacts (crops, converted variants).
     * Data: ['file' => File, 'path' => string]
     */
    public const FILE_BEFORE_DELETE = 'file.beforeDelete';

    /**
     * Dispatched after an uploaded file was renamed.
     * Data: ['oldPath' => string, 'newPath' => string, 'oldName' => string, 'newName' => string]
     */
    public const FILE_AFTER_RENAME = 'file.afterRename';

    /**
     * Dispatched after an upload folder was renamed.
     * Data: ['oldPath' => string, 'newPath' => string] (relative to UPLOADS_DIR)
     */
    public const FILE_FOLDER_RENAMED = 'file.folderRenamed';

    /**
     * Dispatched after an upload folder was deleted.
     * Data: ['path' => string] (relative to UPLOADS_DIR)
     */
    public const FILE_FOLDER_DELETED = 'file.folderDeleted';

    // ========================
    // Rendered output (filters)
    // ========================

    /**
     * Filter applied to Markdown-rendered HTML before it is returned.
     * Value: string HTML. Data: ['entry' => mixed, 'field' => string]
     */
    public const CONTENT_MARKDOWN = 'content.markdown';

    /**
     * Filter applied to a full HTML response body before it is sent.
     * Value: string HTML. Data: ['status' => int]
     */
    public const PAGE_HTML = 'page.html';

    // ========================
    // API Tokens
    // ========================

    /**
     * Dispatched after an API token is created.
     * Data: ['token' => ApiToken]
     */
    public const API_TOKEN_CREATED = 'api-token.created';

    /**
     * Dispatched after an API token is revoked.
     * Data: ['token_id' => string]
     */
    public const API_TOKEN_REVOKED = 'api-token.revoked';

    /**
     * Dispatched after an API token is rotated (new secret, same ID).
     * Data: ['token_id' => string]
     */
    public const API_TOKEN_ROTATED = 'api-token.rotated';

    // ========================
    // CMS
    // ========================

    /**
     * Dispatched after all extensions are loaded.
     * Data: null
     */
    public const CMS_EXTENSIONS_LOADED = 'cms.extensions_loaded';

    /**
     * Dispatched during CMS bootstrap, before request handling.
     * Data: null
     */
    public const CMS_BOOTSTRAP = 'cms.bootstrap';

    /**
     * Dispatched at the end of request handling.
     * Data: null
     */
    public const CMS_SHUTDOWN = 'cms.shutdown';

    /**
     * Get a list of all defined hook names.
     *
     * @return array<string, string> Associative array of doc => event name.
     */
    public static function all(): array
    {
        $reflection = new \ReflectionClass(self::class);
        $hooks = [];
        foreach ($reflection->getConstants() as $name => $value) {
            $doc = $reflection->getConstant($name);
            // Get the doc comment for this constant
            $hooks[$name] = $value;
        }
        return $hooks;
    }
}
