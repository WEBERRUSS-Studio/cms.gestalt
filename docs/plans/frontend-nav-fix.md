# Frontend Navigation Fix — Handoff

## Problem

Frontend navigation links are broken on nginx deployments. Clicking nav links (About, Portfolio, Events, News) results in 404 errors.

## Root Cause

The CMS relies on `.htaccess` rewrite rules to route clean URLs (like `/about`) to `index.php`:

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.*)$ index.php [QSA,L]
```

**`.htaccess` does not work on nginx.** Every URL must map to an actual `.php` file on disk. This is a hard constraint documented in AGENTS.md.

Currently, generated links like `/about` or `/events` have no corresponding file on disk, so nginx returns 404.

## Affected URL Generation Points

All places that generate frontend URLs need to include `index.php/` in the path:

| File | Function/Method | Current Output | Required Output |
|------|----------------|----------------|-----------------|
| `core/helpers.php` | `url($path)` | `/about` | `/index.php/about` |
| `core/pages/page.php` | `Page::url()` | `/about` | `/index.php/about` |
| `core/entries/entry.php` | `Entry::url()` | `/events/concert` | `/index.php/events/concert` |
| `core/entries/collection.php` | `Collection::url()` | `/events` | `/index.php/events` |
| `core/files/file.php` | `File::url()` | (check) | (check) |
| `core/utils/str.php` | `Str::markdown()` link/image prepending | `/about` | `/index.php/about` |
| `core/application.php` | (check BASE_URL usage) | — | — |
| `core/plugins/plugin.php` | (check BASE_URL usage) | — | — |
| `core/security/auth.php` | redirect URL | `/panel/` | `/panel/` (OK — panel/index.php exists) |

## Proposed Fix

### Approach: Add `index.php/` prefix to all frontend URLs

The cleanest approach is to modify the `url()` helper and all `url()` methods to include `index.php/` for frontend routes. API and panel routes already work because they map to actual `.php` files.

### Changes needed

#### 1. `core/helpers.php` — `url()` helper
```php
function url(string $path = ''): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    $path = '/' . ltrim($path, '/');
    
    // Prepend index.php/ for frontend routes (not API, panel, or static assets)
    if (strpos($path, '/api/') !== 0 && strpos($path, '/panel') !== 0) {
        // Skip for static assets
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'webp', 'woff', 'woff2', 'ttf', 'woff2', 'map'])) {
            $path = '/index.php' . $path;
        }
    }
    
    return $base . $path;
}
```

#### 2. `core/pages/page.php` — `Page::url()`
```php
public function url(?string $locale = null): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    if ($this->parent && $this->parent->slug() !== '') {
        $path = $this->parent->url() . '/' . $this->slug;
    } else {
        $path = '/index.php/' . $this->slug;
    }

    if ($locale !== null) {
        return $base . Locale::urlFor($path, $locale);
    }

    return $base . $path;
}
```

#### 3. `core/entries/entry.php` — `Entry::url()`
```php
public function url(?string $locale = null): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    $collectionSlug = $this->collection ? $this->collection->slug() : '';
    $path = '/index.php/' . $collectionSlug . '/' . $this->slug;

    return $base . Locale::urlFor($path, $locale);
}
```

#### 4. `core/entries/collection.php` — `Collection::url()`
```php
public function url(): string { return '/index.php/' . $this->name; }
```

#### 5. `core/utils/str.php` — `Str::markdown()` link/image prepending
```php
// In image callback:
if (strlen($src) > 0 && $src[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
    $src = BASE_URL . '/index.php' . $src;
}

// In link callback:
if (strlen($href) > 0 && $href[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
    $href = BASE_URL . '/index.php' . $href;
}
```

#### 6. `core/request.php` — Strip `index.php/` from path
The Request class needs to recognize `index.php/` in the URL path and strip it so routing works:
```php
// After stripping base path, also strip /index.php prefix
if (strpos($this->pathInfo, '/index.php/') === 0) {
    $this->pathInfo = '/' . substr($this->pathInfo, strlen('/index.php/'));
} elseif ($this->pathInfo === '/index.php') {
    $this->pathInfo = '/';
}
```

#### 7. `site/snippets/header.php` — Nav links
The header already uses `url($path)` so it will automatically get the fix. No changes needed.

#### 8. `core/router.php` — `renderNotFound()` 
The 404 page links back to `$base` — ensure it uses `url('/')` or includes `index.php/`.

## Request Path Handling

When a request comes in as `/index.php/about`, the Request class must strip `/index.php/` so the Router sees `/about`. This is the critical piece — without it, the router would try to find a page with slug `index.php/about`.

## Locale URLs

With locale prefixes, URLs should look like:
- Default locale: `/index.php/about`
- Non-default locale: `/de/index.php/about`

`Locale::urlFor()` adds the prefix before the path, so it will work correctly once the base paths include `index.php/`.

## Files to Modify

1. `core/helpers.php` — `url()` function
2. `core/pages/page.php` — `Page::url()` method
3. `core/entries/entry.php` — `Entry::url()` method
4. `core/entries/collection.php` — `Collection::url()` method
5. `core/utils/str.php` — `Str::markdown()` BASE_URL prepending
6. `core/request.php` — Strip `index.php/` from path
7. `core/router.php` — `renderNotFound()` home link
8. `core/files/file.php` — Check `File::url()` if it generates frontend URLs

## Verification

After the fix:
1. Nav links should point to `/index.php/about`, `/index.php/portfolio`, etc.
2. Collection links should point to `/index.php/events`, `/index.php/news`, etc.
3. Entry links should point to `/index.php/events/concert`, etc.
4. All pages should load correctly on nginx without rewrite rules
5. Apache with `.htaccess` should continue working (the `index.php/` in URL is transparent)

## Notes

- This change is backward compatible with Apache (`.htaccess` rewrites `/about` → `index.php`, and direct `/index.php/about` also works)
- The `url()` helper is the central point — fixing it covers most template-generated links
- `Page::url()`, `Entry::url()`, `Collection::url()` are used by the API and panel, so they must also be updated
- `Str::markdown()` handles links inside Markdown content — these also need the prefix
