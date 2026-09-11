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
    // Plugin
    // ========================

    /**
     * Dispatched before a plugin is activated.
     * Data: ['plugin' => Plugin]
     */
    public const PLUGIN_BEFORE_ACTIVATE = 'plugin.beforeActivate';

    /**
     * Dispatched after a plugin is activated.
     * Data: ['plugin' => Plugin]
     */
    public const PLUGIN_AFTER_ACTIVATE = 'plugin.afterActivate';

    /**
     * Dispatched before a plugin is deactivated.
     * Data: ['plugin' => Plugin]
     */
    public const PLUGIN_BEFORE_DEACTIVATE = 'plugin.beforeDeactivate';

    /**
     * Dispatched after a plugin is deactivated.
     * Data: ['plugin' => Plugin]
     */
    public const PLUGIN_AFTER_DEACTIVATE = 'plugin.afterDeactivate';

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
     * Dispatched after all plugins are loaded.
     * Data: null
     */
    public const CMS_PLUGINS_LOADED = 'cms.plugins_loaded';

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
