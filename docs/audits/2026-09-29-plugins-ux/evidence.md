# 2026-09-29 — Plugins-Seite: Senior-UX-Evaluation + Iteration (E23)

**Repo:** cms.gestalt, Branch `feat/panel-plugins-ux` (enthält den noch ungemergten
E17-Branch `feat/panel-settings-structure`, `d263de8` + `6ee5ede`)
**Gemessen am:** Live-Panel (Snapshot, alter Stand = „Vorher") und einer
Preview-Install (Kopie des Snapshots + die neuen panel-Dateien = „Nachher"),
1440 / 390 px, light + dark, Playwright computed styles.

## Evaluation (Ist-Zustand Vorher)

Stärken (bleiben): Brutalist-Panelstil (1px-Rahmen, harte Schatten, Mono-Version),
E3-Räumen (keine Meta-Zeile, Tooltip am Namen), Inline-Settings mit Keyboard-Toggle,
`aria-expanded`, Confirm-Dialog vor Delete.

Befunde:

1. **Zustand nicht scannbar** — Aktive/Inaktive Karten unterscheiden sich nur im
   Badge-Text (`Active`/`Inactive` als Fettschrift-Text) und einer 3px linken Kante.
   Beim Scannen liest das Auge zuerst Name/Description, nicht den Zustand.
2. **Aktionen gleichgewichtig** — `Deactivate` (primär) und `Delete` (destruktiv)
   stehen als gleich große Textbuttons in jeder Reihe. Delete erzeugt Dauerlärm
   für eine Aktion, die man pro Plugin einmal im Jahr braucht.
3. **Kein Überblick** — „Plugins (7)" zählt, aber Aktiv/Inaktiv-Verteilung steht
   nirgends; bei 7+ Plugins keine Filterung, Reihenfolge = Installationsreihenfolge
   (Verzeichnisreihenfolge), nicht alphabetisch.
4. **Chevron allein ist zu leise** — nur Plugins mit Settings haben einen Chevron;
   die Funktion „karte klappt Einstellungen auf" ist nicht benannt.
5. **Description läuft über volle Kartenbreite** (~1300px Zeilenlänge) — schwer
   lesbar, alles gleich schwer.
6. **i18n brüchig** — die ganze Seite war hart-englisch (`Active`, `Delete`,
   Toasts, Confirm-Text), obwohl de-Translations existieren.

## Iteration (Nachher)

Alle Werte gemessen (`measurements-after.json`), Panelstil beibehalten
(B/W-Palette, 4/8-Ladder, Typo-Leiter 18/15/13/11, Hover nur Schatten bei Karten):

1. **Status-Pill statt Text-Badge**: Aktiv = Success-Pill mit 6px-Punkt
   (`#f0f9f2`/`#1b7a3d`, Pill 11px/18px, radius 999), Inaktiv = graue Neutral-Pill,
   Incompatible = Warning-Pill. Zustand beim Scannen zuerst erkennbar.
2. **Inaktive Karten treten zurück**: Name + Version `opacity: 0.55` — die Palette
   hat keine Grau-Text-Tokens (alles #000), Dezenz läuft daher über opacity wie bei
   `.preset-chip.is-dup`. Rahmen bleibt.
3. **Delete als Icon-Button** (Trash, 42×34): raus aus der Primärreihe, Danger-Kontur
   erst im Hover, `aria-label` + `title`, Confirm-Dialog bleibt die Sicherung.
4. **Filterchips Alle/Aktiv/Inaktiv mit Zählern** — gleiche Formalsprache wie
   `.translation-filter-btn` (shared selector, ein Quellstil). Plus Empty-State-Hinweis
   wenn ein Filter 0 trifft.
5. **Alphabetische Sortierung** (`localeCompare`, sensitivity base) — die Liste wird
   nach Name gescannt, nicht nach Installationsreihenfolge.
6. **Header mit Verteilung**: „Plugins (7) · 6 active · 1 inactive · CMS 1.2.0".
7. **Settings-Affordance benannt**: „Settings ⌄" statt Chevron allein.
8. **Description auf 720px Lesemaß** gedeckelt (gleiches Maß wie `.plugin-settings`).
9. **i18n komplett**: 22 neue Keys (en+de, Parität geprüft: 698 == 698 Keys) für
   Zähler, Filter, Status, Aktionen, Toasts, Confirm.
10. **Bugfix `.empty-state[hidden]`**: `.empty-state { display:flex }` (L5070)
    überschrieb das `hidden`-Attribut — der Filter-Empty-State war immer sichtbar.
    Fix wie bei `.plugin-settings[hidden]`.
11. **Bugfix aktiver Filter-Chip in Dark** (pre-existing, auch Übersetzungs-Matrix):
    `color: #fff` hardcoded → in Dark weiß auf weiß (primary=#fff). Jetzt
    `color: var(--color-white)` (flipped in Dark: #2a2a2a auf weißem Chip).

E17 (Settings-Fragmente) ist Teil des Umfangs und in diesem Branch enthalten:
`.pf-section h3` 13→15px Geist 500, `.pf-grid` 2-spaltig (421px Zellen, ≤600px 1),
Titel/Sub-Dedupe im Fragment, `.pf-maintenance` getrennt vom Save-Flow.

## Verifikation (gemessen)

- Light 1440: Header/Chips/Pills/Delete-Button/Hint/Description wie oben; Reihenfolge
  alphabetisch (Hello World → Slideshow); kein `translateY` auf Karten (nur Schatten).
- Dark 1440: Pills dark-variant (success-bg `#1a3b1a`/`#4ade80`), aktiver Chip lesbar
  (weiß auf #2a2a2a), alles token-getrieben.
- Mobile 390: 0 Karten-Overflows, kein horizontaler Body-Overflow, Aktionen umbrechend.
- Filter-Interaktion: „Inactive" → nur hello-world sichtbar, Chip aktiv, Empty-State
  zu; „All" → 7 sichtbar. Delete-Icon öffnet Confirm-Dialog, Abbruch ohne Wirkung.
- Fragment (E17): h3 15px Geist 500, Grid 2 Spalten (421px), pf-title im Fragment
  absent; SEO-Fragment gerendert, Save-Flow unangetastet (E6).
- `node --check` auf app.js/i18n.js clean; Übersetzungs-JSON Parität en==de (698 Keys).
- Console: nur die bekannte COOP-Warnung (http-Dev-Umgebung), keine JS-Fehler.

Evidenz-Dateien: `plugins-before.png` / `plugins-after.png` (light 1440, voll),
`plugins-expanded-before.png` / `plugins-expanded-after.png` (aufgeklappte Karte),
`plugins-dark.png` (dark 1440), `plugins-before-mobile-390.png` (mobile Vorher),
`measurements-after.json`.

## Bekannte Grenzen

- `components/plugins.js` (Marketplace-Galerie) ist toter Code — kein Route rendert
  sie (Decision 0006: kein Marketplace). Entfernen wäre ein eigener Core-Task
  (inkl. `pluginInstall`-Action + CSS-Block 1592–1900).
- E17s Snapshot-Seite (`www/plugins/*` Markup) ist im weberruss.studio-Repo; der
  Core-PR deckt nur die Core-Seite (panel/css/admin.css).