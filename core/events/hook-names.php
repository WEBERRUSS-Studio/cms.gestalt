<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Hook Names
 *
 * The registry of event/hook names gestalt CMS fires. It is the catalogue an
 * extension author reads, so it carries two promises, and both are enforced by
 * `tests/core/HookNameRegistryTest`:
 *
 *  - **complete** — every hook a first-party file dispatches or subscribes to is
 *    declared here, and no call site spells its name as a string literal;
 *  - **true** — every name declared here is fired by something. A name nothing
 *    dispatches is not a contract, it is a listener that never wakes up with no
 *    error anywhere, so it is not advertised: it is either fired or deleted.
 *
 * All event names follow the pattern: {domain}.{action}
 *
 * Two values keep an older spelling — `cms.extensions_loaded`,
 * `entry.translation_deleted`, `page.translation_deleted` use `_` where the
 * pattern says camelCase. The string is the wire contract extensions bind to,
 * so renaming it is a compatibility act with its own decision record, not a
 * drive-by edit here.
 */
class HookNames
{
    // ========================
    // Entry Lifecycle
    // ========================

    /**
     * Dispatched after an entry has been created.
     * Data: Entry
     */
    public const ENTRY_CREATED = 'entry.created';

    /**
     * Dispatched after an entry has been saved.
     * Data: Entry
     */
    public const ENTRY_UPDATED = 'entry.updated';

    /**
     * Dispatched after an entry has been deleted or moved to the trash.
     * Data: Entry
     */
    public const ENTRY_DELETED = 'entry.deleted';

    /**
     * Dispatched after an entry has been duplicated.
     * Data: ['source' => string, 'target' => string, 'collection' => string]
     */
    public const ENTRY_DUPLICATED = 'entry.duplicated';

    /**
     * Dispatched after an entry has been restored from the trash.
     * Data: ['collection' => string, 'slug' => string, 'filename' => string, 'by' => string]
     */
    public const ENTRY_RESTORED = 'entry.restored';

    /**
     * Dispatched after an entry has been moved to the trash.
     * Data: ['collection' => string, 'entry' => string, 'filename' => string, 'by' => string]
     */
    public const ENTRY_TRASHED = 'entry.trashed';

    /**
     * Dispatched after a translation of an entry has been created.
     * Data: [Entry $entry, Entry $translation, string $locale]
     */
    public const ENTRY_TRANSLATED = 'entry.translated';

    /**
     * Dispatched after one locale file of an entry has been deleted.
     * Data: [Entry $entry, string $locale]
     */
    public const ENTRY_TRANSLATION_DELETED = 'entry.translation_deleted';

    /**
     * Dispatched after a new entry revision was created.
     * Data: ['collection' => string, 'entry' => string, 'version' => int, 'by' => string, 'summary' => string]
     */
    public const ENTRY_REVISION_CREATED = 'entry.revisionCreated';

    /**
     * Dispatched after an entry was rolled back to an older revision.
     * Data: ['collection' => string, 'entry' => string, 'fromVersion' => int, 'by' => string]
     */
    public const ENTRY_REVISION_RESTORED = 'entry.revisionRestored';

    // ========================
    // Page
    // ========================

    /**
     * Dispatched after a page has been created.
     * Data: Page
     */
    public const PAGE_CREATED = 'page.created';

    /**
     * Dispatched after a page has been saved.
     * Data: Page
     */
    public const PAGE_UPDATED = 'page.updated';

    /**
     * Dispatched after a page has been deleted.
     * Data: Page
     */
    public const PAGE_DELETED = 'page.deleted';

    /**
     * Dispatched after a translation of a page has been created.
     * Data: [Page $source, Page $translation, string $locale]
     */
    public const PAGE_TRANSLATED = 'page.translated';

    /**
     * Dispatched after one locale file of a page has been deleted.
     * Data: [Page $page, string $locale]
     */
    public const PAGE_TRANSLATION_DELETED = 'page.translation_deleted';

    /**
     * Dispatched after a new page revision was created.
     * Data: ['page' => string, 'version' => int, 'by' => string, 'summary' => string]
     */
    public const PAGE_REVISION_CREATED = 'page.revisionCreated';

    // ========================
    // Blueprint
    // ========================

    /**
     * Dispatched when a field type is registered.
     * Data: ['type' => string, 'config' => array]
     */
    public const BLUEPRINT_FIELD_TYPE_REGISTER = 'blueprint.field-type.register';

    // ========================
    // Extension lifecycle
    // ========================

    /**
     * Dispatched after an extension has been activated.
     * Data: Extension
     */
    public const EXTENSION_ACTIVATED = 'extension.activated';

    /**
     * Dispatched after an extension has been deactivated.
     * Data: Extension
     */
    public const EXTENSION_DEACTIVATED = 'extension.deactivated';

    /**
     * Dispatched after an extension has been uninstalled.
     * Data: Extension
     */
    public const EXTENSION_UNINSTALLED = 'extension.uninstalled';

    // ========================
    // Authentication
    // ========================

    /**
     * Dispatched after a user has authenticated.
     * Data: array the user record, or null
     */
    public const AUTH_LOGIN = 'auth.login';

    /**
     * Dispatched before the session is destroyed on logout.
     * Data: null
     */
    public const AUTH_LOGOUT = 'auth.logout';

    // ========================
    // Self-update
    // ========================

    /**
     * Dispatched after an update check has completed, cached or not.
     * Data: array {ok, update_available, latest_version, channel, message}
     */
    public const UPDATE_CHECKED = 'update.checked';

    /**
     * Dispatched after an update has been applied.
     * Data: string the applied version
     */
    public const UPDATE_APPLIED = 'update.applied';

    /**
     * Dispatched after an update attempt has failed.
     * Data: string the error message
     */
    public const UPDATE_FAILED = 'update.failed';

    // ========================
    // File
    // ========================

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

    /**
     * Filter applied to the resolved frontend template path (v1.3 TASK-14).
     * Value: ?string absolute path (null when the site has no such template).
     * Data: ['name' => string] — the template name as written in content.
     *
     * The door is Router::templateFile, the one gate every frontend render
     * (page, collection, entry) goes through. The filtered value is never
     * trusted: it only wins when it is a real file inside the installation.
     * A package may override by declaring a `templates` directory in its
     * manifest (no code) or by naming a hook file for this event (code).
     */
    public const TEMPLATE_FILE = 'template.file';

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
     * Get a list of all defined hook names.
     *
     * Boundary rules read this list (CoreBoundaryTest's hook rule for
     * modules/ and extensions/); HookNameRegistryTest is what keeps it a
     * description of what actually runs.
     *
     * @return array<string, string> Constant name => hook name.
     */
    public static function all(): array
    {
        return (new \ReflectionClass(self::class))->getConstants();
    }
}
