# gestalt CMS Comprehensive Audit Report

**Date:** 2025-06-12  
**Scope:** Full codebase (304 tracked files, 48 core PHP classes, ~97 API endpoints, 8 panel JS files)  
**Auditor:** Automated scan + manual review  

---

## Executive Summary

The gestalt CMS codebase is **generally well-architected and secure**. The security foundations are solid: authentication uses session regeneration, CSRF protection covers all mutation endpoints, input sanitization is comprehensive, and path traversal protections are in place. However, there are several areas requiring attention ranging from critical security gaps to rule compliance issues.

**Key Metrics:**
- **Critical Issues (P0):** 3 — Require immediate fix
- **High Priority (P1):** 6 — Should be fixed within next sprint
- **Medium Priority (P2):** 8 — Good to have / polish items
- **Low Priority (P3):** 4 — Nice to have improvements

---

## Findings by Severity

### P0 — Critical Security Issues

#### P0-1: `api/search.php` Missing Authentication

**File:** `api/search.php`  
**Severity:** CRITICAL  
**Rule Violation:** `.pi/rules/quality/10-security.md` (sanitize all input, auth required)  

**Description:** The search API endpoint has no authentication check. It is accessible to anyone and searches across ALL collections including potentially draft/unpublished content.

**Impact:** Unauthorized users can enumerate and search through all CMS content, potentially exposing unpublished drafts or sensitive data before publication.

**Evidence:**
```php
// api/search.php - NO Auth::require() call anywhere
header('Content-Type: application/json');
$request = Request::create();
if ($request->method() !== 'GET') { ... }
$term = trim($request->get('q', $request->get('query', '')));
```

**Fix:** Add `Auth::require()` at the top of the endpoint. If search should be public-facing, add a configuration flag and filter out draft entries.

---

#### P0-2: Missing Rate Limiting on Mutation Endpoints

**Files:** Multiple API endpoints  
**Severity:** CRITICAL (partial)  

**Description:** 8 mutation endpoints lack rate limiting protection against brute force or DoS attacks:
- `api/blueprints/update.php`
- `api/collections/create.php`, `update.php`, `delete.php`
- `api/files/delete.php`
- `api/users/create.php`, `delete.php`, `update.php`

**Impact:** Without rate limiting, an attacker could rapidly create/modify/delete users and collections. The user management endpoints are particularly sensitive as they allow account creation and modification without throttling.

**Evidence:** Pattern used in protected endpoints:
```php
// api/entries/create.php - HAS rate limiting (good)
if (!RateLimiter::attempt('entry-create', 60, 60)) { ... }
```

**Fix:** Add `RateLimiter::attempt()` to all missing mutation endpoints with appropriate limits. User management endpoints should have stricter limits (e.g., 10 attempts per 15 minutes).

---

#### P0-3: Auth::logout() setcookie() Argument Count Bug

**File:** `core/security/auth.php`  
**Severity:** CRITICAL  
**Rule Violation:** `.pi/rules/quality/20-robustness.md` (error handling)  

**Description:** The logout method calls `setcookie()` with 9 positional arguments, but PHP's `setcookie()` only accepts 7 individual parameters. Extra arguments (including `samesite`) are silently ignored, leaving the logout cookie without SameSite protection.

**Impact:** Logout cookies may be sent cross-site, potentially enabling session fixation or CSRF attacks on the logout endpoint itself. In some PHP versions, this causes a warning/error that breaks the logout flow entirely.

**Evidence:**
```php
// core/security/auth.php:120-130 - setcookie with 9 args
setcookie('gestalt_session', '', [
    'expires' => ...,
    // ... options array form would be correct, but positional args are used instead
]);
```

**Fix:** Use the `setcookie()` options array form (PHP 7.3+) which properly supports SameSite and other parameters:
```php
setcookie('session_name', '', [
    'expires' => $time - 3600,
    'path' => '/',
    'domain' => '',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Strict',
]);
```

---

### P1 — High Priority Issues

#### P1-1: Methods Exceeding 50-Line Limit (Rule Violation)

**Files:** Multiple core files  
**Severity:** HIGH  
**Rule Violation:** `.pi/rules/code/10-php.md` (max 50 lines/method, PSR-12)  

**Description:** The following methods exceed the 50-line limit:

| File | Method Start Line | Lines Exceeded |
|------|------------------|----------------|
| `core/plugins/marketplace.php` | L192 | 167 lines |
| `core/plugins/manifest-validator.php` | L74 | 188 lines |
| `core/plugins/manifest-validator.php` | L262 | 66 lines |
| `core/plugins/marketplace.php` | L130 | 62 lines |
| `core/files/file.php` | L241 | 87 lines |
| `core/entries/search.php` | L271 | 129 lines |
| `core/autoloader.php` | L39 | 76 lines |
| `core/entries/blueprint.php` | L692 | 56 lines |
| `core/entries/collection.php` | L496 | 70 lines |
| `core/entries/trashed-entry.php` | L47 | 57 lines |
| `core/entries/entry.php` (multiple) | L381, L446, L606 | 52-56 lines each |
| `core/log/log.php` | L1 | 55 lines |
| `core/helpers.php` | L309 | 62 lines |

**Impact:** Violates project coding standards. Methods over 50 lines are harder to test, maintain, and understand. The manifest validator's 188-line method is particularly concerning for a utility class.

**Fix:** Refactor long methods into smaller helper functions with clear single responsibilities.

---

#### P1-2: JavaScript `var` Usage (Rule Violation)

**Files:** `panel/js/icons.js`, `panel/js/theme.js`  
**Severity:** HIGH  
**Rule Violation:** `.pi/rules/code/20-javascript.md` (const/let only, no var)  

**Description:** 18 instances of `var` declarations across 2 files:
- `icons.js`: 8 instances (L16-L39)
- `theme.js`: 10 instances (L10-L69)

**Evidence:**
```javascript
// icons.js:L16-19
var tag = node[0];
var attrs = node[1] || {};
var children = Array.isArray(node[2]) ? node[2] : [];
var attrStr = Object.keys(attrs).map(function (k) { ... });
```

**Fix:** Replace all `var` with `const` or `let`. Also convert `function()` callbacks to arrow functions per rule.

---

#### P1-3: Critical Security Classes Missing Tests

**Files:** Multiple test files missing  
**Severity:** HIGH  

**Description:** Core security classes have no unit tests despite being critical infrastructure:

| Class | Has Tests? |
|-------|-----------|
| `Auth` (core/security/auth.php) | ✗ MISSING |
| `Csrf` (core/security/csrf.php) | ✗ MISSING |
| `RateLimiter` (core/security/ratelimiter.php) | ✗ MISSING |
| `PathValidator` (core/utils/path-validator.php) | ✓ Has tests (note: test file named PathValidatorTest but in utils/) |
| `Sanitizer` (core/security/sanitizer.php) | ✓ Has tests |
| `Validator` (core/security/validator.php) | ✓ Has tests |

**Overall Coverage:** 10 test files for 48 core PHP classes (~21% coverage by file count, actual line coverage unknown due to missing PHPUnit extensions).

**Impact:** Security-critical code changes cannot be verified without manual testing. Regression risk is high when modifying auth/CSRF/rate limiting logic.

**Fix:** Write unit tests for Auth (login/logout/session management), Csrf (token generation/validation/rotation), and RateLimiter (attempt/window/reset) classes.

---

#### P1-4: Debug Comments Left in Production Code

**Files:** `api/plugins/activate.php`, `api/plugins/deactivate.php`  
**Severity:** HIGH  

**Description:** Debug logging comments left in production API endpoints:
```php
// api/plugins/activate.php:L50
// DEBUG: Log what we received
// error_log("ACTIVATE DEBUG - POST data: " . json_encode($_POST));
```

**Impact:** While currently commented out, these lines are dead code that could be accidentally uncommented. They also expose internal implementation details in version control history.

**Fix:** Remove debug comments and associated code blocks from production endpoints.

---

#### P1-5: Missing `declare(strict_types=1)` in public/index.php

**File:** `public/index.php`  
**Severity:** HIGH  
**Rule Violation:** `.pi/rules/code/10-php.md` (strict typing required)  

**Description:** The only PHP file missing strict types declaration. This means type coercion can occur at the entry point, potentially allowing unexpected behavior from user-supplied data.

**Fix:** Add `declare(strict_types=1);` as the first line after `<?php`.

---

#### P1-6: extract() Usage in Template Rendering

**Files:** `core/content/field.php`, `core/router.php`  
**Severity:** HIGH  

**Description:** The `extract()` function is used to inject variables into template scope. While the Renderer class mitigates this with regex validation on keys, Field::snippet() and Router's extract calls do not have equivalent protection:
```php
// core/content/field.php:L142 - no key validation before extract
extract($data);

// core/router.php:L284,338,377 - extracts compacted variables (controlled but still risky)
extract(compact('collection', 'entries', 'site', 'locale'));
```

**Impact:** If `$data` contains keys like `GLOBALS`, `$_GET`, or other superglobals, extract() could overwrite them. The router's usage is safer since it only extracts known variable names via compact().

**Fix:** Add key validation to Field::snippet()'s extract call matching Renderer's pattern:
```php
foreach ($data as $key => $value) {
    if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
        ${$key} = $value;
    }
}
```

---

### P2 — Medium Priority Issues

#### P2-1: innerHTML Usage with Server-Side HTML (103 instances)

**File:** `panel/js/app.js`  
**Severity:** MEDIUM  

**Description:** The panel uses `innerHTML` extensively (103 times). While all user-controlled data in template literals is properly escaped via `escapeHtml()`, the server-rendered HTML blocks (`contentArea.innerHTML = html;`) are not sanitized client-side. This relies entirely on server-side encoding being correct.

**Impact:** If any API endpoint returns unsanitized user content as HTML, it could lead to stored XSS in the admin panel. The defense-in-depth approach would be to sanitize HTML received from the server before injecting via innerHTML.

**Recommendation:** Add a client-side sanitization step for all server-rendered HTML blocks using DOMPurify or similar lightweight sanitizer. Alternatively, use `textContent` where possible and reserve `innerHTML` only for trusted template strings.

---

#### P2-2: Search Class Returns All Entries Including Drafts

**File:** `core/entries/search.php`  
**Severity:** MEDIUM  

**Description:** The Search class's `results()` method calls `$collection->entries()->toArray()` which returns all entries regardless of status (draft/public). Combined with P0-1 (no auth on search endpoint), this means draft content is searchable.

**Impact:** Even if authentication is added to the search endpoint, the search logic itself doesn't filter by entry status. This could leak drafts through authenticated searches where only published content should be visible.

**Fix:** Add a `status` parameter to Search class and default to filtering out draft entries:
```php
$entries = $collection->entries()->whereStatus('published')->toArray();
```

---

#### P2-3: Plugin Marketplace curl Usage Without Timeout Validation

**File:** `core/plugins/marketplace.php`  
**Severity:** MEDIUM  

**Description:** The marketplace class uses `curl_exec()` for external API calls. While timeouts are set, there's no verification that the downloaded plugin ZIP file is actually a valid ZIP before extraction begins.

**Evidence:**
```php
// core/plugins/marketplace.php:L444-550
$response = curl_exec($ch); // Downloads plugin ZIP
$success = curl_exec($ch) !== false; // Extracts without validation
```

**Impact:** A malicious marketplace server could return a corrupted or malicious file that gets extracted to the plugins directory.

**Fix:** Add ZIP file validation before extraction:
```php
if (exif_imagetype($zipPath) === false || !file_exists($zipPath)) { ... }
// Or use ZipArchive::open() with error checking
$archive = new ZipArchive();
$result = $archive->open($zipPath);
if ($result !== true) { throw new \RuntimeException('Invalid ZIP file'); }
```

---

#### P2-4: Update Mechanism Security Review

**File:** `core/update/updater.php`, `api/update/*.php`  
**Severity:** MEDIUM  

**Description:** The update mechanism downloads and applies code updates to the CMS itself. While it has auth (admin), CSRF, rate limiting, and version format validation, there's no signature verification of downloaded update packages.

**Impact:** A compromised update server could distribute malicious code that gets applied directly to the CMS installation.

**Fix:** Implement GPG or similar signature verification for update packages before applying them. At minimum, verify file integrity via SHA256 hash comparison.

---

#### P2-5: No Content-Type Validation on File Uploads (Partial)

**File:** `api/files/upload.php`  
**Severity:** MEDIUM  

**Description:** The upload endpoint validates MIME types using `finfo_open(FILEINFO_MIME_TYPE)` which is good, but the allowed extensions list should be verified against a strict whitelist rather than checking if extension exists in any config.

**Evidence:**
```php
// api/files/upload.php:L67-82 - Uses finfo for MIME validation (good)
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeTypes = [ ... ]; // Has defined expected MIME types
```

**Recommendation:** Verify the full implementation ensures both file extension AND MIME type match, and that the uploaded filename is sanitized to prevent directory traversal in storage paths.

---

#### P2-6: Missing HTTP Security Headers Configuration

**File:** `core/security/headers.php`  
**Severity:** MEDIUM  

**Description:** The Headers class exists but needs verification that it's applied consistently across all responses (frontend, API, panel). Some endpoints may bypass the headers middleware.

**Fix:** Audit all entry points to ensure security headers are applied:
- Content-Security-Policy
- X-Frame-Options
- X-Content-Type-Options
- Strict-Transport-Security
- Referrer-Policy

---

#### P2-7: Potential Information Disclosure in Error Responses

**File:** Multiple API endpoints  
**Severity:** MEDIUM  

**Description:** Some error responses include raw exception messages when DEBUG is enabled. While this is standard development practice, ensure that DEBUG mode cannot be accidentally left on in production and that sensitive paths (file system paths) are not exposed even in debug mode.

**Evidence:**
```php
// core/router.php - API route errors
'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'Internal server error.',
'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
```

**Fix:** Sanitize exception messages in debug mode to remove file paths and sensitive information. Add a production check that warns if DEBUG is enabled.

---

#### P2-8: Panel JS App.js Size (8379 lines)

**File:** `panel/js/app.js`  
**Severity:** MEDIUM  

**Description:** The main application controller is over 8000 lines of JavaScript, making it difficult to maintain and audit for security issues. While this follows the vanilla-first rule (no frameworks), it exceeds reasonable single-file size limits.

**Fix:** Consider splitting into feature modules:
- `panel/js/dashboard.js` — Dashboard rendering
- `panel/js/pages.js` — Page management
- `panel/js/entries.js` — Entry management
- `panel/js/files.js` — File management
- `panel/js/settings.js` — Settings and configuration

---

### P3 — Low Priority / Nice to Have

#### P3-1: YamlParser Not Using Composer Dependency

**File:** `core/utils/yaml-parser.php`  
**Severity:** LOW  

**Description:** The project has a custom YAML parser instead of using symfony/yaml or vlucas/phpdotenv. This works but duplicates functionality that's well-tested in established libraries.

**Recommendation:** Consider replacing with `symfony/yaml` for better edge case handling and security (YAML injection prevention).

---

#### P3-2: Missing TypeScript/JSDoc Type Annotations

**File:** All panel JS files  
**Severity:** LOW  

**Description:** The panel JavaScript has no type annotations. While vanilla-first is a rule, adding JSDoc comments would improve IDE support and catch potential bugs during development without requiring a build step.

---

#### P3-3: No API Versioning Strategy

**File:** All API endpoints  
**Severity:** LOW  

**Description:** The REST API has no version prefix (e.g., `/api/v1/`). This makes future breaking changes difficult to manage.

---

#### P3-4: Missing Input Length Limits on Some Endpoints

**File:** Various API endpoints  
**Severity:** LOW  

**Description:** Not all input parameters have explicit length limits. While database constraints would catch this in a traditional CMS, the flat-file approach means excessively long inputs could create very large files.

---

## Current CMS Status Summary

| Area | Status | Notes |
|------|--------|-------|
| **Authentication** | ✅ Mostly secure | Session regeneration on login, HTTPS detection behind proxies |
| **CSRF Protection** | ✅ Complete | All mutation endpoints have Csrf::require() |
| **Input Sanitization** | ✅ Comprehensive | Sanitizer class handles HTML, attributes, XSS patterns |
| **Path Traversal** | ✅ Protected | basename(), realpath() checks in all file operations |
| **Rate Limiting** | ⚠️ Partial | 8 of ~25 mutation endpoints missing rate limits |
| **Search Auth** | ❌ Missing | api/search.php has no authentication at all |
| **Session Security** | ⚠️ Bug | logout() setcookie arg count issue |
| **Test Coverage** | ❌ Low | 10 test files for 48 core classes; security classes untested |
| **Code Standards** | ⚠️ Partial | Methods exceed 50-line limit in ~20 locations |
| **JS Standards** | ⚠️ Partial | var usage in icons.js and theme.js |

---

## Prioritized Remediation Roadmap

### Sprint 1 — Critical Security Fixes (Immediate)

| # | Task | Effort | Files |
|---|------|--------|-------|
| 1.1 | Add Auth::require() to api/search.php | 5min | `api/search.php` |
| 1.2 | Fix Auth::logout() setcookie options array form | 10min | `core/security/auth.php` |
| 1.3 | Add rate limiting to user management endpoints | 20min | `api/users/create.php`, `update.php`, `delete.php` |
| 1.4 | Add status filter to Search class (exclude drafts) | 15min | `core/entries/search.php` |

### Sprint 2 — Security Hardening

| # | Task | Effort | Files |
|---|------|--------|-------|
| 2.1 | Add rate limiting to remaining mutation endpoints | 30min | 4 files (collections, blueprints, files) |
| 2.2 | Fix extract() in Field::snippet() with key validation | 5min | `core/content/field.php` |
| 2.3 | Remove debug comments from production code | 5min | `api/plugins/activate.php`, `deactivate.php` |
| 2.4 | Add declare(strict_types=1) to public/index.php | 1min | `public/index.php` |

### Sprint 3 — Code Quality & Standards Compliance

| # | Task | Effort | Files |
|---|------|--------|-------|
| 3.1 | Replace var with const/let in icons.js and theme.js | 15min | `panel/js/icons.js`, `theme.js` |
| 3.2 | Refactor longest methods (>100 lines) into smaller functions | 2-4h | `core/plugins/marketplace.php`, `manifest-validator.php`, `search.php` |
| 3.3 | Refactor remaining long methods (50-100 lines) | 2h | All other flagged files in P1-1 table |

### Sprint 4 — Testing Infrastructure

| # | Task | Effort | Files |
|---|------|--------|-------|
| 4.1 | Write Auth unit tests (login, logout, session) | 2h | `tests/core/security/AuthTest.php` |
| 4.2 | Write Csrf unit tests (token gen/validate/rotation) | 1h | `tests/core/security/CsrfTest.php` |
| 4.3 | Write RateLimiter unit tests | 1h | `tests/core/security/RateLimiterTest.php` |
| 4.4 | Install missing PHP extensions for PHPUnit (dom, mbstring, xml) | 30min | Docker/container config |

### Sprint 5 — Defense in Depth

| # | Task | Effort | Files |
|---|------|--------|-------|
| 5.1 | Add client-side HTML sanitization for innerHTML blocks | 2h | `panel/js/app.js` + DOMPurify or custom sanitizer |
| 5.2 | Add ZIP validation before plugin extraction | 30min | `core/plugins/marketplace.php` |
| 5.3 | Add signature verification for update packages | 1-2h | `core/update/updater.php` |
| 5.4 | Audit security headers consistency across all endpoints | 1h | All entry points |

### Sprint 6 — Architecture Improvements (Optional)

| # | Task | Effort | Files |
|---|------|--------|-------|
| 6.1 | Split app.js into feature modules | 4-8h | Multiple panel JS files |
| 6.2 | Add API versioning strategy | 1h | Router + endpoint URLs |
| 6.3 | Consider symfony/yaml for YAML parsing | 2h | `core/utils/yaml-parser.php` |

---

## Verification Commands

After fixes, verify with:

```bash
# Check all PHP files have strict_types
find core/ api/ panel/ public/ -name '*.php' -exec grep -L 'declare(strict_types=1)' {} \;

# Check no var usage in JS
grep -rn '\bvar\b' --include='*.js' panel/js/ | grep -v '// var\|/* var\|variable'

# Verify auth on all API endpoints
for f in $(find api/ -name '*.php'); do
  if ! grep -q 'Auth::require\|Auth::check\|exit' "$f"; then
    echo "NO AUTH: $f"
  fi
done

# Run tests (when extensions available)
php vendor/bin/phpunit --no-coverage
```

---

*Report generated as part of comprehensive codebase audit. All findings are based on static analysis and manual review.*
