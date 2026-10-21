# 0008 — Das Penpot-Sync-Arbeitsverzeichnis ist niemals Repo-Inhalt

- **Status:** Accepted
- **Date:** 2026-09-21
- **Deciders:** user + agent

## Context

Die penpot-sync-Pipeline hält ihr Arbeitsverzeichnis in `.penpot-sync/`: Helper-Skripte,
DOM- und Screen-Dumps, generierte Payloads, Token-Kataloge — und `auth-state.json`, einen
Playwright-storageState mit **lebendem PHPSESSID**, zur Laufzeit aus `.env` erzeugt
(`.penpot-sync/capture-auth.mjs`). Am 2026-09-17 wurde das Verzeichnis komplett mit
`feat/design-markers` committet (68e2ba7) und kam mit dem Merge in `main` am 2026-09-21
(c89d48c) in die Historie des Master-Zweigs. Das Verzeichnis aus dem Merge-Ergebnis zu werfen
bereinigt **nur den Tip-Tree**: `git show 68e2ba7:.penpot-sync/auth-state.json` liefert den
Wert weiterhin. Die Session war bereits ungültig (`/api/pages/index.php` antwortet mit dem
Cookie wie anonym mit `401 Authentication required`, `/panel/` rendert den Login-Screen ohne
`cms_is_logged_in`-Injection), und es war das einzige Secret unter den 37 Dateien: die
sonstigen „token"-Treffer sind Design-Tokens, und das Panel-Passwort liest
`capture-auth.mjs` zur Laufzeit aus `.env` und speichert es nirgends.

## Decision

1. **`.penpot-sync/` ist niemals Repo-Inhalt** — weder in `cms.gestalt` noch im
   `weberruss.studio`-Snapshot, und dort bereits vor dem ersten Pipeline-Lauf ignoriert.
   Was zwischen Sessions und Maschinen wandert, ist der committete Sync-Vertrag:
   `penpot-sync.config.json` plus die `@design`-Marker im CSS. Alles unter
   `.penpot-sync/` ist regenerierbar und damit Ballast.
2. **Widerruf schlägt Umschreiben.** Ein geleaktes Credential wird dort getötet, wo es
   wirkt (Session, Key) — nicht in der Git-Historie. Der umgekehrte Weg ist Arbeit an der
   Archäologie statt an der Sicherheit.
3. **Tripwire ist ein Test, kein Hook:** `tests/core/RepoHygieneTest.php`. (a) Kein
   getrackter Pfad unter `.penpot-sync/`; `.env`, `.git-credentials` und `auth-state.json`
   niemals per Basename getrackt. (b) Keine Credential-**Werte** im getrackten Tree:
   Session-/CSRF-Hex, Private-Key-Blöcke, URLs mit eingebettetem Passwort. Erwähnungen von
   Cookie-*Namen* und Dateinamen bleiben legal — Doku und Specs reden ständig darüber. Der
   Test ist mit einer gelegten Fake-Leakage verifiziert (beide Regeln schlagen mit
   `datei:zeile`), nicht nur grün gelaufen.

## Consequences

- Wer die Pipeline nutzt, muss das State-Verzeichnis neu erzeugen
  (`node .penpot-sync/capture-auth.mjs` u. a.). Der Preis ist akzeptiert; er ist billiger
  als eine Session-Kennung im Master eines Produkts.
- Der Cookie von 2026-09-17 bleibt **für immer in der main-Historie lesbar**. Er hat keinen
  Wert (ungültig, Dev-Instanz). Für die Entfernung müsste main umgeschrieben werden:
  force-push, `git gc --prune=now` auf dem Gitea-Server, jeder Consumer re-clone — und die
  zweite Rücksetzung desselben Zweigs innerhalb von zwei Tagen (Vorfall vom Vortag,
  2026-09-20). Bei derselben Leak-*Form* auf einer produktiven Instanz kippt die Rechnung:
  dann wird umgeschrieben.
- Neue Sync-Werkzeuge schreiben ausschließlich nach `.penpot-sync/`. Ein Branch, der Dateien
  *außerhalb* davon hinzufügt, ist eine Review-Frage, kein Merge.
- Der Test ist Pflegestelle: eine Doku mit einem echten Beispiel-Cookie-Wert ließe ihn
  scheitern. Der richtige Fix ist dann das Platzhalter-Beispiel, nicht eine aufgeweichte
  Regex.
- Die Helper-Skripte existieren damit an keiner versionierten Stelle, sondern nur in
  Arbeitsverzeichnissen. Bewusster Bus-Faktor; der generische Teil gehört langfristig in das
  penpot-sync-Skill (versioniert, repo-unabhängig), nicht in den Core.

## Alternatives (briefly)

- **Historie umschreiben (`git filter-repo`/BFG)** — verworfen: erzwingt main-Geschichte für
  ein Secret ohne Wert, zerlegt jeden bestehenden Clone/Snapshot, braucht Server-GC und
  riskiert genau den Force-Reset-Vorfall, der am 2026-09-20 aufgeräumt wurde.
- **Still nur die Merge-Dateien entfernen** (der erste Zustand) — verworfen: erzeugt ein
  falsches Sicherheitsgefühl, weil der Tipp-Baum sauber und die Geschichte voll ist; ohne
  Gitignore und Test geht der nächste Capture wieder rein.
- **Lokaler pre-commit-Hook** — verworfen: pro Maschine, nicht versioniert, wirkungslos
  gegen `git add -A` aus einem anderen Clone und gegen CI.
- **Eintrag in main belassen und Handhabung dokumentieren** — verworfen: das ist der
  Ausgangszustand, den dieses Record abschafft.
