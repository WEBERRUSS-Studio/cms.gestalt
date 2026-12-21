# The permission catalogue

GENERATED — never hand-written: `php tests/fixtures/api/build-permissions-catalog.php`;
`tests/core/ApiPermissionsCatalogTest` regenerates and byte-compares, so the
catalogue and the gate cannot drift. The names and the ladder are read from the
auth gate's own source (`core/security/auth-permissions.php`); the "what it gates"
column is measured from the tree.

An API token exercises the permissions it was issued with, intersected with the
bound user's role — a token never widens its user (the least-privilege posture,
the project's own). The catalogue is the integrator's first read of what the API
can be asked to do.

## The role ladder

| Role | What it is | Permissions |
| --- | --- | --- |
| `admin` | everything incl. structure (blueprints/collections), settings, users | `page.view`, `page.edit`, `page.create`, `page.delete`, `page.blueprint`, `collection.view`, `collection.edit`, `collection.create`, `collection.delete`, `entry.view`, `entry.edit`, `entry.create`, `entry.delete`, `file.view`, `file.edit`, `file.create`, `file.delete`, `site.settings`, `user.manage`, `cache.clear`, `admin` |
| `redakteur` | full content control (pages, entries, files, trash), but NO structure changes | `page.view`, `page.edit`, `page.create`, `page.delete`, `collection.view`, `entry.view`, `entry.edit`, `entry.create`, `entry.delete`, `file.view`, `file.edit`, `file.create`, `file.delete`, `mcp.read`, `mcp.draft.write` |
| `autor` | creates and edits content, cannot delete anything | `page.view`, `page.edit`, `collection.view`, `entry.view`, `entry.edit`, `entry.create`, `file.view`, `file.create`, `mcp.read`, `mcp.draft.write` |
| `mitarbeiter` | read-only access to the panel | `page.view`, `collection.view`, `entry.view`, `file.view`, `mcp.read` |

The `admin` role short-circuits the permission check — it holds every name; its
listed set is the gate's own enumeration.

## The permission index

| Permission | Roles holding it | What it gates |
| --- | --- | --- |
| `admin` | admin | `api/components/index.php`, `api/extensions/index.php`, `api/extensions/settings.php`, `api/extensions/show.php`, `api/update/apply.php`, `api/update/check.php`, `api/update/download.php`, `api/update/info.php`, `api/update/log.php`, `api/update/rollback.php`, `api/update/schedule.php`, `extensions/protected-media/api.php`, `extensions/protected-media/panel.php`, `extensions/webhooks/api.php`, `extensions/webhooks/panel.php` |
| `cache.clear` | admin | `api/cache.php` |
| `collection.create` | admin | `api/collections/create.php`, `api/collections/duplicate.php` |
| `collection.delete` | admin | `api/collections/delete.php` |
| `collection.edit` | admin | `api/blueprints/index.php`, `api/blueprints/update.php`, `api/collections/update.php` |
| `collection.view` | admin, redakteur, autor, mitarbeiter | `api/blueprints/docs.php`, `api/blueprints/show.php`, `api/collections/index.php`, `api/collections/show.php`, `api/locales/translations.php` |
| `entry.create` | admin, redakteur, autor | `api/entries/bulk-translate.php`, `api/entries/create.php`, `api/entries/duplicate.php`, `api/entries/translate.php` |
| `entry.delete` | admin, redakteur | `api/entries/delete.php`, `api/trash/delete.php`, `api/trash/restore.php` |
| `entry.edit` | admin, redakteur, autor | `api/entries/claim.php`, `api/entries/update.php`, `api/revisions/restore.php` |
| `entry.view` | admin, redakteur, autor, mitarbeiter | `api/activity/index.php`, `api/entries/index.php`, `api/entries/show.php`, `api/locales/translations.php`, `api/revisions/diff.php`, `api/revisions/index.php`, `api/revisions/show.php`, `api/search.php`, `api/trash/index.php`, `api/trash/show.php` |
| `file.create` | admin, redakteur, autor | `api/files/folders.php`, `api/files/upload.php` |
| `file.delete` | admin, redakteur | `api/files/delete.php`, `api/files/folder-delete.php` |
| `file.edit` | admin, redakteur | `api/files/folder-rename.php`, `api/files/rename.php`, `extensions/password/api.php`, `extensions/password/panel.php` |
| `file.view` | admin, redakteur, autor, mitarbeiter | `api/files/index.php`, `api/files/thumbnail.php`, `api/files/usage-index.php`, `api/files/usage.php` |
| `mcp.draft.write` | redakteur, autor | `create_entry_draft` (MCP), `create_page_draft` (MCP), `set_media_metadata` (MCP), `set_translation_draft` (MCP), `update_entry_draft` (MCP), `update_page_draft` (MCP) |
| `mcp.read` | redakteur, autor, mitarbeiter | `collection_overview` (MCP), `get_entry` (MCP), `get_globals` (MCP), `get_page` (MCP), `list_collections` (MCP), `list_entries` (MCP), `list_media` (MCP), `list_pages` (MCP), `read_blueprint` (MCP), `report_duplicates` (MCP), `report_locale_gaps` (MCP), `report_missing_alt_texts` (MCP), `report_missing_fields` (MCP), `report_stale_entries` (MCP) |
| `page.blueprint` | admin | `api/pages/blueprint.php` |
| `page.create` | admin, redakteur | `api/pages/bulk-translate.php`, `api/pages/create.php`, `api/pages/translate.php` |
| `page.delete` | admin, redakteur | `api/pages/delete.php` |
| `page.edit` | admin, redakteur, autor | `api/pages/claim.php`, `api/pages/update.php`, `api/revisions/restore.php` |
| `page.view` | admin, redakteur, autor, mitarbeiter | `api/locales/index.php`, `api/locales/translations.php`, `api/locales/ui.php`, `api/pages/index.php`, `api/pages/show.php`, `api/revisions/diff.php`, `api/revisions/index.php`, `api/revisions/show.php`, `api/site.php` |
| `site.settings` | admin | `api/locales/diff.php`, `api/locales/index.php`, `api/site.php` |
| `user.manage` | admin | `api/tokens/create.php`, `api/tokens/index.php`, `api/tokens/revoke.php`, `api/tokens/rotate.php`, `api/users/create.php`, `api/users/delete.php`, `api/users/index.php`, `api/users/update.php`, `extensions/mcp/panel-audit.php` |

