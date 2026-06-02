# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased] - 2026-05-31

### Typography & Colors

- **Martian Mono font** — Integrated a monospace font throughout the admin panel and frontend, including CSP configuration for external font sources.
- **Semantic color tokens** — Replaced hardcoded hex colors across frontend and backend with semantic CSS variables for status, roles, file types, and alerts.
- **Sidebar white theme** — Inverted the admin sidebar from dark to light, switching to a white background with black text and a black border separator.

### Bug Fixes

- **Blank panel screen** — Fixed a syntax error in the Store class that prevented the entire admin (both app and login screens) from rendering.
- **404 page parse error** — Fixed a PHP parse error caused by conflicting quote styles in an inline CSS declaration.
- **Cache write warning cascading to 500** — Suppressed a PHP warning from the cache layer that was being escalated to a 500 JSON error by the custom error handler.
- **Admin panel layout broken** — Fixed circular CSS variable references that caused zero margins, padding, and font-sizes throughout the admin interface.

### Branding

- **Product rename** — Renamed the product from "CMS" to "gestalt" throughout all source files, comments, and documentation.

### File Management

- **Drag-and-drop upload** — Added a drop zone for multiple file uploads with visual drag feedback and per-file progress indicators.
- **Modal file picker** — Replaced navigation-based file browsing with a modal overlay that preserves editing context.
- **File rename** — Added inline rename with validation via a new API endpoint.
- **Bulk file operations** — Added checkbox selection with delete and copy URLs via a floating action bar.
- **Thumbnail generation** — Automatic image thumbnail creation via GD library, cached alongside originals and served through a dedicated endpoint.
- **Enhanced file browser** — Card-based grid with thumbnails, file type detection, real-time search, copy URL, and clickable image preview lightbox.

### Collection Management

- **Enhanced collection cards** — Cards now display entry counts, last modified dates, template names, and field count indicators.
- **Collection create wizard** — Multi-step modal for creating new collections with field configuration and review.
- **Collection duplication** — New API and UI for duplicating entire collections with recursive directory cloning.
- **Collection settings editor** — Modal for editing collection metadata including name, title, and templates.
- **Collection delete** — Delete button with confirmation dialog and toast feedback.

### Content Architecture

- **Blueprint schema system** — New structured field definitions (15 field types) with validation, dynamic form generation, and backend compatibility for legacy collections.
- **Visual blueprint editor** — SPA-based editor with drag-and-drop field reordering, categorized field type selector, configuration panel, form preview, and preset templates (Blog Post, Portfolio Item, Team Member, Product, Event).
- **Entry management** — Entry preview in frontend, table sort controls (by date, title, status, modified), and structure field editor for nested blocks.
- **Mobile responsive design** — Breakpoint-based layout adjustments including icon-only sidebar, card-layout tables, and touch-friendly targets.

### Infrastructure Fixes

- **Error feedback** — Store now returns actual error messages from API instead of null.
- **File write failure detection** — API endpoints now detect disk write failures and return proper 500 errors.
- **Session cookie path** — Fixed inconsistency for subdirectory deployments.
- **Data corruption** — Fixed premature HTML escaping that corrupted markdown file content.

## [Unreleased] - 2026-05-29

### Security Hardening

- **XSS prevention** — Blocked dangerous URL schemes in markdown parser; escaped user content in link/image output.
- **Insecure deserialization** — Replaced PHP serialization with JSON-based cache storage.
- **Variable injection** — Replaced unsafe `extract()` with explicit key validation in the template renderer.
- **Path traversal protection** — Added input validation for directory parameters and filenames across the files API.
- **YAML injection** — Added escaping to prevent arbitrary key injection in the collections API.
- **CSRF coverage** — Added validation to logout and all state-changing API endpoints.
- **Rate limiter** — Replaced non-functional in-memory implementation with file-based persistence using atomic writes.
- **Security headers** — Added Content-Security-Policy and HSTS; removed deprecated X-XSS-Protection.
- **Role-based access** — Added admin-only endpoint validation with HTTP 403 responses.
- **Session security** — Enforced idle timeout, absolute limit, SameSite cookies, and fixation prevention.
- **Login monitoring** — Failed login attempts logged for security monitoring.

### Architecture & API Improvements

- **Cache integrity** — Added mtime-based cache invalidation so cached data is invalidated when source files change.
- **Site reconstruction** — Fixed page hierarchy recovery from directory structure during cache restoration.
- **Deterministic output** — Added consistent field sorting before file writes.
- **Zero-value handling** — Fixed sanitizer to correctly preserve zero values.
- **Dynamic method safety** — Whitelisted log level parameters to prevent arbitrary method calls.
- **Error message exposure** — API endpoints now return generic messages to clients; full details logged server-side only when debugging is enabled.
- **Event dispatching** — All API endpoints now dispatch events for content operations and authentication.
- **Cache invalidation** — Added to all mutation endpoints for pages, entries, and collections.
- **International character support** — Alphanumeric sanitizer now uses Unicode-aware regex.
- **New utilities** — Cache singleton factory, rate limiter cleanup, site cache clearing.

## [Unreleased] - 2026-05-29

### Initial Release

- **Content management** — Entry/collection system with file-based storage, CRUD API, pagination, filterable and sortable retrieval.
- **Caching & logging** — File-based cache with configurable TTL; logging with 5 severity levels and monthly rotation.
- **Event system** — Pub/sub dispatcher with priority-based listeners and history tracking.
- **Application container** — Central dependency container with environment detection and dot-notation configuration.
- **Security infrastructure** — Input sanitizer, rate limiter, security headers, CSRF protection, session timeout enforcement.
- **Frontend** — Collection and entry routing with example templates.
- **Design system** — Strict spacing scale and typography tokens for a unified aesthetic.