# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased] - 2026-05-31

### UI/UX Improvements

#### Added

- **Martian Mono font** (`panel/index.php`, `panel/css/admin.css`, `style.css`, `site/templates/*.php`, `core/router.php`) — Added Google Fonts import for Martian Mono (weight 300); updated `--font-family` and added `--font-mono` CSS variable to `'Martian Mono', monospace`; replaced 8 hardcoded `font-family` declarations across forms, buttons, editor textarea, toolbar, tags input, and markdown editor to use `var(--font-family)`; updated CSP in `core/security/headers.php` to allow `fonts.googleapis.com` and `fonts.gstatic.com`; applied same font to frontend via `style.css` `--font-family` variable, all 9 site templates, and the 404 page in `core/router.php` ([`panel/index.php`](panel/index.php), [`panel/css/admin.css`](panel/css/admin.css), [`core/security/headers.php`](core/security/headers.php), [`style.css`](style.css), [`site/templates/`](site/templates/), [`core/router.php`](core/router.php))

#### Changed

- **Semantic color tokens** (`style.css`, `panel/css/admin.css`) — Replaced 50+ hardcoded hex colors with semantic CSS variables for status, roles, file types, and alerts; added `--color-bg-light` and `--color-bg-hover` grayscale utility tokens ([`style.css`](style.css), [`panel/css/admin.css`](panel/css/admin.css))
- **Sidebar white theme** (`panel/css/admin.css`) — Changed `.sidebar` background from black (`--color-secondary`) to white (`--color-white`) with black text; added `border-right` black vertical separator; inverted all internal sidebar styling: header border, logo color, nav link color, hover/active states, and footer border from white-on-black to black-on-white ([`panel/css/admin.css`](panel/css/admin.css))

### Bug Fixes

#### Fixed

- **Blank panel screen** (`panel/js/store.js`) — Removed syntax-breaking space in `this.state` property assignment (`this. state` → `this.state`) that prevented the `Store` class from parsing, causing a cascade failure where `app.js` could not call `showApp()` or `showLogin()`, leaving both screens hidden ([`panel/js/store.js`](panel/js/store.js))
- **404 page parse error** (`core/router.php`) — Fixed PHP parse error in `renderNotFound()`: single quotes around `'Martian Mono'` in the inline CSS `font-family` terminated the outer single-quoted HTML string, causing `unexpected identifier "Martian"` on line 355; changed CSS quotes to double quotes (`"Martian Mono"`) ([`core/router.php`](core/router.php))
- **Cache write warning cascading to 500** (`core/cache/cache.php`) — Added `@` error suppression to `file_put_contents()` in `set()`: the call was wrapped in try-catch (handles exceptions) but PHP warnings still leaked through and were caught by the custom error handler in `api/bootstrap.php`, which converted them to 500 JSON responses; the `set()` method already returns `false` on failure, so suppressing the warning prevents the cascade while preserving the fallback behavior ([`core/cache/cache.php`](core/cache/cache.php))
- **Admin panel layout broken** (`panel/css/admin.css`) — Fixed critical bug where all spacing and typography css variables were self-referencing circular pointers (`--space-8px: var(--space-8px)`) instead of actual values, causing zero margins/padding/font-sizes throughout the entire admin interface; replaced with correct pixel/rem values matching `style.css` definition ([`panel/css/admin.css`](panel/css/admin.css))

### Branding

#### Changed

- **CMS name** — renamed product name from "CMS" to "gestalt" throughout all source files; updated sidebar logo, frontend header fallback, PHPDoc blocks, and inline comments; comments adjusted to lowercase per naming conventions ([`panel/index.php`](panel/index.php), [`panel/js/api.js`](panel/js/api.js), [`site/snippets/header.php`](site/snippets/header.php), [`index.php`](index.php), [`core/`](core/), [`api/`](api/), [`readme.md`](readme.md))

### Backend UI/UX Improvements — Phase 2 Core Improvements

#### Added

- **Drag-and-drop file upload** (`panel/js/app.js`) — Drop zone at top of files page with visual feedback during drag (highlight/outline); supports multiple file drag-and-drop; large drop zone when no files exist ("Drop files here or click to upload"), compact drop zone in header when files exist; validates files before upload ([`panel/js/app.js`](panel/js/app.js))
- **Per-file upload progress** (`panel/js/app.js`) — Sequential file uploads with individual progress bars showing filename, percentage fill bar, and success/error status icon; progress container auto-clears after all uploads complete ([`panel/js/app.js`](panel/js/app.js))
- **Modal file picker** (`panel/js/app.js`) — Replaced `browseFiles()` navigation (which lost context) with modal overlay showing file grid; reuses existing file grid rendering; on file click populates target field (stored in `window._fileInputTarget`) and closes modal; includes search filter and image thumbnails ([`panel/js/app.js`](panel/js/app.js))
- **Structure field implementation** (`panel/js/app.js`) — Replaced placeholder with full repeatable blocks editor; each block renders nested fields from structure config (text, textarea, number, date, time, url, email); "Add Block" button appends new blocks; "Remove" button (× icon) removes blocks with auto re-indexing; data serialized as array of objects ([`panel/js/app.js`](panel/js/app.js))
- **File rename API** (`api/files/rename.php`) — NEW POST endpoint with `oldName` and `newName` params; auth + CSRF check; validates filenames with `pathvalidator::validateFilename()`; validates paths with `pathvalidator::safeFilePath()`; checks old file exists and new name not taken; uses `rename()` to rename file; returns success/error JSON ([`api/files/rename.php`](api/files/rename.php))
- **File rename UI** (`panel/js/app.js`) — Pencil icon button in file actions; on click replaces filename with inline input field; save/cancel buttons appear; handles Enter (save) and Escape (cancel) keys; calls `store.renameFile()` with API integration ([`panel/js/app.js`](panel/js/app.js))
- **File rename API client** (`panel/js/api.js`) — New `renameFile(oldName, newName)` method posting to `/api/files/rename.php` ([`panel/js/api.js`](panel/js/api.js))
- **File rename store method** (`panel/js/store.js`) — New `renameFile(oldName, newName)` async method with loading state and file list refresh on success ([`panel/js/store.js`](panel/js/store.js))
- **Bulk file operations** (`panel/js/app.js`) — Checkbox selection on each file item; "Select All" checkbox in file browser header; floating bulk action bar appears at bottom when files selected (shows count); actions include "Delete Selected" (with confirmation) and "Copy URLs" ([`panel/js/app.js`](panel/js/app.js))
- **Blueprint presets** (`panel/js/app.js`) — "Load Preset" button in blueprint editor header; preset modal with 5 content type presets (Blog Post, Portfolio Item, Team Member, Product, Event); preset fields merge with existing fields (skips duplicates, warns user via confirm dialog); stores presets as JavaScript data in `BLUEPRINT_PRESETS` constant ([`panel/js/app.js`](panel/js/app.js))
- **Collection duplication API** (`api/collections/duplicate.php`) — NEW POST endpoint with `name` (source) and `newName` params; auth + CSRF check; validates collection names; checks source exists and target doesn't exist; uses `_recursiveCopy()` helper to clone directory with all files; updates `_config.yml` with new name via `preg_replace`; returns success/error JSON ([`api/collections/duplicate.php`](api/collections/duplicate.php))
- **Collection duplication UI** (`panel/js/app.js`) — "Duplicate" button (copy icon) on collection cards next to delete button; prompts for new collection name via browser `prompt()`; sanitizes name (lowercase, hyphens only); calls `store.duplicateCollection()` and refreshes collection list on success ([`panel/js/app.js`](panel/js/app.js))
- **Collection duplication API client** (`panel/js/api.js`) — New `duplicateCollection(name, newName)` method posting to `/api/collections/duplicate.php` ([`panel/js/api.js`](panel/js/api.js))
- **Collection duplication store method** (`panel/js/store.js`) — New `duplicateCollection(name, newName)` async method with loading state ([`panel/js/store.js`](panel/js/store.js))
- **Drag-and-drop CSS** (`panel/css/admin.css`) — New styles for `.drop-zone`, `.drop-zone--active`, `.drop-zone--compact`, `.upload-progress`, `.upload-progress-bar`, `.upload-progress-bar-fill`, `.upload-progress-status` with dashed borders, hover states, and progress animations ([`panel/css/admin.css`](panel/css/admin.css))
- **Modal file picker CSS** (`panel/css/admin.css`) — New styles for `.file-picker-modal`, `.file-picker-grid` reusing existing file grid styles with modal overlay pattern ([`panel/css/admin.css`](panel/css/admin.css))
- **Structure field CSS** (`panel/css/admin.css`) — New styles for `.structure-field`, `.structure-blocks`, `.structure-block`, `.structure-block-header`, `.structure-block-content`, `.structure-field-item`, `.structure-add-btn`, `.structure-remove-btn` with block headers, remove buttons, and nested field layouts ([`panel/css/admin.css`](panel/css/admin.css))
- **Rename UI CSS** (`panel/css/admin.css`) — New styles for `.rename-input`, `.btn-rename` with inline input styling matching existing form inputs ([`panel/css/admin.css`](panel/css/admin.css))
- **Bulk operations CSS** (`panel/css/admin.css`) — New styles for `.file-checkbox`, `.select-all-wrapper`, `.bulk-action-bar`, `.bulk-count` with floating bottom bar, checkbox positioning, and action button styling ([`panel/css/admin.css`](panel/css/admin.css))
- **Preset modal CSS** (`panel/css/admin.css`) — New styles for `.preset-modal`, `.preset-grid`, `.preset-card`, `.preset-field-count` with card grid layout and hover effects ([`panel/css/admin.css`](panel/css/admin.css))
- **Duplicate button CSS** (`panel/css/admin.css`) — New styles for `.btn-duplicate` with hover state matching existing button patterns ([`panel/css/admin.css`](panel/css/admin.css))

#### Changed

- **Files page layout** — Added drag-and-drop zone at top (large when empty, compact when files exist); added upload progress container; added file checkboxes for bulk selection; added "Select All" checkbox in header; added `multiple` attribute to file input ([`panel/js/app.js`](panel/js/app.js))
- **File item layout** — Added `position: relative` to `.file-item` for checkbox positioning; added rename button (pencil icon) to file actions; added checkbox in top-left corner ([`panel/js/app.js`](panel/js/app.js), [`panel/css/admin.css`](panel/css/admin.css))
- **`handleFileUpload()`** — Rewritten to handle multiple files sequentially with per-file progress tracking using random IDs; shows progress bars during upload and success/error icons on completion ([`panel/js/app.js`](panel/js/app.js))
- **`browseFiles()`** — Replaced `router.navigate('#/files')` with `openFilePickerModal()` call to preserve editing context ([`panel/js/app.js`](panel/js/app.js))
- **Structure field rendering** — Replaced placeholder text ("will be available in future update") with full repeatable blocks editor using `renderStructureBlock()`, `addStructureBlock()`, `removeStructureBlock()` helpers ([`panel/js/app.js`](panel/js/app.js))
- **Blueprint editor header** — Added "Load Preset" button next to "Preview Form" and "Save Blueprint" ([`panel/js/app.js`](panel/js/app.js))
- **Collection cards** — Added "Duplicate" button (copy icon) between Settings and Delete buttons ([`panel/js/app.js`](panel/js/app.js))

#### Technical Details

- Drag-and-drop uses native HTML5 `dragover`, `dragleave`, `drop` events with `DataTransfer` API to programmatically set files on hidden file input
- Upload progress uses random IDs (`Math.random().toString(36)`) to track individual file uploads with DOM-based progress bars
- Modal file picker reuses existing file grid rendering logic and loads files via `store.loadFiles()`
- Structure blocks store field definitions in `data-structure-fields` JSON attribute for dynamic block addition
- File rename validates both old and new names with `pathvalidator::validateFilename()` and checks path safety with `pathvalidator::safeFilePath()`
- Collection duplication uses `_recursiveCopy()` helper that scans directory with `scandir()`, creates subdirectories, and copies files with `file_get_contents()`/`file_put_contents()`
- Bulk selection state stored in `window._selectedFiles` array, persisted across renders
- Blueprint presets stored as `BLUEPRINT_PRESETS` constant with 5 presets (blog-post, portfolio-item, team-member, product, event) totaling 35 predefined fields
- All new CSS follows existing black & white wireframe design system with CSS variables

### Backend UI/UX Improvements — Phase 1 Quick Wins

#### Added

- **Thumbnail generation for images** (`core/files/file.php`) — New methods `isImage()`, `type()`, `thumbnailUrl()`, `hasThumbnail()`, `generateThumbnail()` for automatic thumbnail creation using GD library; thumbnails cached as `_thumb.jpg` alongside originals ([`core/files/file.php`](core/files/file.php))
- **Thumbnail API endpoint** (`api/files/thumbnail.php`) — NEW endpoint to generate and serve image thumbnails as JPEG; supports configurable width/height with aspect ratio preservation; SVG files served as-is ([`api/files/thumbnail.php`](api/files/thumbnail.php))
- **Enhanced file list API** (`api/files/index.php`) — File index now returns `thumbnail_url`, `has_thumbnail`, `file_type` category (image/document/video/audio/archive/other); search filter support via `?q=` query parameter; thumbnail files (`_thumb.jpg`) excluded from listing ([`api/files/index.php`](api/files/index.php))
- **Enhanced collection list API** (`api/collections/index.php`) — Collection index now returns `entry_count` (number of entries), `last_modified` (unix timestamp of most recent entry), and `template` (render template name) for richer collection cards ([`api/collections/index.php`](api/collections/index.php))
- **File browser with thumbnails** (`panel/js/app.js`) — File grid now displays image thumbnails with lazy loading, file type badges with color coding, and hover-reveal action buttons ([`panel/js/app.js`](panel/js/app.js))
- **File search** (`panel/js/app.js`) — Real-time text filter for file browser with instant name matching ([`panel/js/app.js`](panel/js/app.js))
- **Copy URL button** (`panel/js/app.js`) — One-click clipboard copy for file URLs with visual feedback and toast confirmation ([`panel/js/app.js`](panel/js/app.js))
- **Enhanced collection cards** (`panel/js/app.js`) — Collection cards now show entry count badge, last modified date, template name, and field count with icon indicators ([`panel/js/app.js`](panel/js/app.js))
- **Toast notification system** (`panel/js/app.js`) — Full-featured toast system with 4 types (success/error/warning/info), SVG icons, auto-dismiss progress bar, close button, and slide-in/out animations ([`panel/js/app.js`](panel/js/app.js))
- **Loading overlay** (`panel/js/app.js`) — Full-screen loading overlay with spinner and backdrop blur for async operations (upload, delete, save) ([`panel/js/app.js`](panel/js/app.js))
- **Empty state designs** (`panel/css/admin.css`) — Dedicated empty states for file browser and collection list with icons and helpful descriptions ([`panel/css/admin.css`](panel/css/admin.css))
- **File type category detection** (`panel/js/app.js`) — `getFileTypeCategory()` helper classifies files into image/document/video/audio/archive/other with color-coded badges ([`panel/js/app.js`](panel/js/app.js))

#### Changed

- **File browser UI** — Replaced icon-only file items with card-based grid showing thumbnails, type badges, size, and action buttons on hover
- **Collection cards** — Enhanced with top accent bar on hover, structured meta items with icons, entry count badges, and template indicators
- **Toast notifications** — Upgraded from simple text toasts to rich notifications with icons, titles, progress bars, and type-specific colors
- **Action feedback** — All destructive actions (delete, upload, save) now show loading overlay and proper success/error toasts instead of alerts
- **CSS architecture** — Added dedicated sections for file browser, loading states, toast notifications, copy buttons, and empty states ([`panel/css/admin.css`](panel/css/admin.css))

#### Technical Details

- Thumbnail generation uses PHP GD library with `imagecreatetruecolor()` and `imagecopyresampled()` for high-quality resizing
- Thumbnails are cached on disk and checked before regenerating (write-once, read-many pattern)
- Toast auto-dismiss uses CSS animations with configurable duration (default 4s)
- Loading overlay uses `backdrop-filter: blur()` for modern glass effect
- File search is client-side with `data-filename` attributes for instant filtering
- Clipboard API with fallback to `document.execCommand('copy')` for older browsers

### Backend UI/UX Improvements — Phase 1 Quick Wins (Iteration v2)

#### Added

- **Collection create wizard** (`panel/js/app.js`) — Multi-step modal wizard for creating new collections with 4 steps: basic info (name/title), template settings, field configuration (reusing field type selector), and review/confirm; validates name format and required fields before submit ([`panel/js/app.js`](panel/js/app.js))
- **Collection delete action** (`panel/js/app.js`) — Delete button on collection cards with confirmation dialog; calls existing `api/collections/delete.php` endpoint with proper error handling and toast feedback ([`panel/js/app.js`](panel/js/app.js))
- **Entry preview button** (`panel/js/app.js`) — "Preview" button in entry editor header (for existing entries) that opens the public frontend URL in a new tab; appends `?preview=1` for draft entries ([`panel/js/app.js`](panel/js/app.js))
- **Image preview lightbox** (`panel/js/app.js`) — Clickable image thumbnails in file browser open a lightbox modal showing full-size image, file metadata (name, size, type, date, URL), copy URL action, and delete action ([`panel/js/app.js`](panel/js/app.js))
- **Collection settings editor** (`panel/js/app.js`) — Settings button on collection cards opens modal for editing collection name, title, template, and entryTemplate; saves via `api/collections/update.php` ([`panel/js/app.js`](panel/js/app.js))
- **Entry table sort controls** (`panel/js/app.js`) — Sort dropdown in collection detail page header with options: by date, by title, by status, by modified; supports ascending/descending toggle; client-side sorting with refactored `renderEntriesTable()` function ([`panel/js/app.js`](panel/js/app.js))
- **Wizard CSS styles** (`panel/css/admin.css`) — New styles for wizard step indicators (`.wizard-steps`, `.wizard-step-indicator`), wizard content sections (`.wizard-content`, `.wizard-review`, `.wizard-fields-list`, `.wizard-field-item`), and review summary layout
- **Lightbox CSS styles** (`panel/css/admin.css`) — New styles for image lightbox overlay (`.lightbox`, `.lightbox-image-container`, `.lightbox-metadata`, `.lightbox-filename`, `.lightbox-details`, `.lightbox-actions`) with close button and responsive sizing
- **Sort select CSS styles** (`panel/css/admin.css`) — Styling for `.sort-select` dropdown matching existing design system
- **Mobile responsive CSS** (`panel/css/admin.css`) — Comprehensive responsive media queries at 768px and 480px breakpoints: sidebar collapses to icons-only (56px), tables transform to card layout with data-label attributes, touch-friendly 44px minimum touch targets, file grid reduces to 2 columns (tablet) / 1 column (mobile), collection cards stack vertically, modal and editor adjustments for small screens ([`panel/css/admin.css`](panel/css/admin.css))

#### Changed

- **Collections page header** — Added "+ New Collection" button next to page title ([`panel/js/app.js`](panel/js/app.js))
- **Collection cards** — Added Settings and Delete action buttons alongside existing Edit/Entries buttons ([`panel/js/app.js`](panel/js/app.js))
- **Entry editor header** — Added Preview button for existing entries alongside Edit/Back buttons ([`panel/js/app.js`](panel/js/app.js))
- **File browser** — Image file thumbnails now clickable to open lightbox preview ([`panel/js/app.js`](panel/js/app.js))
- **Collection detail page** — Added sort dropdown in header for entry table sorting ([`panel/js/app.js`](panel/js/app.js))
- **Entry table rendering** — Refactored inline table HTML generation into `renderEntriesTable()` function to support client-side sorting without full page re-render ([`panel/js/app.js`](panel/js/app.js))

#### Technical Details

- Wizard uses internal state object (`this.wizardState`) with step tracking, field accumulation, and validation before API call
- Delete confirmation uses browser `confirm()` dialog with collection name in message
- Preview URL constructed as `index.php#/collections/{name}/{id}` with `?preview=1` for drafts
- Lightbox reuses existing `modal-overlay` pattern with custom `.lightbox` styling
- Settings editor uses existing `store.updateCollection()` with name change detection for directory renaming
- Sort is client-side using `Array.prototype.sort()` with comparator functions for each sort key
- Mobile CSS uses `data-label` attributes on table cells for card-layout transformation
- All new CSS follows existing black & white wireframe design system with CSS variables

### Blueprint System for Collections

#### Added

- **Blueprint schema system** (`core/entries/blueprint.php`) — New Blueprint class with field schema parsing, validation, and form schema generation; replaces simple field name lists with structured field definitions supporting type, label, required, default, placeholder, options, help text, width, readonly, hidden, pattern, maxlength, min, max, rows, accept ([`core/entries/blueprint.php`](core/entries/blueprint.php))
- **Enhanced YAML parser** (`core/entries/collection.php`) — Completely rewritten stack-based YAML parser supporting arbitrary nesting depth; added `blueprint()` method to collections; updated `fields()` and `toArray()` methods for blueprint compatibility ([`core/entries/collection.php`](core/entries/collection.php))
- **15 supported field types** — text, textarea, number, email, url, date, time, checkbox, select, multiselect, tags, file, image, structure, markdown
- **Blueprint API endpoints** (`api/collections/show.php`) — Returns `blueprint` and `formSchema` in collection show response ([`api/collections/show.php`](api/collections/show.php))
- **Blueprint update support** (`api/collections/update.php`) — Accepts `blueprint` JSON for updating field definitions via API ([`api/collections/update.php`](api/collections/update.php))
- **Blueprint summary in collection list** (`api/collections/index.php`) — Includes field count and field names in collection index response ([`api/collections/index.php`](api/collections/index.php))
- **Blueprint validation for entries** (`api/entries/create.php`, [`api/entries/update.php`](api/entries/update.php)) — Entry data is validated against collection blueprint before saving; rejects invalid data with descriptive error messages ([`api/entries/create.php`](api/entries/create.php))
- **Dynamic admin form generation** (`panel/js/app.js`) — Forms are automatically generated from blueprint formSchema; new collection and entry routes with blueprint-aware UI ([`panel/js/app.js`](panel/js/app.js))
- **Blueprint-aware API client** (`panel/js/api.js`) — Collection and entry API methods with blueprint support ([`panel/js/api.js`](panel/js/api.js))
- **Blueprint state management** (`panel/js/store.js`) — State management for collections, blueprints, and entries in the admin panel store ([`panel/js/store.js`](panel/js/store.js))
- **Blueprint form styles** (`panel/css/admin.css`) — Form-grid layout, field wrappers, and type-specific input styles for blueprint-generated forms ([`panel/css/admin.css`](panel/css/admin.css))
- **Collections UI in admin panel** (`panel/index.php`) — Added Collections link to admin sidebar for accessing blueprint-managed collections ([`panel/index.php`](panel/index.php))

#### Changed

- **Collection config format** (`content/collections/*/_config.yml`) — All collection configurations migrated from simple `fields:` lists to structured `blueprint:` format with field type definitions
- **Collection directory creation** (`core/entries/collection.php`) — `createDirectory()` now generates blueprint-format configuration files by default
- **Backward compatibility** — Collections with legacy simple `fields:` lists remain functional and are auto-converted to blueprint format

#### Technical Details

- Blueprint validation ensures entry data matches defined field types and constraints before persistence
- Dynamic form generation eliminates hardcoded form templates in the admin panel
- YAML parser rewrite enables complex nested field configurations (structure fields, options arrays, etc.)
  - Form schema generation transforms blueprint definitions into Vue-ready form configuration

### Visual Blueprint Editor

#### Added

- **Visual blueprint editor route** (`panel/js/app.js`) — New SPA route `#/collections/:name/blueprint` for visually editing collection blueprints without touching YAML files; includes sidebar field list, config panel, and drag-and-drop reordering ([`panel/js/app.js`](panel/js/app.js))
- **Field type selector modal** (`panel/js/app.js`) — Modal with categorized grid of 15 field types (basic, choice, media, advanced) for adding new fields to blueprints; auto-generates unique field names ([`panel/js/app.js`](panel/js/app.js))
- **Field configuration panel** (`panel/js/app.js`) — Full-featured field editor with sections for Basic (name, label, type, default), Appearance (placeholder, width, help text), Behavior (required, readonly, hidden), and type-specific constraints (options for select/multiselect, min/max for numbers, maxlength/pattern for text) ([`panel/js/app.js`](panel/js/app.js))
- **Drag-and-drop field reordering** (`panel/js/app.js`) — Native HTML5 drag-and-drop API implementation for reordering blueprint fields in the sidebar; visual feedback with dragging class and proper event handling ([`panel/js/app.js`](panel/js/app.js))
- **Blueprint save functionality** (`panel/js/app.js`) — `saveBlueprint()` function serializes the editor fields array to the blueprint object format and sends via `store.updateCollectionBlueprint()`; handles null value cleanup for clean YAML output ([`panel/js/app.js`](panel/js/app.js))
- **Form preview modal** (`panel/js/app.js`) — `previewBlueprintForm()` renders a live preview of the entry form based on current blueprint fields, allowing users to see how the form will look before saving ([`panel/js/app.js`](panel/js/app.js))
- **Blueprint editor link in collection page** (`panel/js/app.js`) — "Blueprint" button with icon added to collection detail page header, providing quick access to the blueprint editor ([`panel/js/app.js`](panel/js/app.js))
- **Blueprint editor CSS styles** (`panel/css/admin.css`) — ~300 lines of dedicated styles including `.blueprint-editor` layout, `.blueprint-editor-sidebar`, `.blueprint-field-card`, `.field-config-panel`, `.options-editor`, `.field-type-grid`, `.blueprint-save-bar`, responsive media queries, and drag-and-drop visual feedback ([`panel/css/admin.css`](panel/css/admin.css))
- **Field name validation** (`panel/js/app.js`) — Validates field names against alphanumeric+underscore pattern and checks for duplicate names before saving ([`panel/js/app.js`](panel/js/app.js))
- **Options editor for select fields** (`panel/js/app.js`) — Dedicated UI for managing option values and labels for select/multiselect fields with add/remove functionality ([`panel/js/app.js`](panel/js/app.js))

#### Changed

- **Collection detail page** — Header now includes "Blueprint" button next to "+ New Entry" for easy access to blueprint editing
- **Blueprint workflow** — Users can now manage blueprints entirely through the UI without manually editing `_config.yml` files

#### Technical Details

- Blueprint editor state is managed via `blueprintState` object with fields array, active field index, and drag index
- Fields are converted between object format (API) and array format (ordered display) for the editor
- Drag-and-drop uses native HTML5 API with `dragstart`, `dragover`, `dragenter`, `dragleave`, `drop`, and `dragend` events
- Field types are defined in `BLUEPRINT_FIELD_TYPES` constant with 15 types across 4 categories
- Save operation serializes fields to blueprint payload, filtering null values for clean YAML output
- Options for select/multiselect are converted to simple key-value objects for YAML compatibility
- Form preview uses existing `renderEntryForm()` function with temporary formSchema from editor fields

#### Fixed

- **Hidden error messages in backend** (`panel/js/store.js`) — Store.js now returns actual error messages from API instead of `null`, so users see the real error (CSRF, permissions, validation, etc.) instead of a generic "Failed" message ([`panel/js/store.js`](panel/js/store.js))
- **Silent file write failures** (`api/pages/update.php`, [`api/pages/create.php`](api/pages/create.php), [`api/entries/update.php`](api/entries/update.php), [`api/entries/create.php`](api/entries/create.php), [`api/collections/update.php`](api/collections/update.php), [`api/collections/create.php`](api/collections/create.php)) — API endpoints for pages, entries, and collections now check the return value of save operations and return proper 500 errors when disk writes fail
- **Session cookie path inconsistency** (`core/security/auth.php`) — Session cookie path now uses BASE_URL consistently in `startSession()` and `logout()`, fixing session issues in subdirectory deployments ([`core/security/auth.php`](core/security/auth.php))
- **Data corruption from HTML escaping** (`core/security/sanitizer.php`) — Removed `htmlspecialchars()` from `Sanitizer::string()` to prevent data corruption when saving to markdown files; HTML escaping now only happens at output time ([`core/security/sanitizer.php`](core/security/sanitizer.php))

## [Unreleased] - 2026-05-29

### Critical Security Fixes (Phase 1)

#### Fixed

- **XSS vulnerability in markdown link parser** (`core/utils/str.php`) — Blocked `javascript:` and `data:text/html` URLs in markdown links; escaped alt text and href attributes in image tags using `htmlspecialchars()` with `ENT_QUOTES | ENT_HTML5` ([`core/utils/str.php:160`](core/utils/str.php:160))
- **Insecure deserialization in cache system** (`core/cache/cache.php`) — Replaced PHP `serialize()`/`unserialize()` with JSON-based storage; added backward-compatible decode for legacy `.cache` files with deprecation warning ([`core/cache/cache.php`](core/cache/cache.php))
- **Variable injection via `extract()` in template renderer** (`core/template/renderer.php`) — Replaced unsafe `extract($this->data)` with explicit key validation using `ctype_alnum()` check before variable extraction ([`core/template/renderer.php:66`](core/template/renderer.php:66))
- **Directory traversal in files API** (`api/files/index.php`) — Added `basename()` and regex validation (`/^[a-zA-Z0-9_-]+$/`) for `subdir` parameter; blocked invalid directory names with HTTP 400 ([`api/files/index.php:15`](api/files/index.php:15))
- **YAML injection in collections API** (`api/collections/update.php`) — Added `$yamlEscape` closure that escapes backslashes, single quotes, and wraps multi-line values; prevents arbitrary YAML key injection ([`api/collections/update.php:70`](api/collections/update.php:70))
- **Missing CSRF protection on logout** (`api/logout.php`) — Added `Csrf::validate()` check before session destruction; prevents cross-site request forgery on logout endpoint ([`api/logout.php:12`](api/logout.php:12))
- **Non-functional rate limiter** (`core/security/ratelimiter.php`) — Replaced in-memory static array with file-based persistence using JSON files with flock() for atomic writes; sliding window algorithm with configurable time windows ([`core/security/ratelimiter.php`](core/security/ratelimiter.php))
- **Missing security headers** (`core/security/headers.php`) — Added Content-Security-Policy (configurable via `HEADERS_CSP_POLICY` constant); added HTTP Strict-Transport-Security (HSTS) with configurable max-age; removed deprecated `X-XSS-Protection` header per OWASP 2024 guidance ([`core/security/headers.php`](core/security/headers.php))
- **Role-based access control** (`core/security/auth.php`) — Added `requireAdmin()` method that validates user role before granting access to admin-only endpoints; returns HTTP 403 for non-admin users ([`core/security/auth.php:207`](core/security/auth.php:207))

#### Security

- Login brute-force protection now functional with file-based rate limiting (5 attempts per 5 minutes, HTTP 429 response)
- Session timeout enforcement: 30-minute idle timeout and 24-hour absolute limit (`SESSION_IDLE_TIMEOUT`, `SESSION_ABSOLUTE_TIMEOUT` constants)
- SameSite cookie attribute configurable via `SESSION_SAMESITE` constant (default: Strict)
- Session fixation prevention via `session_regenerate_id(true)` on successful login
- Failed login attempt logging for security monitoring ([`core/security/Auth.php:70`](core/security/Auth.php:70))

### Core Architecture Hardening (Phase 2)

#### Fixed

- **Cache integrity validation** (`core/pages/page.php`, [`core/entries/entry.php`](core/entries/entry.php)) — Added mtime-based cache invalidation; cached data now compared against source file modification time and invalidated when changed ([`core/pages/page.php:30`](core/pages/page.php:30))
- **Parent relationship loss in site reconstruction** (`core/pages/site.php`) — Fixed `reconstructPages()` to rebuild parent-child relationships from directory structure during cache restoration using two-pass algorithm ([`core/pages/site.php:89`](core/pages/site.php:89))
- **Non-deterministic field save order** (`core/content/content.php`) — Added `ksort($this->fields)` before iteration in `save()` method for consistent file output and cache invalidation ([`core/content/content.php:113`](core/content/content.php:113))
- **Zero-value bug in sanitizer** (`core/security/sanitizer.php`) — Fixed `int()` and `float()` methods to use `filter_var()` with proper fallback instead of truthiness checks; zero values now correctly preserved ([`core/security/sanitizer.php:99`](core/security/sanitizer.php:99))
- **Dynamic method injection in log helper** (`core/helpers.php`) — Added whitelist validation for `$level` parameter in `log()` function; invalid levels default to 'error' instead of enabling arbitrary method calls ([`core/helpers.php:70`](core/helpers.php:70))

#### Changed

- Cache system now stores mtime alongside content data for integrity checking (`page_content:` cache keys)
- Site children and pages caches now properly reconstruct page hierarchy from directory structure

### API & CMS Layer Improvements (Phase 3)

#### Fixed

- **API error message exposure** (`api/*.php`) — All API endpoints now return generic error messages to clients; full exception details only logged server-side when `DEBUG` constant is enabled ([`api/files/index.php:59`](api/files/index.php:59))
- **Input sanitization in collections update** (`api/collections/update.php`) — All user inputs (`name`, `title`, `template`, `entryTemplate`, `fields`) are now trimmed and validated before processing ([`api/collections/update.php:21`](api/collections/update.php:21))
- **Filename sanitization in file upload** (`api/files/upload.php`) — Uploaded filenames sanitized using `Sanitizer::filename()` to prevent directory traversal and special character injection ([`api/files/upload.php`](api/files/upload.php))

#### Changed

- All API endpoints now dispatch events for content operations (page create/update/delete, entry create/update/delete, auth login/logout)
- Cache invalidation added to page, entry, and collection mutation endpoints
- Content `setData()` method added for safe cache restoration without file I/O ([`core/content/Content.php:90`](core/content/Content.php:90))

### Medium Priority Refinements (Phase 4)

#### Fixed

- **URL validation in sanitizer** (`core/security/sanitizer.php`) — `url()` method now uses `FILTER_VALIDATE_URL` for proper URL validation instead of basic string checks ([`core/security/sanitizer.php:87`](core/security/sanitizer.php:87))
- **HTML input value escaping** (`core/utils/html.php`) — Input helper methods now properly escape `value` attributes with `htmlspecialchars()` preventing XSS via user-supplied form values ([`core/utils/html.php`](core/utils/html.php))
- **Alphanumeric sanitizer improved** (`core/security/sanitizer.php`) — Now uses Unicode-aware regex (`\p{L}\p{N}`) instead of ASCII-only pattern, preserving international characters ([`core/security/sanitizer.php:128`](core/security/sanitizer.php:128))
- **Filename sanitizer hardened** (`core/security/sanitizer.php`) — Added `basename()` call to prevent directory traversal in filename sanitization ([`core/security/sanitizer.php:144`](core/security/sanitizer.php:144))

#### Changed

- CSRF token validation added to all state-changing API endpoints (collections, entries, pages)
- Markdown parser now escapes all user content in link/image output with `ENT_QUOTES | ENT_HTML5` encoding

### Low Priority Polish (Phase 5)

#### Added

- Cache singleton factory method (`Cache::instance()`) for consistent cache access ([`core/cache/cache.php:45`](core/cache/cache.php:45))
- Rate limiter cleanup utility (`RateLimiter::cleanup()`) for removing expired rate limit files ([`core/security/ratelimiter.php:192`](core/security/ratelimiter.php:192))
- Site cache clearing utility (`Site::clearCache()`) for invalidating site-level caches ([`core/pages/site.php:120`](core/pages/site.php:120))

#### Changed

- Template renderer scope management refactored with explicit `setScope()`/`getScope()` static methods ([`core/template/renderer.php:25`](core/template/renderer.php:25))

## [0.0.1] - 2026-05-29

### Added

- **Entries/Collections system** for loopable content (events, news, etc.)
  - `core/entries/entry.php` — Single entry object with save/delete/filter
  - `core/entries/entrylist.php` — Filterable/sortable entry collection with pagination
  - `core/entries/collection.php` — Collection manager for groups of entries
  - Entry file format: `YYYY-MM-DD.slug.md` with `=== fieldname` frontmatter
  - Collections stored in `/content/collections/{name}/`
- **10 new API endpoints** for collections and entries CRUD
  - `api/collections/index.php`, `show.php`, `create.php`, `update.php`, `delete.php`
  - `api/entries/index.php`, `show.php`, `create.php`, `update.php`, `delete.php`
- **File-based caching system** (`core/cache/cache.php`)
  - Methods: `get`, `set`, `has`, `forget`, `flush`, `remember`
  - Configurable TTL, hidden `.cache/` directory
  - Cache flush API endpoint (`api/cache.php`)
- **Logging system** (`core/log/log.php`)
  - 5 severity levels: DEBUG, INFO, WARNING, ERROR, CRITICAL
  - Monthly log file rotation in `.logs/` directory
  - JSON context support
- **Events/Hooks system** (`core/events/events.php`)
  - Pub/sub dispatcher with priority-based listeners
  - One-time listeners, event history tracking
  - Default listeners in `core/events/bootstrap.php` for page/entry/auth events
- **Application container** (`core/application.php`)
  - Central dependency container with config access via dot notation
  - Environment detection (local/production)
- **Input sanitizer** (`core/security/sanitizer.php`)
  - Methods: `string`, `slug`, `html`, `email`, `url`, `int`, `float`, `alphanumeric`, `filename`
- **Rate limiter** (`core/security/ratelimiter.php`)
  - Configurable attempts per time window
  - Used for login brute-force protection
- **Security headers class** (`core/security/headers.php`)
  - X-Content-Type-Options, X-Frame-Options, X-XSS-Protection, Referrer-Policy, Permissions-Policy
- **New helper functions**: `app()`, `config()`, `log()`, `event()`, `e()`, `asset()`
- **Frontend routing** for collections (`/events/`) and single entries (`/events/concert/`)
- **Example templates**: `events.php`, `event.php`, `news.php`, `news-item.php`
- **Example collections** with sample data: `events` and `news`
- `singular()` method in `Str` class for template name generation

### Changed

- `core/security/auth.php` — Session timeout (30min idle, 24h absolute), SameSite cookie attribute, last_activity tracking
- `core/template/renderer.php` — Replaced `extract()` with safe variable access pattern
- `core/pages/site.php` — Cache integration for children and page tree
- `core/pages/page.php` — Cache integration for content loading
- `core/entries/collection.php` — Cache integration for entries list
- `core/entries/entry.php` — Cache integration for individual entries
- `core/content/content.php` — Added `setData()` method for cache restoration
- `core/router.php` — Added collection and entry routing
- `core/autoloader.php` — Added Cache, Log, Events, Entries to subdirectories
- `core/helpers.php` — Added 6 new helper functions
- `site/config.php` — Added `collections`, `cache`, and `log` configuration sections
- `.htaccess` — Added protection rules for `.cache/` and `.logs/` directories
- `index.php` — Loads Application and Events Bootstrap, security headers
- All page/entry/collection API endpoints — Added input sanitization, event dispatching, cache invalidation
- `api/files/upload.php` — Added filename sanitization

### Security

- CSRF token validation added to login endpoint (`api/login.php`)
- Login rate limiting (5 attempts per 5 minutes, returns HTTP 429)
- Session timeout with idle (30min) and absolute (24h) limits
- SameSite cookie attribute (configurable, default Strict)
- Input sanitization applied to all API endpoints accepting user input
- Security headers on all responses (X-Content-Type-Options, X-Frame-Options, etc.)
- Replaced `extract()` in template renderer with safe variable access
- Directory protection for `.cache/` and `.logs/` in `.htaccess`

## Version Links

[0.0.1]: https://github.com/.../compare/v0.0.1

#### Added
- **Minimalist Design System** (`style.css`, `panel/css/admin.css`) — Introduced a strict spacing scale (`--space-4px` to `--space-48px`) and limited typography tokens (`--font-size-sm`, `--font-size-base`, `--font-size-lg`) to create a unified, minimalist aesthetic across frontend and backend ([`style.css`](style.css), [`panel/css/admin.css`](panel/css/admin.css))

#### Changed
- **Frontend Styles** (`style.css`) — Refactored all layout, spacing, and typography to use the new design tokens for a more consistent and minimalist look ([`style.css`](style.css))
- **Backend Styles** (`panel/css/admin.css`) — Refactored admin panel styles (forms, buttons, sidebar, modals, etc.) to align with the new minimalist design system and spacing scale ([`panel/css/admin.css`](panel/css/admin.css))
