# Troubleshooting — Common Errors

## `tempnam()` PHP 8.1+ Warning

**Symptom:**
```
API Error: Error: A server error occurred.
tempnam(): file created in the system's temporary directory
in /path/to/gestalt-dev/core/helpers.php on line 319
```

**Cause:** PHP 8.1+ emits an `E_WARNING` when `tempnam()` is called outside
the system's temporary directory.

**Fix:** Prepend `@` to suppress the warning (atomic rename requires same directory):
```diff
- $tmpFile = tempnam($dir, '.atomic_');
+ $tmpFile = @tempnam($dir, '.atomic_');
```

**File:** `core/helpers.php` line ~319

---

## nginx — `.htaccess` Ignored

**Symptom:**
```
API Error: Error: Server returned invalid JSON (HTTP 404): <html>
<head><title>404 Not Found</title></head>
...
nginx/1.31.1
```

**Cause:** nginx cannot read `.htaccess` — that is Apache-only.

**Fix:** gestalt CMS now uses direct `.php` paths in the frontend.
No API routing needed. Only an optional SPA fallback:
```nginx
location / { try_files $uri $uri/ /index.php$is_args$args; }
```

---

## `window.BASE_URL` Is Empty

**Symptom:**
```
API Error: Error: Server returned invalid JSON (HTTP 404)
Request goes to http://server/api/login instead of /gestalt-dev/api/login
```

**Cause:** `panel/index.php` computes `$projectBaseUrl` incorrectly when the
server strips the subdirectory prefix from the REQUEST_URI (e.g., via nginx `alias`).

**Fix:** `panel/js/api.js` derives the base URL from `location.pathname`:
```js
const panelMatch = path.match(/^(\/[^/]*\/panel)/);
if (panelMatch) {
    this.base = panelMatch[1].replace(/\/panel$/, '');
}
```

---

## API Calls Without `.php` Extension

**Symptom:** 404 on `/api/login`, `/api/pages/`, etc.

**Cause:** The web server looks for an exact file match.
Without rewrite rules or a router, the file must exist exactly.

**Fix:** All API calls in the frontend must use `.php` extensions:
```js
// Correct:
this.post(this.path("/api/login.php"), data);
this.get(this.path("/api/pages/index.php"), params);

// Wrong:
this.post(this.path("/api/login"), data);
this.get(this.path("/api/pages/"), params);
```

**Reference:** `panel/js/api.js` — all `this.path("/api/...")` calls

---

## CSRF Token Validation Failed

**Symptom:**
```json
{"success":false,"message":"CSRF token validation failed.",
 "errors":{"_csrf_token":"The CSRF token is invalid or missing."}}
```

**Cause:** CSRF tokens are stored in the session. Without a cookie
(e.g., curl without `-b`), a new session is created — the token does not match.

**Fix:** Send the session cookie:
```bash
curl -c cookies.txt -b cookies.txt ...
```

In the browser this should work automatically.

---

## Enable Debug Mode

**Symptom:** "A server error occurred." without details.

**Fix:** In `site/config.php`:
```php
'debug' => true,
```

---

## Panel Shows White Page

**Possible causes:**
1. PHP-FPM not running: `systemctl status php-fpm`
2. File permissions: `chmod 755` for directories, `644` for files
3. PHP version < 8.2: gestalt requires PHP 8.2+
4. `session` PHP extension missing: `php -m | grep session`

---

## Content Directory Not Writable

**Symptom:** "Unable to write file", "Permission denied"

**Fix:**
```bash
chown -R www-data:www-data /var/www/gestalt-dev/content
chmod -R 775 /var/www/gestalt-dev/content
```

## Admin Locked Out / Password Forgotten

There is no password reset flow (single-admin setup). Recovery requires file
access (SSH/SFTP):

1. Generate a new hash on the server (or any machine with PHP):

   ```bash
   php -r "echo password_hash('new-password', PASSWORD_ARGON2ID), PHP_EOL;"
   ```

2. Open `site/config.php` and replace the `password` value of your user with
   the generated hash.

3. If login is rate-limited (HTTP 429), wait 5 minutes or delete the rate-limit
   state in `core/cache/rate_limits/`.

## Tests Overwrote site/config.php (fixed 2026-07-09)

`AuthTest` used to overwrite the real `site/config.php` with a `testuser`
config and never restored it — after a PHPUnit run, the admin login was broken.
Since 2026-07-09 the test backs up and restores the config automatically.
If you hit this on an older checkout: restore `site/config.php` from
`site/config.example.php` and re-add your password hash.
