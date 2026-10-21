# 00 — Prime Directive (Invarianten)

Gilt für **jeden** Code und **jede** Entscheidung. Ausnahmen nur per Decision Record in `../decisions/`.

## Regeln

1. **Vanilla first.** PHP-Core und Panel-Frontend ohne Framework, ohne Build-Step. Neue Abhängigkeit nur mit dokumentierter Begründung (PR + Changelog).
2. **Zero-Debt.** Jede Aufgabe hinterlässt den Code nicht schlechter als vorgefunden. Refactoring mitnehmen, nicht aufschieben.
3. **Iron Loop.** Ändern → Testen → Verifizieren (HTTP + Konsolenfehler) → Commit. Eine Aufgabe ohne Verifikation ist **nicht fertig**. (Kanonierte Definition — Anwendung an Runtime: `robustness.md`, an Fehler: `debugging.md`.)
4. **Never trust input.** Jeder externe Wert (Request, Upload, Datei, Config) wird vor Verwendung sanitized/validiert. Details: `security.md`.
5. **Menschlich lesbarer Code.** Keine trickreichen Einzeiler, keine tiefe Verschachtelung, keine magischen Zahlen. Lesbare Namen vor Kürze.

## Warum

Flat-File-CMS ohne Framework: der Code ist das Produkt. Jeder Layer muss von einer Person lesbar und wartbar bleiben — das ist das Wartungsbudget (siehe `.agents/audits/pending/release-readiness-audit-2026-09-09.md` §4).
