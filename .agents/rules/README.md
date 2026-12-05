# Rules — Projekt-Standards & Operating Rules

Kuratierte Regel-Sammlung für cms.gestalt. Eine Datei = ein Thema: imperative Regeln, kurzes "Warum", Verifikation/Beispiel, Links.

## Benutzung

- **Session-Start:** `00-prime-directive.md` + die Regeln der Bereiches, in dem gearbeitet wird (PHP/JS/CSS/Content).
- Regeln schlagen allgemeine Gewohnheiten. Wenn Code und Regel divergieren: Code ist Fakt, Regel ist Ziel — Abweichung als Task beheben, nicht stillschweigend übernehmen.

## Struktur

- `00-*` = Invarianten (gilt für alles, keine Ausnahmen ohne Decision Record).
- Alle anderen Dateien sind thematisch — **keine Prioritätsordnung** (die frühere `NN-`-Präfix-Kodierung war undefiniert und wurde entfernt).

## Maintenance

- Änderungen über Feature-Branch + PR → `main` (siehe `version-control.md`).
- Regeländerungen mit breiter Wirkung → zusätzlich Decision Record in `../decisions/`.
- Rule-Dateien bleiben schlank (Ziel ≤ 80 Zeilen). Wenn eine Datei wächst: aufteilen.

## Revision 2026-09-15 (Sprache der Kommentare)

`SYSTEM.md` § Workflow schreibt seit jeher vor, dass Dokumentation und Code-Kommentare Englisch sind — sichtbar war das an keiner der Stellen, die Agenten tatsächlich lesen (`AGENTS.md`, `php.md`, `javascript.md`). Folge: neu geschriebener Code (u. a. `tests/e2e/`) war deutsch kommentiert.

| Änderung | Wo |
| ---------- | ----- |
| Regel Satz für Satz aufgenommen | `AGENTS.md` § Coding Conventions, `php.md`, `javascript.md` |
| Geltungsbereich festgehalten | Code-Kommentare, Docblocks, Entwickler-Doku (READMEs, Test-Namen, `.agents/**`) Englisch; `AGENTS.md` und `.agents/rules/` bleiben bewusst deutsch |
| Bestand | `.agents/notes/e2e-innerhtml-followup.md` dokumentiert, warum ein `innerHTML`-Altbestand nicht im selben Zug mit geändert wurde |

## Revision 2026-09-09 (Standards-Editor)

Die zuvor in `AGENTS.md` referenzierte `.pi/rules/*`-Menge (19 Dateien) existierte nie — alle Referenzen waren Dangling Links. Bewertung & Iteration:

| Bewertung | Ergebnis |
| ----------- | ---------- |
| 19 Dateien nur referenziert, nie materiell | 15 Dateien in `.agents/rules/` materiell |
| Redundanz: "Iron Loop" in 2 Files, "Vanilla-first" in 4, "Caching" in 2 | je 1 kanonischer Ort, andere verweisen |
| `NN-`-Präfix ohne definierte Ordnung (5× `10-`) | Prefix entfernt, nur `00-` für Invarianten |
| 60-extensions referenzierte Marketplace | an Decision 0006 angepasst (ZIP-Upload only) |
| 10-version-control ohne Workflow-Festlegung | an Decision 0004 angepasst (PR → `main`) |
| Naming & File-Structure, Robustness & Efficiency, Content & i18n überlappend | zu je 1 Datei konsolidiert |

**Alt → Neu-Mapping:** `10-naming-and-style` + `10-file-structure` → `naming-and-structure.md`; `10-php` → `php.md`; `20-javascript` → `javascript.md`; `40-css-and-ui` → `css.md`; `10-security` → `security.md`; `20-robustness` + `50-efficiency` → `robustness.md`; `10-version-control` → `version-control.md`; `20-changelog` → `changelog.md`; `30-release-process` → `release-process.md`; `40-content-format` + `20-i18n` → `content-and-i18n.md`; `40-debugging` → `debugging.md`; `50-core-separation` → `core-separation.md`; `60-extensions` → `extensions.md`; `30-orchestration` → `agent-orchestration.md`; `00-prime-directive` → unverändert (Invariante).

## Revision 2026-12-04 (Drei-Säulen-Vokabular, Decision 0031)

`project.md` beschreibt Core/Modules/Extensions; der Code nannte die Extensions-Ebene durchgängig "Extensions". Decision [0031](../decisions/0031-name-the-layers-core-modules-extensions.md) setzt das Vokabular fest (harter Bruch, keine Migration — 0.1.0 ist unveröffentlicht, Decision 0023) und löscht die Marketplace-Mechanik statt sie deaktiviert zu lassen (0006, Änderung durch 0031).

| Änderung | Wo |
| --- | --- |
| `50-core-separation` neu geschrieben: Drei Ebenen, Infra-Kriterium, Agent-Boundary | `core-separation.md` |
| `extensions.md` → `extensions.md` (mit Übergangs-Marker: physisch bleibt die Ebene bis PILLAR-03 `extensions/`) | `extensions.md` |
| Referenzen in `AGENTS.md` und `tests/core/extensions/BundledExtensionManifestTest.php` mitgezogen | dort |

**Alt → Neu:** `extensions.md` → `extensions.md`.
