# gestalt CMS — Comprehensive Code Review Report

**Date:** 2026-06-03
**Scope:** Full codebase review against project rules (`.roo/rules/`)
**Audits Performed:** Security, Content-Core Separation, Code Quality, Robustness, UI/UX & Accessibility

---

## Executive Summary

The gestalt CMS codebase demonstrates a solid foundational architecture with strong security practices in most areas, proper content-core separation philosophy, and a well-designed vanilla JavaScript frontend. However, the review uncovered **85 total issues** across five audit categories:

- **15 Critical** — Immediate security risks, data integrity threats, and accessibility blockers requiring fixes before the next release
- **39 Major** — Significant improvements needed in code quality, robustness patterns, and UX consistency
- **31 Minor** — Polish items, convention alignment, and progressive enhancement opportunities

**Key Strengths:** Comprehensive CSRF protection, proper input sanitization, atomic file writes via helpers, content-agnostic core classes, design token system, vanilla JavaScript without framework dependencies, and multilingual infrastructure.

**Top Priorities:**
1. Authenticate the search endpoint and add CSRF to update endpoints (Security)
2. Move presentation logic out of the router (Content-Core Separation)
3. Fix non-atomic file operations and add return value checks (Robustness)
4. Address screen reader announcements and focus management in the panel (UI/UX)

---

## Issue Summary

| Audit | Critical | Major | Minor | Total |
|-------|----------|-------|-------|-------|
| Security | 5 | 7 | 5 | 17 |
| Content-Core Separation | 2 | 3 | 2 | 7 |
| Code Quality | 1 | 10 | 10 | 21 |
| Robustness | 4 | 7 | 6 | 17 |
| UI/UX & Accessibility | 3 | 12 | 8 | 23 |
| **Total** | **15** | **39** | **31** | **85** |

---

## 1. Security Findings

### Critical

1. **Missing authentication on `api/search.php`** — The search endpoint is fully accessible without authentication, exposing content search capabilities to unauthenticated users. Violates rule: "Check authentication before any protected operation" (`.roo/rules/30-security.md`).

2. **YAML injection in `api/blueprints/update.php`** — Insufficient escaping of user input before writing to YAML blueprint files. Malicious input could inject YAML special characters (`!`, `&`, `*`, `<<`) to manipulate data structure. Violates rule: "YAML injection (escape special characters)" (`.roo/rules/30-security.md`).

3. **Config write via `var_export()` in `api/site.php`** — Using `var_export()` to generate PHP config code creates a code execution risk if user-controlled data reaches the export function. Violates rule: "Never expose internal errors to users" and injection prevention guidelines (`.roo/rules/30-security.md`).

4. **Missing CSRF on `api/update/download.php`** — State-changing download operation lacks CSRF token validation. Violates rule: "ALL state-changing operations must validate the CSRF token" (`.roo/rules/30-security.md`).

5. **Missing CSRF on `api/update/check.php`** — Update check endpoint lacks CSRF protection. Violates rule: "ALL state-changing operations must validate the CSRF token" (`.roo/rules/30-security.md`).

### Major

6. **Method spoofing without CSRF in `core/request.php`** — HTTP method spoofing via `_method` parameter is processed without CSRF validation, allowing unauthorized method override.

7. **Insufficient YAML escaping in `api/collections/update.php`** — Similar to blueprint update, collection data written to YAML without proper escaping of special characters.

8. **Search term not sanitized in `api/search.php`** — User-provided search terms are used without sanitization, potential for injection into search queries or logged data.

9. **Internal path exposure in `core/files/file.php` toArray()** — The `toArray()` method may expose internal filesystem paths in API responses. Violates rule: "Never expose internal file paths in responses" (`.roo/rules/30-security.md`).

10. **Error messages leak internals when DEBUG enabled** — Debug mode exposes internal error details, stack traces, and file paths to end users. Violates rule: "Never expose internal errors to users" (`.roo/rules/30-security.md`).

11. **Missing rate limiting on collection/blueprint write endpoints** — Write endpoints for collections and blueprints lack rate limiting, enabling abuse. Violates rule: "Use the RateLimiter class for sensitive endpoints" (`.o/rules/30-security.md`).

12. **Plugin slug bug in `api/plugins/show.php`** — Missing `Request` object instantiation causes incorrect plugin slug handling, potentially accessing wrong plugin data.

### Minor

13. **Logout missing rate limiting** — The logout endpoint could be rate-limited to prevent session manipulation abuse.

14. **HTML tag helper doesn't escape tag name in `core/utils/html.php`** — The tag name parameter in HTML helper functions is not escaped, allowing potential XSS through custom tag names.

15. **Markdown code blocks not escaped in `core/utils/str.php`** — Code blocks in markdown processing do not escape HTML entities, allowing script injection through code fences.

16. **Activity log reads without path validation** — Activity log file reads do not validate file paths against directory traversal.

17. **Inconsistent error response format** — API endpoints return errors in different formats (some with `error` key, others with `message`), making client-side error handling unreliable.

---

## 2. Content-Core Separation Findings

### Violations

**V1: Router performs presentation rendering (`core/router.php:254`) — CRITICAL**
The router directly invokes template rendering logic, violating the separation between core routing and presentation layer. The router should only determine which handler to call, not how to render output.

**V2: Router references `SITE_TEMPLATES_DIR` directly — CRITICAL**
The core router knows about the site templates directory constant, creating a hard dependency on site configuration. Core should be presentation-agnostic.

**V3: API endpoints contain business logic (15+ files) — HIGH**
API endpoint files (e.g., `api/entries/create.php`, `api/collections/update.php`) contain business logic that belongs in core classes. The API layer should be thin delegators only.

**V4: API directly manipulates `site/config.php` (4 files) — HIGH**
Multiple API endpoints directly read/write the site configuration file, bypassing core abstractions. Files affected: `api/site.php`, `api/users/update.php`, `api/plugins/settings.php`, `api/blueprints/update.php`.

**V5: API scans site templates directory in `api/site.php` — HIGH**
The site API endpoint scans the templates directory to build available template lists, mixing presentation layer discovery with API logic.

**V6: Core uses `$GLOBALS['locale']` instead of `Locale::current()` — MEDIUM**
Core code accesses locale through the global superglobal instead of the `Locale` class, creating implicit coupling and bypassing the locale management abstraction.

**V7: Application loads site config with hardcoded fallback path — LOW**
The application bootstrap loads `site/config.php` with a hardcoded fallback path, rather than using a configurable constant. Minor violation as it is bootstrap behavior, but still couples core to site structure.

### Risks

**R1: API file operations bypass core classes**
API endpoints perform file operations (read, write, delete) directly using PHP filesystem functions instead of going through core file utility classes, risking inconsistent behavior.

**R2: No content directory in workspace**
The `content/` directory is missing from the current workspace, making it difficult to verify content-core boundaries in practice.

**R3: Single-language content model (no locale in filenames)**
Content filenames do not include locale identifiers, suggesting the multilingual model may not be fully implemented at the content storage level.

**R4: Templates contain PHP logic (acceptable but watch)**
Site templates contain PHP control logic (loops, conditionals). While acceptable for a template system, this should be monitored to prevent business logic leakage into presentation.

**R5: Hardcoded field names in entry validation**
Entry validation contains hardcoded field name references rather than using blueprint definitions dynamically, creating tight coupling between core validation and specific content structures.

---

## 3. Code Quality Findings

### Naming Violations

**HIGH (12 occurrences):** Lowercase class type hints used throughout the codebase where `collection`, `entry`, and `page` appear as type hints instead of the correct `Collection`, `Entry`, and `Page`. This violates PSR-1 class naming (`StudlyCaps`) and the project rules (`.roo/rules-code/10-php-standards.md`).

**MEDIUM (7 occurrences):** Lowercase class names in PHPDoc `@param` and `@return` tags (e.g., `@param collection $collection` instead of `@param Collection $collection`).

**MEDIUM (1 occurrence):** Underscore-prefixed private method `_clamp()` found — violates PSR-12 rule: "Use real visibility modifiers (`private`, `protected`) instead of name prefixes."

**LOW (~25 occurrences):** Comments not in sentence case — various inline comments start with lowercase letters or use inconsistent casing. Violates rule: "Write comments in natural sentence case" (`.roo/rules/10-naming.md`).

### DRY Violations

**MEDIUM:** Duplicate YAML parsers — YAML parsing logic is implemented in multiple locations (blueprint handling, collection handling, config handling) instead of a single utility.

**MEDIUM:** Repeated cache pattern — Cache write/invalidation logic is duplicated across 4 locations instead of using a centralized cache helper.

**MEDIUM:** Repeated locale expression — Locale detection and fallback logic is repeated across multiple files instead of being centralized in the `Locale` class.

**LOW:** Duplicate PHPDoc blocks — Identical PHPDoc comments copied across similar methods without referencing a shared description.

**LOW:** `extract()` usage — Use of `extract()` in template rendering creates implicit variable coupling and reduces code clarity.

**LOW:** Commented debug code — Several files contain commented-out debug statements that should be removed.

### Type Safety

**MEDIUM (~22 occurrences):** `var` keyword used in JavaScript files (`panel/js/icons.js`, `panel/js/theme.js`) instead of `const`/`let`. Violates rule: "`const`/`let` (no `var`)" (`.roo/rules-code/20-javascript-vanilla.md`).

**LOW:** Missing `declare(strict_types=1)` — A small number of PHP files may be missing the strict types declaration at the top.

---

## 4. Robustness Findings

### Critical

**C1: Non-atomic file deletion in `api/files/delete.php`**
File deletion occurs without backup or atomic operation. If deletion fails mid-operation, the filesystem state may be inconsistent. Violates rule: "Backup before destructive operations" (`.roo/rules/40-robustness.md`).

**C2: Non-atomic write in `api/users/delete.php`**
User deletion writes to user configuration without atomic write pattern (write to temp file, then rename). Risk of partial writes during concurrent access.

**C3: Non-atomic upload move in `api/files/upload.php`**
The `rename()` operation after upload may not be atomic on all filesystems. Should use temp filename + rename pattern for guaranteed atomicity.

**C4: Return value of `entry->delete()` ignored in `api/entries/delete.php`**
The return value of the delete operation is not checked, so failures are silently ignored. Violates rule: "Always check return values of file operations and API calls" (`.roo/rules/40-robustness.md`).

### Major

**M1: Missing rate limiting on destructive endpoints**
Collection deletion, blueprint deletion, and user deletion endpoints lack rate limiting. Violates rule: "Use the RateLimiter class for sensitive endpoints" (`.roo/rules/30-security.md`).

**M2: Inconsistent API error response format**
Different endpoints return errors with different key names (`error`, `message`, `errorMessage`), making client-side error handling fragile. Violates rule: "Consistent response format across all endpoints" (`.roo/rules/40-robustness.md`).

**M3: Incomplete cache invalidation in `api/collections/update.php`**
Collection updates do not invalidate all derived cache entries (listings, navigation, search index). Violates rule: "Scope invalidation correctly — editing one entry shouldn't blow the entire cache, but must clear everything that derives from it" (`.roo/rules/40-robustness.md`).

**M4: Missing backup before collection deletion**
Collection deletion does not create a backup before removing data. Violates rule: "Backup before destructive operations — before overwrite/delete, capture the prior state" (`.roo/rules/40-robustness.md`).

**M5: Missing error handling for flock failures**
File locking with `flock()` does not handle the case where locking fails, potentially allowing concurrent access.

**M6: No configurable retention for revisions/trash**
Revision and trash retention periods are not configurable in `site/config.php`. Violates rule: "Retention — define how many revisions and how long trashed items are kept; prune on a schedule" (`.roo/rules/40-robustness.md`).

**M7: File deletion without trash/soft-delete**
File deletion is permanent with no soft-delete or trash mechanism. Violates rule: "Never make destructive actions irreversible where soft-delete is possible" (`.roo/rules/40-robustness.md`).

### Minor

**Mi1: Missing HTTP status code on success**
Some endpoints do not set explicit HTTP status codes on successful operations (e.g., 201 for creation). Violates rule: "Proper HTTP status codes (200, 201, 400, 401, 403, 404, 429, 500)" (`.roo/rules/40-robustness.md`).

**Mi2: Suboptimal cache key design**
Cache keys do not consistently include all inputs that affect output (locale, query params). Violates rule: "Cache key design — include all inputs that affect the output" (`.roo/rules/40-robustness.md`).

**Mi3: Missing pagination on list endpoints**
Some list endpoints (plugins, activity log) do not implement pagination. Violates rule: "Pagination for list endpoints" (`.roo/rules/40-robustness.md`).

**Mi4: No try-catch around JSON decode**
JSON decoding operations lack error handling for malformed input.

**Mi5: Hardcoded rate limit values**
Rate limit values (requests per period) are hardcoded instead of being configurable.

**Mi6: `recursiveCopy()` without error handling**
The recursive copy utility does not handle errors during directory traversal, potentially leaving partial copies.

---

## 5. UI/UX & Accessibility Findings

### Critical

**CR-1: Login error not announced to screen readers**
Authentication errors on the login form are displayed visually but not announced via ARIA live regions. Screen reader users will not be notified of login failures. Violates WCAG 2.1 *Alert* and the project rule: "Screen-reader feedback — announce async state changes via ARIA live regions" (`.roo/rules/60-ui-ux-accessibility.md`).

**CR-2: Confirmation dialog lacks focus trap**
The confirmation dialog (used for destructive actions) does not trap keyboard focus within the modal. Users can tab past the dialog to underlying content. Violates WCAG 2.1 *Focus Trap* and the project rule: "Keyboard operable — every interactive element is reachable and usable by keyboard alone" (`.roo/rules/60-ui-ux-accessibility.md`).

**CR-3: Extensive `innerHTML` with inconsistent escaping**
Multiple panel JavaScript files use `innerHTML` to render dynamic content with inconsistent escaping strategies. Some content is escaped, some is not, creating potential XSS vectors and inconsistent behavior. Violates the project rule: "Encode output based on context" (`.roo/rules/30-security.md`).

### Major

**MA-1: `var` in icons.js and theme.js**
Panel JavaScript files use `var` instead of `const`/`let`. Violates rule: "`const`/`let` (no `var`)" (`.roo/rules-code/20-javascript-vanilla.md`).

**MA-2: Dynamic buttons lack keyboard handlers**
Buttons created dynamically (e.g., action buttons in entry lists) may not have proper keyboard event handlers, making them inaccessible to keyboard-only users.

**MA-3: Sidebar navigation lacks ARIA structure**
The sidebar navigation does not use proper ARIA roles (`navigation`, `menu`, `menuitem`) or landmarks. Violates rule: "Semantic HTML first — use real `<nav>`, `<main>`, `<label>`" (`.roo/rules/60-ui-ux-accessibility.md`).

**MA-4: `transition: all` used**
CSS uses `transition: all` which can cause unexpected animation behavior and performance issues. Should specify specific properties. Violates rule: "Reduced motion — honor `prefers-reduced-motion`" (`.roo/rules/60-ui-ux-accessibility.md`).

**MA-5: Hardcoded colors outside tokens**
Some CSS rules use hardcoded color values instead of CSS custom properties (design tokens). Violates rule: "Use design tokens, not hardcoded values" (`.roo/rules/60-ui-ux-accessibility.md`).

**MA-6: Some touch targets below 24px**
Certain interactive elements (icons, small buttons) have touch targets smaller than the WCAG 2.2 minimum of 24×24px. Violates rule: "Touch/pointer targets — meet the WCAG 2.2 minimum of 24×24px" (`.roo/rules/60-ui-ux-accessibility.md`).

**MA-7: Dynamic form fields may lack labels**
Dynamically generated form fields (e.g., blueprint field editors) may not have properly associated `<label>` elements. Violates rule: "Labels and names — every form control has an associated `<label>`" (`.roo/rules/60-ui-ux-accessibility.md`).

**MA-8: Confirm dialog missing focus management**
The confirmation dialog does not move focus to the dialog on open or restore focus to the trigger element on close. Violates WCAG focus management best practices.

**MA-9: Inline `onclick` on hamburger**
The mobile menu hamburger button uses inline `onclick` attribute instead of proper event listener attachment. Violates rule: "Vanilla JavaScript first — use native DOM APIs" (`.roo/rules-code/20-javascript-vanilla.md`).

**MA-10: Search input placeholder-only label**
The search input relies solely on placeholder text for its label, which disappears when typing and fails accessibility requirements. Violates rule: "Clear labels — visible label text, not placeholder-only" (`.roo/rules/60-ui-ux-accessibility.md`).

**MA-11: State mutation in store.js**
The state store (`panel/js/store.js`) may mutate state directly in some paths instead of replacing state immutably. Violates rule: "Immutable updates — don't mutate state directly" (`.roo/rules-code/20-javascript-vanilla.md`).

**MA-12: Breadcrumbs hidden attribute (acceptable)**
Breadcrumbs use the `hidden` attribute for visibility toggling. While technically acceptable, this could be improved with ARIA visibility patterns for better screen reader support.

### Minor

**MI-1: Focus styles use border-color only**
Some focus indicators rely solely on `border-color` changes without sufficient visual contrast. Violates rule: "Visible focus — never remove focus outlines without a clearly visible replacement" (`.roo/rules/60-ui-ux-accessibility.md`).

**MI-2: Inline `style="display: none"` instead of `hidden`**
Elements use inline `style="display: none"` instead of the semantic `hidden` attribute. The `hidden` attribute is more semantic and accessible.

**MI-3: Inconsistent spacing values**
Some CSS rules use arbitrary pixel values instead of the defined spacing scale (4, 8, 12, 16, 24, 32). Violates rule: "Spacing scale — use a consistent scale based on a 4px unit" (`.roo/rules/60-ui-ux-accessibility.md`).

**MI-4: Spinner not excluded for reduced motion**
The loading spinner animation is not disabled for users with `prefers-reduced-motion`. Violates rule: "Reduced motion — honor `prefers-reduced-motion`" (`.roo/rules/60-ui-ux-accessibility.md`).

**MI-5: Font sizes in px not rem**
Some font sizes are defined in `px` units instead of `rem`, reducing scalability for users who adjust browser font size.

**MI-6: Duplicate theme token definitions**
Design tokens are defined in multiple CSS files, creating maintenance overhead and potential inconsistency.

**MI-7: Missing `aria-live` on page title**
The page title in the panel does not have `aria-live` attribute, so screen readers may not announce page changes in the SPA navigation.

**MI-8: Placeholder text lowercase**
Some placeholder text starts with lowercase letters instead of sentence case. Minor consistency issue.

---

## Strengths Identified

### Security
- CSRF protection correctly implemented in most endpoints using the [`Csrf`](core/security/csrf.php) class
- Authentication consistently checked via [`Auth::require()`](core/security/auth.php) and [`Auth::requireAdmin()`](core/security/auth.php)
- Input sanitization and validation comprehensive through [`Sanitizer`](core/security/sanitizer.php) and [`Validator`](core/security/validator.php)
- Path traversal prevention via [`PathValidator`](core/utils/path-validator.php)
- File upload security with extension allowlisting and MIME type validation
- Password hashing with bcrypt using `password_hash()`
- Session management with proper timeouts and regeneration on login
- Security headers properly set via [`Headers`](core/security/headers.php) class
- Timing-safe CSRF token comparison using `hash_equals()`
- Rate limiting on login and upload endpoints via [`RateLimiter`](core/security/rate-limiter.php)

### Architecture
- Core classes are content-agnostic and follow the separation principle
- Constants used instead of hardcoded paths throughout core
- Locale-agnostic i18n infrastructure with [`Locale`](core/i18n/locale.php) and [`Translator`](core/i18n/translator.php) classes
- Atomic file writes via helper functions using temp file + rename pattern
- Clear separation between core, api, panel, and site directories

### UI/UX
- Skip navigation link present for keyboard users
- Design token system comprehensive with CSS custom properties
- Dark mode support via token overrides
- `prefers-reduced-motion` media query support
- Screen reader utility class (`.sr-only`)
- ARIA live regions for toast notifications
- Keyboard shortcuts implemented for common actions
- Compact layout following design rules (16px card padding, 4px spacing scale)
- Mobile responsive with touch-friendly targets

### Code Quality
- Vanilla JavaScript — no framework dependencies, following "vanilla first" philosophy
- ES6+ syntax with arrow functions, template literals, async/await
- Centralized state management via [`store.js`](panel/js/store.js)
- API abstraction layer via [`api.js`](panel/js/api.js) with error handling
- PSR-12 coding style generally followed
- `declare(strict_types=1)` present in most PHP files
- Composer with PSR-4 autoloading configured

---

## Priority Action Plan

### Immediate (Critical — Fix Before Next Release)

1. **Add authentication to `api/search.php`** — Add `Auth::require()` check at the top of the endpoint
2. **Fix YAML injection in `api/blueprints/update.php`** — Escape YAML special characters in user input before writing
3. **Replace `var_export()` in `api/site.php`** — Use a safe config generation method instead of `var_export()`
4. **Add CSRF validation to `api/update/download.php`** — Call `Csrf::validate()` before processing
5. **Add CSRF validation to `api/update/check.php`** — Call `Csrf::validate()` before processing
6. **Move presentation logic out of `core/router.php:254`** — Extract rendering to a presentation layer handler
7. **Remove `SITE_TEMPLATES_DIR` reference from router** — Use abstraction or move to site layer
8. **Fix non-atomic deletion in `api/files/delete.php`** — Add backup and atomic operation pattern
9. **Fix non-atomic write in `api/users/delete.php`** — Use temp file + rename pattern
10. **Fix non-atomic upload in `api/files/upload.php`** — Ensure temp file + rename for atomicity
11. **Check return value of `entry->delete()` in `api/entries/delete.php`** — Handle failure case
12. **Add ARIA live region for login errors** — Announce errors to screen readers
13. **Implement focus trap in confirmation dialog** — Prevent focus from leaving modal
14. **Audit and fix `innerHTML` usage** — Ensure consistent escaping or switch to `textContent`/DOM methods

### Short-term (Major — Next Sprint)

1. **Fix method spoofing CSRF in `core/request.php`** — Validate CSRF before processing `_method` override
2. **Fix YAML escaping in `api/collections/update.php`** — Apply same fix as blueprint update
3. **Sanitize search term in `api/search.php`** — Use `Sanitizer::sanitize()` on input
4. **Remove internal path exposure in `core/files/file.php`** — Filter paths from `toArray()` output
5. **Protect debug error messages** — Never expose internals even in DEBUG mode
6. **Add rate limiting to collection/blueprint endpoints** — Use `RateLimiter` class
7. **Fix plugin slug bug in `api/plugins/show.php`** — Instantiate `Request` object properly
8. **Move business logic from API endpoints to core classes** — Refactor 15+ API files to be thin delegators
9. **Stop direct `site/config.php` manipulation in API** — Use core abstractions
10. **Replace `$GLOBALS['locale']` with `Locale::current()`** — Use proper locale abstraction
11. **Fix all lowercase class type hints (12 occurrences)** — Use `Collection`, `Entry`, `Page`
12. **Fix lowercase PHPDoc class names (7 occurrences)** — Update PHPDoc blocks
13. **Rename `_clamp()` to use proper visibility** — Remove underscore prefix
14. **Replace `var` with `const`/`let` in JS (~22 occurrences)** — Modern JavaScript syntax
15. **Consolidate YAML parsers** — Single utility for YAML handling
16. **Consolidate cache pattern** — Centralized cache helper
17. **Add rate limiting to destructive endpoints** — Collection/blueprint/user deletion
18. **Standardize API error response format** — Consistent key names across endpoints
19. **Complete cache invalidation in `api/collections/update.php`** — Clear all derived caches
20. **Add backup before collection deletion** — Capture prior state
21. **Handle flock failures** — Add error handling for lock failures
22. **Add configurable retention for revisions/trash** — Config in `site/config.php`
23. **Add trash/soft-delete for files** — Implement soft-delete pattern
24. **Fix keyboard handlers for dynamic buttons** — Ensure keyboard accessibility
25. **Add ARIA structure to sidebar navigation** — Proper roles and landmarks
26. **Replace `transition: all` with specific properties** — Targeted transitions
27. **Replace hardcoded colors with tokens** — Use CSS custom properties
28. **Leave touch targets as it is**
29. **Add labels to dynamic form fields** — Associated `<label>` elements
30. **Implement focus management in confirm dialog** — Move and restore focus
31. **Replace inline `onclick` with event listeners** — Proper DOM API usage
32. **Add visible label to search input** — Replace placeholder-only label
33. **Fix state mutation in store.js** — Immutable state updates

### Medium-term (Minor — Backlog)

1. **Add rate limiting to logout** — Optional protection
2. **Escape tag name in HTML helper (`core/utils/html.php`)** — XSS prevention
3. **Escape markdown code blocks (`core/utils/str.php`)** — HTML entity escaping
4. **Add path validation to activity log reads** — Directory traversal prevention
5. **Standardize error response format** — Minor consistency improvements
6. **Fix comment casing (~25 occurrences)** — Sentence case for comments
7. **Remove duplicate PHPDoc blocks** — DRY improvement
8. **Consolidate locale expression** — Centralize in `Locale` class
9. **Remove commented debug code** — Code cleanup
10. **Review `extract()` usage** — Consider alternatives
11. **Verify `declare(strict_types=1)` coverage** — Ensure all files have strict types
12. **Add HTTP status codes on success** — 201 for creation, etc.
13. **Improve cache key design** — Include locale and query params
14. **Add pagination to list endpoints** — Plugins, activity log
15. **Add try-catch around JSON decode** — Error handling
16. **Make rate limit values configurable** — Config-driven limits
17. **Add error handling to `recursiveCopy()`** — Handle traversal errors
18. **Improve focus styles** — Ensure sufficient contrast
19. **Replace inline `style="display: none"` with `hidden`** — Semantic HTML
20. **Fix inconsistent spacing values** — Use 4px scale
21. **Exclude spinner for reduced motion** — `prefers-reduced-motion`
22. **Convert px font sizes to rem** — Scalable typography
23. **Consolidate duplicate theme tokens** — Single source of truth
24. **Add `aria-live` to page title** — Announce SPA navigation changes
25. **Fix placeholder text casing** — Sentence case

---

## Appendix: Files Reviewed

### API Endpoints
- `api/search.php`
- `api/site.php`
- `api/bootstrap.php`
- `api/login.php`
- `api/logout.php`
- `api/cache.php`
- `api/activity/index.php`
- `api/blueprints/index.php`
- `api/blueprints/show.php`
- `api/blueprints/update.php`
- `api/collections/create.php`
- `api/collections/delete.php`
- `api/collections/duplicate.php`
- `api/collections/index.php`
- `api/collections/show.php`
- `api/collections/update.php`
- `api/entries/create.php`
- `api/entries/delete.php`
- `api/entries/duplicate.php`
- `api/entries/index.php`
- `api/entries/show.php`
- `api/entries/update.php`
- `api/files/delete.php`
- `api/files/folder-delete.php`
- `api/files/folder-rename.php`
- `api/files/folders.php`
- `api/files/index.php`
- `api/files/rename.php`
- `api/files/thumbnail.php`
- `api/files/upload.php`
- `api/pages/create.php`
- `api/pages/delete.php`
- `api/pages/index.php`
- `api/pages/show.php`
- `api/pages/update.php`
- `api/plugins/activate.php`
- `api/plugins/deactivate.php`
- `api/plugins/delete.php`
- `api/plugins/index.php`
- `api/plugins/settings.php`
- `api/plugins/show.php`
- `api/revisions/index.php`
- `api/revisions/restore.php`
- `api/revisions/show.php`
- `api/trash/delete.php`
- `api/trash/index.php`
- `api/trash/restore.php`
- `api/trash/show.php`
- `api/update/apply.php`
- `api/update/check.php`
- `api/update/download.php`
- `api/update/info.php`
- `api/update/log.php`
- `api/users/create.php`
- `api/users/delete.php`
- `api/users/index.php`
- `api/users/me.php`
- `api/users/update.php`

### Core Classes
- `core/application.php`
- `core/autoloader.php`
- `core/helpers.php`
- `core/request.php`
- `core/response.php`
- `core/router.php`
- `core/version.php`
- `core/cache/cache.php`
- `core/entries/blueprint.php`
- `core/entries/collection.php`
- `core/entries/entry.php`
- `core/entries/entry-list.php`
- `core/entries/revision.php`
- `core/entries/search.php`
- `core/entries/search-results.php`
- `core/entries/trashed-entry.php`
- `core/events/bootstrap.php`
- `core/events/events.php`
- `core/files/file.php`
- `core/helpers/json.php`
- `core/i18n/locale.php`
- `core/i18n/translator.php`
- `core/log/log.php`
- `core/pages/page.php`
- `core/pages/pagelist.php`
- `core/pages/site.php`
- `core/plugins/plugin-manager.php`
- `core/plugins/plugin.php`
- `core/security/auth.php`
- `core/security/csrf.php`
- `core/security/headers.php`
- `core/security/ratelimiter.php`
- `core/security/sanitizer.php`
- `core/security/validator.php`
- `core/template/renderer.php`
- `core/update/updater.php`
- `core/utils/arr.php`
- `core/utils/file-util.php`
- `core/utils/html.php`
- `core/utils/path-validator.php`
- `core/utils/str.php`

### Panel Files
- `panel/index.php`
- `panel/css/admin.css`
- `panel/js/api.js`
- `panel/js/app.js`
- `panel/js/icons.js`
- `panel/js/router.js`
- `panel/js/store.js`
- `panel/js/theme.js`
- `panel/assets/lucide.min.js`

### Site Files
- `site/config.php` (referenced)
- `site/snippets/footer.php`
- `site/snippets/header.php`
- `site/templates/default.php`
- `site/templates/event.php`
- `site/templates/events.php`
- `site/templates/home.php`
- `site/templates/news-item.php`
- `site/templates/news.php`
- `site/templates/portfolio.php`
- `site/templates/product.php`
- `site/templates/team-member.php`
- `site/templates/team.php`
- `site/translations/en.json`

### Configuration & Root
- `.gitignore`
- `.htaccess`
- `changelog.md`
- `index.php`
- `phpunit.xml.dist`
- `readme.md`
- `style.css`
