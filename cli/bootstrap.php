<?php

declare(strict_types=1);

use gestalt\CLI\BackupCommand;
use gestalt\CLI\PublishScheduledCommand;
use gestalt\CLI\BlueprintSetCommand;
use gestalt\CLI\BlueprintShowCommand;
use gestalt\CLI\BlueprintValidateCommand;
use gestalt\CLI\ClearCacheCommand;
use gestalt\CLI\CollectionConfigCommand;
use gestalt\CLI\UpdateApplyCommand;
use gestalt\CLI\UpdateCheckCommand;
use gestalt\CLI\UpdateRollbackCommand;
use gestalt\CLI\UpdateStatusCommand;
use gestalt\CLI\UpdateTrustAddCommand;
use gestalt\CLI\UpdateTrustListCommand;
use gestalt\CLI\UpdateTrustRemoveCommand;
use gestalt\CLI\CollectionDeleteCommand;
use gestalt\CLI\Commands;
use gestalt\CLI\ContentMigrateCommand;
use gestalt\CLI\CreateAdminCommand;
use gestalt\CLI\DocsCommand;
use gestalt\CLI\DoctorCommand;
use gestalt\CLI\ExportManifestCommand;
use gestalt\CLI\ExportSourceCommand;
use gestalt\CLI\ExportStaticCommand;
use gestalt\CLI\ExportVerifyCommand;
use gestalt\CLI\ExtDiffCommand;
use gestalt\CLI\ExtensionActivateCommand;
use gestalt\CLI\ExtensionDeactivateCommand;
use gestalt\CLI\ExtensionInstallCommand;
use gestalt\CLI\ExtensionListCommand;
use gestalt\CLI\ExtensionPreviewCommand;
use gestalt\CLI\ExtensionRemoveCommand;
use gestalt\CLI\ImportCommand;
use gestalt\CLI\MakeCollectionCommand;
use gestalt\CLI\MakeEntryCommand;
use gestalt\CLI\MakeExtensionCommand;
use gestalt\CLI\MediaProtectCommand;
use gestalt\CLI\MediaUnprotectCommand;
use gestalt\CLI\ManagedOffCommand;
use gestalt\CLI\ManagedOnCommand;
use gestalt\CLI\ManagedStatusCommand;
use gestalt\CLI\MigrateRunCommand;
use gestalt\CLI\McpAuditPruneCommand;
use gestalt\CLI\RestoreCommand;

/**
 * cli/bootstrap — the command set, shared by the binary and its tests.
 *
 * Decision 0031 keeps this layer honest: the console MECHANICS
 * (Console/Commands/Command) are Core in core/cli/, but the commands that
 * touch a domain live here next to the entry point — the same transport
 * position api/ holds for the web. CoreBoundaryTest scans core/ and finds
 * nothing but mechanics; the domain calls (`Collection`, the content
 * module's cache keys) sit on the transport side of the line, exactly as
 * the endpoints' do.
 *
 * Requires are explicit (no autoload guessing for this directory): the
 * entry point, the panel-less CI run and the test suite all load the same
 * file. Constants mirror index.php so a command sees the same installation
 * the web does. Returns a Commands registry with the shipped set.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
if (!defined('CONTENT_DIR')) {
    define('CONTENT_DIR', BASE_PATH . '/content');
}
if (!defined('SITE_DIR')) {
    define('SITE_DIR', BASE_PATH . '/site');
}
if (!defined('SITE_CONFIG_FILE')) {
    define('SITE_CONFIG_FILE', SITE_DIR . '/config.php');
}
if (!defined('SITE_MANAGED_FILE')) {
    define('SITE_MANAGED_FILE', SITE_DIR . '/managed.php');
}
if (!defined('SITE_UPDATE_TRUST_FILE')) {
    define('SITE_UPDATE_TRUST_FILE', SITE_DIR . '/update-trust.php');
}
if (!defined('UPLOADS_DIR')) {
    define('UPLOADS_DIR', BASE_PATH . '/uploads');
}
if (!defined('MEDIA_DIR')) {
    define('MEDIA_DIR', BASE_PATH . '/media');
}
if (!defined('CONTENT_COLLECTIONS_DIR')) {
    define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');
}
if (!defined('CONTENT_TRASH_DIR')) {
    define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');
}
if (!defined('CONTENT_REVISIONS_DIR')) {
    define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');
}
if (!defined('SITE_TEMPLATES_DIR')) {
    define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');
}
if (!defined('SITE_COMPONENTS_DIR')) {
    define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');
}

require_once BASE_PATH . '/core/autoloader.php';
require_once BASE_PATH . '/core/version.php';
require_once BASE_PATH . '/core/helpers.php';

require_once __DIR__ . '/commands/blueprint-set-command.php';
require_once __DIR__ . '/commands/blueprint-show-command.php';
require_once __DIR__ . '/commands/blueprint-validate-command.php';
require_once __DIR__ . '/commands/clear-cache-command.php';
require_once __DIR__ . '/commands/update-command.php';
require_once __DIR__ . '/commands/update-trust-command.php';
require_once __DIR__ . '/commands/collection-delete-command.php';
require_once __DIR__ . '/commands/collection-config-command.php';
require_once __DIR__ . '/commands/content-migrate-command.php';
require_once __DIR__ . '/commands/create-admin-command.php';
require_once __DIR__ . '/commands/docs-command.php';
require_once __DIR__ . '/commands/doctor-command.php';
require_once __DIR__ . '/commands/export-manifest-command.php';
require_once __DIR__ . '/commands/export-source-command.php';
require_once __DIR__ . '/commands/export-static-command.php';
require_once __DIR__ . '/commands/export-verify-command.php';
require_once __DIR__ . '/commands/ext-activate-command.php';
require_once __DIR__ . '/commands/ext-deactivate-command.php';
require_once __DIR__ . '/commands/ext-diff-command.php';
require_once __DIR__ . '/commands/ext-install-command.php';
require_once __DIR__ . '/commands/ext-list-command.php';
require_once __DIR__ . '/commands/ext-preview-command.php';
require_once __DIR__ . '/commands/ext-remove-command.php';
require_once __DIR__ . '/commands/import-command.php';
require_once __DIR__ . '/commands/make-collection-command.php';
require_once __DIR__ . '/commands/make-entry-command.php';
require_once __DIR__ . '/commands/make-extension-command.php';
require_once __DIR__ . '/commands/media-protect-command.php';
require_once __DIR__ . '/commands/media-unprotect-command.php';
require_once __DIR__ . '/commands/managed-off-command.php';
require_once __DIR__ . '/commands/managed-on-command.php';
require_once __DIR__ . '/commands/managed-status-command.php';
require_once __DIR__ . '/commands/migrate-run-command.php';
require_once __DIR__ . '/commands/mcp-audit-prune-command.php';
require_once __DIR__ . '/commands/backup-command.php';
require_once __DIR__ . '/commands/restore-command.php';
require_once __DIR__ . '/commands/publish-scheduled-command.php';

$commands = new Commands();
$commands->register(new BlueprintSetCommand());
$commands->register(new BlueprintShowCommand());
$commands->register(new BlueprintValidateCommand());
$commands->register(new ClearCacheCommand());
$commands->register(new CollectionConfigCommand());
$commands->register(new UpdateStatusCommand());
$commands->register(new UpdateCheckCommand());
$commands->register(new UpdateApplyCommand());
$commands->register(new UpdateRollbackCommand());
$commands->register(new UpdateTrustListCommand());
$commands->register(new UpdateTrustAddCommand());
$commands->register(new UpdateTrustRemoveCommand());
$commands->register(new CollectionDeleteCommand());
$commands->register(new ContentMigrateCommand());
$commands->register(new CreateAdminCommand());
$commands->register(new DocsCommand());
$commands->register(new DoctorCommand());
$commands->register(new ExportManifestCommand());
$commands->register(new ExportSourceCommand(CONTENT_DIR));
$commands->register(new ExportStaticCommand());
$commands->register(new ExportVerifyCommand());
$commands->register(new ExtensionActivateCommand());
$commands->register(new ExtensionDeactivateCommand());
$commands->register(new ExtDiffCommand());
$commands->register(new ExtensionInstallCommand());
$commands->register(new ExtensionListCommand());
$commands->register(new ExtensionPreviewCommand());
$commands->register(new ExtensionRemoveCommand());
$commands->register(new ImportCommand());
$commands->register(new MakeCollectionCommand());
$commands->register(new MakeEntryCommand());
$commands->register(new MakeExtensionCommand());
$commands->register(new MediaProtectCommand());
$commands->register(new MediaUnprotectCommand());
$commands->register(new ManagedOffCommand());
$commands->register(new ManagedOnCommand());
$commands->register(new ManagedStatusCommand());
$commands->register(new MigrateRunCommand());
$commands->register(new McpAuditPruneCommand());
$commands->register(new BackupCommand());
$commands->register(new RestoreCommand());
$commands->register(new PublishScheduledCommand());

return $commands;
