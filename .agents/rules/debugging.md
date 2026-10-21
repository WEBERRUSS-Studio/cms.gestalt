# Debugging

**Reihenfolge ist heilig:**

1. **Logs first** — `.logs/YYYY-MM.log`, API-Fehlerantwort, Server-Error-Log. Nicht raten, was passiert ist, nachlesen.
2. **Reproduzieren** — minimal und deterministisch. CLI-Simulation: AGENTS.md §"Testing via CLI" (Session + Konstanten setzen, Klasse direkt aufrufen).
3. **Root Cause** — die Ursache fixen, nicht das Symptom. Warning wegdrücken = verboten (Ausnahme: dokumentiert in Code-Kommentar).
4. **Verifizieren** — Iron Loop: Test + HTTP-Smoke + Konsolenfehler-Check (AGENTS.md §"Verification Workflow").
5. **Festhalten** — sich wiederholende Muster → `../docs/troubleshooting.md` oder `../memory/`.

Kein Shotgun-Debugging: eine Hypothese nach der anderen, jede messbar falsifizierbar.

**Ehemals:** `.pi/rules/40-debugging.md`
