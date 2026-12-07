# Debugging

**The order is sacred:**

1. **Logs first** — `.logs/YYYY-MM.log`, the API error response, the server error log. Do not guess what happened; read it.
2. **Reproduce** — minimal and deterministic. CLI simulation: set the constants, start the session, call the class directly (the project's agent instruction file, § "Testing via CLI").
3. **Root cause** — fix the cause, not the symptom. Suppressing a warning is forbidden (exception: documented in a code comment).
4. **Verify** — Iron Loop: test + HTTP smoke + console-error check.
5. **Record** — recurring patterns → `../docs/troubleshooting.md` or `../memory/` (workshop records, not shipped here).

No shotgun debugging: one hypothesis at a time, each one measurably falsifiable.

**Formerly:** `.pi/rules/40-debugging.md`
