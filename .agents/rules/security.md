# Security

**Base rule: never trust input** (see `00-prime-directive.md`).

## Layers (implemented in this project)

| Layer | Implementation |
| --------- | ----------- |
| input | every external value (request, upload, file, config) cleaned through `Sanitizer`/`Validator` before use |
| output | encode HTML/JS output — the `Html` helper |
| auth | session-based; `Auth::require()`/`Auth::requirePermission(…)` in every protected endpoint |
| CSRF | `Csrf::validate()` on **all** mutations; token rotation after use |
| rate limiting | `RateLimiter` on login + write-heavy endpoints |
| paths | `PathValidator` on every file operation — no directory traversal |
| headers | `Headers::security()` (CSP, HSTS, X-Frame-Options, …) |
| secrets | `.env`/tokens never in the repository |

## Extensions

Extensions are arbitrary PHP with full server access → the trust model, manifest validation and ZIP security are documented in `../docs/extension-security.md` (a workshop record, not shipped here). Distribution is local only — `cli/gestalt ext:install` (a ZIP or an in-place directory) or a manual copy into `extensions/` — **no marketplace** (Decision [0006](../decisions/0006-no-plugin-marketplace.md)).

**Verification:** the security layers at a glance are listed in the project's agent instruction file (§ "Security Layers", a workshop record). Historical audits: `../audits/` (workshop records).

**Formerly:** `.pi/rules/10-security.md`
