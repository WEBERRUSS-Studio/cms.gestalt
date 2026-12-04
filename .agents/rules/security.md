# Security

**Grundregel: Never trust input** (siehe `00-prime-directive.md`).

## Schichten (in diesem Projekt umgesetzt)

| Schicht | Umsetzung |
| --------- | ----------- |
| Input | Alle externen Werte (Request, Upload, Datei, Config) vor Verwendung via `Sanitizer`/`Validator` bereinigen |
| Output | HTML/JS-Ausgabe encoden — `Html`-Helper |
| Auth | Session-basiert; `Auth::require()`/`Auth::requirePermission(…)` in jedem geschützten Endpunkt |
| CSRF | `Csrf::validate()` bei **allen** Mutationen; Token-Rotation nach Nutzung |
| Rate Limiting | `RateLimiter` auf Login + schreibintensive Endpunkte |
| Pfade | `PathValidator` bei jeder Dateioperation — kein Directory-Traversal |
| Header | `Headers::security()` (CSP, HSTS, X-Frame-Options, …) |
| Secrets | `.env`/Tokens nie ins Repo (siehe `SYSTEM.md`) |

## Extensions

Extensions sind beliebiges PHP mit vollem Server-Zugriff → Trust-Modell, Manifest-Validierung und ZIP-Sicherheit: `../docs/extension-security.md`. Distribution nur per ZIP-Upload — **kein Marketplace** (Decision 0006).

**Verifikation:** Security-Layer im Überblick: AGENTS.md §"Security Layers". Historische Audits: `../audits/`.

**Ehemals:** `.pi/rules/10-security.md`
