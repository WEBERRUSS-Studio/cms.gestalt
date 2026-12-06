---
name: gestalt-template
description: >-
  Author a cms.gestalt template the house way — as CMS structure, not as HTML.
  Decides page vs collection vs globals vs component, lays the blueprint (field
  types verified against FieldRegistry, including link fields), composes the
  template from site/components with component(), handles i18n and the URL
  policy, and routes behavior that is not content to a extension (Decision 0010).
  Every step is written for an LLM with no repo history: roles per phase,
  decision gates, verified facts with a freshness marker, Definition of Done,
  and learning-loop write-backs into .agents/. Use when creating or reworking a
  page template, entry template, blueprint/field set, footer/nav/header part, or
  any "how does this content become editable" question. Design values come from
  the penpot-to-gestalt skill; extension mechanics come from gestalt-extension.
---

# gestalt-template: Templates für cms.gestalt — Struktur zuerst

Ein Template ist in cms.gestalt **nicht** ein HTML-Dokument, sondern die Stelle,
an der drei Dinge zusammenkommen: **Struktur** (Seite / Collection / Globals /
Komponente), **Felder** (Blueprint, editierbar im Panel) und **Design** (gemessene
Werte aus Penpot). Der häufigste Fehler ist, bei Nummer 3 anzufangen.

Dieser Skill ist die Struktur-Seite des Workflows. Die Wert-Seite (Board →
gemessene Typografie/Geometrie → CSS → Pixel-Diff) ist
[`penpot-to-gestalt`](../penpot-to-gestalt/SKILL.md) und wird **nicht** dupliziert.
Extension-Mechanik ist [`gestalt-extension`](../gestalt-extension/SKILL.md).

> **Verifiziert gegen:** Core `eedaf77` (main, 2026-10-01) · Site-Snapshot
> `weberruss.studio@4937094`. Ein Skill ohne diese Zeile ist als potenziell alt
> zu behandeln: vor der ersten Regel, die API-Namen nennt, gegen `core/**`
> nachprüfen (siehe § Selbstiteration).

## Rollen pro Phase

| Phase | Rolle | Entscheidung, die diese Rolle trifft |
| --- | --- | --- |
| 0 Einordnen | **CMS-Architekt** | Repo-Besitz; Seite vs. Collection vs. Globals vs. Komponente |
| 1 Blueprint | **Content-Model-Designer** | Welche Felder existieren, welches Feldtyp-Vokabular, welche Links |
| 2 Template | **Frontend-Ingenieur (Design-System-Parität)** | Komponenten-Zerlegung, Scope, i18n, URL-Policy, Escaping |
| 3 Design-Werte | **Spec-Leser (Penpot)** | Welche Werte gemessen statt geschätzt werden (`penpot-to-gestalt`) |
| 4 Verifikation | **QA-Messer** | Render 1280/1440/1920/390, Panel-Editierbarkeit, Konsole, Security |
| 5 Lernschleife | **Repo-Gedächtnis-Wart** | Was kommt in `memory/`, `notes/`, `decisions/`, Skill (Decision 0011) |

## Phase 0 — Einordnen, bevor irgendetwas geschrieben wird

### 0.1 Welches Repo? (zuerst, weil es später nicht korrigierbar ist)

| Änderung | Repo |
| --- | --- |
| Templates, CSS, JS, Assets, Seiteninhalt, Design | **Site-Repo** (`<site>/www/`) |
| Panel, Core-Engine, API, generische Extensions, `.agents/`, Skills | **Core-Master** `cms.gestalt` (Branch → PR → `main`) |

Frontend niemals in `cms.gestalt`, Core niemals im Site-Snapshot
(`weberruss.studio/AGENTS.md` § Repo Split, `www/AGENTS.md`). Ein Skill, der
„ins CMS-Repo" sagt, ohne diese Frage zu stellen, hat schon verloren.

### 0.2 Welche Struktur-Form?

```
Ist der Inhalt eine einzelne Seite mit eigenem Text?
  → Page + content/<NN.slug>/_fields.yml  (Page-Blueprint)
    + site/templates/<template>.php

Ist der Inhalt wiederkehrend mit gleichem Aufbau (Case, Gedanke, Termin)?
  → Collection + content/collections/<name>/_config.yml (blueprint:)
    + entryTemplate: <template>.php für die Detailansicht
    + template: <template>.php für die Liste

Ist der Wert studio-weit genau einmal vorhanden (Kontakt, Capacity,
Legal-Zeilen, Navigation)?
  → globals-Collection (type: globals) + globals() im Template

Ist es wiederholte Struktur, kein Inhalt (Header, Footer, Meta-Zeile,
Kachel-Reihe)?
  → site/components/<name>.php + component($name, $data)

Ist es Verhalten, nicht Inhalt (Bildleiter, Live-Feeds, abgeleitete
Artefakte, neue Feldtypen)?
  → Extension — Decision 0010, Workflow gestalt-extension. Nicht im Template.
```

Mischung ist normal (die Studio-Frontpage ist Page + Globals + Components + ein
Extension). Ungewöhnlich ist nur, wenn eine Seite *alles* allein macht.

## Phase 1 — Blueprint zuerst (die Editierbarkeit ist das Feature)

### 1.1 Blueprint-Quellen und Priorität

| Quelle | gilt für | Priorität |
| --- | --- | --- |
| `content/<page>/_fields.yml` | Seite | höchste (schreibt der Panel-Editor) |
| `content/collections/<name>/_fields.yml` | Collection-Entries | höchster (Panel-Blueprint-Editor) |
| `content/collections/<name>/_config.yml` → `blueprint: fields:` | Collection | manuell, wird von `_fields.yml` überdeckt |
| Fallback | Collection | `['title', 'date', 'excerpt', 'content']` |

Page-Blueprints haben ein eigenes erlaubtes Typ-Subset und eine eigene
Permission (`page.blueprint`, Admin-only): Redakteure ändern Inhalt, nicht
Struktur (`api/pages/blueprint.php`).

### 1.2 Feldtyp-Vokabular — nur was die Registry wirklich kennt

Quelle der Wahrheit: `FieldRegistry::DEFAULT_TYPES` in
`core/entries/field-registry.php`. Extensions registrieren zusätzliche Typen über
`FieldRegistry::registerType()` / Hook `blueprint.field-type.register`.

| Typ | Default | Panel-Input | Hausverwendung |
| --- | --- | --- | --- |
| `text` | `''` | text | Titel, Label, Zeilen, Dateinamen |
| `textarea` | `''` | textarea | Lead, Body, JSON-Blöcke |
| `markdown` | `''` | textarea | Fließtext (Grenzen: § 2.4) |
| `number` | `0` | number | Lesedauer, Sortierung |
| `email` | `''` | email | Kontakt-E-Mail |
| `url` | `''` | url | **Link-Ziel** (siehe 1.3) |
| `date` / `time` | `''` | date/time | Datum, Uhrzeit |
| `checkbox` | `false` | checkbox | An/Aus ohne Design-Achse |
| `select` | `null` | select | Status, Capacity-State |
| `multiselect` | `[]` | multiselect | Mehrfachauswahl |
| `tags` | `[]` | tags | Schlagwörter |
| `file` / `image` | `''` | file | Upload-Referenz (portable Pfade: `portableUploadPaths()`) |
| `structure` | `[]` | structure | **Liste von Zeilen** — Link-Listen, Slot-Listen, Kennzahlen |
| `blocks` | `'[]'` | blocks | geordneter Mischinhalt (Text/Zitat/Bild) → `component('blocks')` |
| `section` | `null` | section | reines Panel-Gruppierungsfeld (`_legal:` etc.), kein Inhalt |

**Existieren nicht** (stammen aus einer älteren Doku, dürfen nicht verwendet
werden): `color`, `toggle`, `radio`, `gallery`, `code`, `heading`, `divider`,
`info`, `hidden`, `password`, `slug`, `layout`. Wer einen davon braucht,
registriert ihn als Extension-Feldtyp — oder nutzt `select`/`structure`.

Blueprint-Felder bekommen `label` (Panel-Sicht), `help` (Warum dieses Feld),
`required`, `default`, und bei `select` `options:`. Conditional-Logik (`if:`)
wird **nur im Panel ausgewertet**, nicht serverseitig validiert — sie ist ein
UX-Mittel, keine Sicherheitsregel.

### 1.3 Link-Feld-Regel (bindend)

Ein Link, der im Template steht, ist Content, den niemand bearbeiten kann —
dasselbe Vergehen wie eine hardcoded Überschrift, nur mit `<a>`. Also:

1. **Jeder sichtbare Link im Design ist ein Feld.** Auch Footer-Social,
   Imprint/Datenschutz, CTA-Labels, Karten-Ziele.
2. **Form folgt der Häufigkeit:**
   - ein Ziel → `url`-Feld, Label als eigenes `text`-Feld;
   - Link-Liste (Footer, Navigation, Partner) → `structure`-Feld mit Zeilen
     `{label, url}` (Panel-tauglich, erweiterbar, keine erfundenen Feldnummern
     wie `social1`, `social2`);
   - interner Link → **Slug/Referenz**, nicht URL: das Template baut die URL
     (`url()` im Core, `studio_url()` im Site-Snapshot). Eine im Feld gespeicherte
     absolute URL bricht bei jedem Deployment-Präfix.
3. **Ein Link-Feld ist nie vertrauenswürdig.** href-Policy (Schema-Allow-Liste:
   http, https, mailto, tel; alles andere → Textausgabe) an **einer** Stelle:
   Site-Exemplar `studio_href()` in `site/urls.php`, Core-Seite
   `Sanitizer::url()`. Ein Template, das Feld-Inhalt unguardet in `href`
   schreibt, ist ein Security-Fund, kein Layout-Problem.
4. **Externe Links:** Ziel + `rel`-Policy (sinnvoll `noopener`) gehören zu einem
   Muster, nicht zu jeder Stelle.
5. **Ein gelesenes Feld muss im Blueprint existieren.** Der Fall `f_legal`
   (Footer-Komponente liest `f_legal`, das contact-Blueprint hat keins → der
   Code-Fallback wird zum faktischen Content) ist die stille Variante desselben
   Fehlers. Regel: **Fallback-Text im Code ist ein Design-Wert, kein Ersatz für
   ein Feld** — und jeder Fallback muss im Audit genannt sein.

### 1.4 Content-Besitz

| Wert | Zuhause |
| --- | --- |
| Seitentitel, Lead, Body, Statements | Page-Blueprint |
| Entry-Felder (Case, Gedanke, Termin) | Collection-Blueprint |
| Studio-weit genau einmal (Kontakt, Capacity, Legal, Navigation) | globals-Collection |
| Wiederholte Struktur (Header, Footer, Kachel) | `site/components/` |
| Reine Darstellung (Farben, Abstände, Typen) | CSS-Tokens |
| Verhalten (Derivate, Feeds, neue Typen) | Extension |

## Phase 2 — Template und Komponenten

### 2.1 Anatomie

```
site/templates/<name>.php      # Seite oder entryTemplate — komponiert, formatiert nicht
site/components/<name>.php     # wiederholte Struktur (Parts)
site/css/<name>.css            # Präsentation, tokenisiert
site/js/<name>.js              # Verhalten, das kein Extension ist
```

`component()` (`core/helpers.php`, `core/template/renderer.php`):

```php
<?= component('header-studio', ['navItems' => $navItems, 'capacity' => $capacity]) ?>
```

- Datei: `SITE_COMPONENTS_DIR` = `site/components/` (Fallback `core/../site/components`).
- **Scope-Regel:** die Renderer-Scope trägt Seite/Site/Locale — **keine
  Template-Lokale**. Was eine Komponente braucht, kommt ausdrücklich in `$data`.
  (Der umgekehrte Fall — eine Komponente, die "irgendwie" auf `$stats` zugreift —
  ist der Grund, warum Parts nicht standalone lauffähig sind; wenn ein Part
  standalone laufen soll, braucht er `isset`-Guard + Doku, siehe `footer-studio.php`.)
- `$name` wird `basename()`-bereinigt; kein Pfad, kein `..`.

### 2.2 Globals lesen, mit Design-Fallback

```php
$foot = static fn (string $key, string $default): string
    => (string) (\gestalt\globals('contact', $key) ?: $default);
```

`globals($collection, $field, $default)` wirft nie (fehlende Collection,
fehlendes Feld, Fehler → `$default`), funktioniert nur für
`type: globals`-Collections (`isGlobals()`, `ensureSingleton()`). Der Fallback
ist der **gemessene Design-Wert aus dem Board**, nicht ein Platzhalter.

### 2.3 Sprache

Übersetzung ist Content, kein Template-Text. `__('key', $params, $locale)` /
`_e()` (`core/helpers.php`), Dateien `site/translations/<locale>.json`
(`de.json`, `en.json`). Hausmuster für gemischte Content-/Label-Werte: ein
`t()`-Reader mit Fallback auf den englischen Content-Wert, damit ein fehlender
Übersetzungs-Key die Seite nicht leer macht. Locale-Routing: Decision 0004
(`/<locale>/…`, Default-Sprache ohne Präfix).

### 2.4 Escaping und `Str::markdown`

- **Alles aus Content escapen** (`e()`, im Site-Repo das zentrale `studio_se()`,
  das zusätzlich `Str::markdown` anwendet). Nie Content naked in Markup.
- `Str::markdown` kann: `#`–`######`, `---|***|___` → `<hr>`, `- ` → `<li>`,
  inline `** __ * _ ~~ \`code\` ![]() []()`. Es kann **nicht**: Blockquote,
  Tabellen, verschachtelte Listen, Code-Blöcke. Was das Board an Zitaten/Tabellen
  zeigt, ist ein `blocks`-Feld (oder ein eigenes Component), kein Markdown-Workaround.
- `Str::markdown` feuert den Hook `content.markdown` (`HookNames::CONTENT_MARKDOWN`) —
  der Einhängepunkt für Extensions, die Feld-HTML nachbearbeiten (Bild-Derivate).
  Ein Template, das dafür Helper definiert, verstößt gegen Decision 0010.

### 2.5 URL-Policy (nie beide Systeme in einem Repo)

| Repo | Asset-/Seiten-URL |
| --- | --- |
| Core / generische Projekte | `url('path')`, `asset('path')` (BASE_URL-präfixiert) |
| Site-Snapshot (weberruss.studio) | `studio_url()`, `studio_asset()` — **relativ**, Decision 0005 (root-relativ bricht am Prod-Proxy: Pfad wird doppelt gesetzt) |

Live-Endpunkte, die ein Template in JS weitergibt, immer über die URL-Funktion
des jeweiligen Repos ausgeben — nie als Root-Pfad-Literal.

### 2.6 Wenn das Template Verhalten braucht → Extension

Bildleiter/`<picture>`, Live-Kacheln, abgeleitete Artefakte, neue Feldtypen,
OEmbed: **Template schreibt nur die einfache Absicht** (`<img class="cover">`),
das Extension liefert das Ergebnis über Hooks + Config (Decision 0010, Fünf Gesetze,
Workflow `gestalt-extension`). Ein Template mit Extension-spezifischem Helper ist ein
Design-Fehler des Extensions.

### 2.7 Zahlenwerte: Ladder vor Literal, optische Korrektur einzeln

Kurzfassung (Ausführlichkeit + Belegpflicht: `penpot-to-gestalt`
§ Spacing-Ladder):

1. Token → 2. Ladder `4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 …` → 3. benannte
   Variable → 4. Literal mit Messwert-Kommentar. Jede Abweichung vom gemessenen
   Board-Wert auf einen Ladder-Wert wird im Audit **benannt**.
2. **Negative Margins im Board sind optische Korrekturen, keine Abstände.** Sie
   werden einzeln umgesetzt (Icon-Bleed, Glyph-Vorschub, Outline-Ausgleich),
   nie in die `gap`-/Padding-Kette eingepasst. Ein wiederkehrendes Muster wird
   zur Variablen (`--optical-icon-bleed: -4px`), ein Einzel fall darf hart
   kodiert bleiben — Variable bleibt die erste Wahl.

## Phase 3 — Design-Werte (nicht hier, sondern gemessen)

Penpot ist SOT. Werte werden **gemessen**, nicht geschätzt; Kalibrierung,
Zeilenzahl-Ketten, letter-spacing-Binary-Search, Diff ≥ 97 bzw.
Geometrie-Beweis, Fluid-full-width-Regel und Messung bei 1280/1440/1920 sind in
[`penpot-to-gestalt`](../penpot-to-gestalt/SKILL.md) kanoniert. Was dieser Skill
davon verlangt: **bevor** ein Zahlenwert in CSS oder in einen Fallback schreibt,
steht er mit Beleg (Board, Form, x/y/h) im Audit.

## Phase 4 — Verifikation (Iron Loop, Prime Directive 3)

- [ ] Render bei **1280 / 1440 / 1920 / 390**; jede Section wächst mit, kein
      horizontaler Overflow bei 390.
- [ ] **Panel-Editierbarkeits-Nachweis:** Seite im Panel öffnen, **jedes neue
      Feld einmal ändern**, Render beobachten. Ein Feld, das nicht wirkt, ist
      kein Feld. (Diese Prüfung fehlt in der alten DoD — sie ist der eigentliche
      CMS-Nutzen.)
- [ ] Kein harter Content im Markup: jeder Text kommt aus Feld, Globals,
      Übersetzung oder benannter Variable mit gemessenem Fallback.
- [ ] Jeder Fallback ist im Audit gelistet (inkl. fehlender Felder wie `f_legal`).
- [ ] Konsole clean (bekannter COOP-Hinweis der dev-URL ausgenommen).
- [ ] Security: Escaping, href-Policy, keine Root-URLs, Blueprint-Permission
      beachtet, keine Pfad-Literale aus Content.
- [ ] Regression: jede geteilte Komponente, die angefasst wurde, erneut rendern
      und Diff prüfen (Header/Footer der Frontpage sind geteilt).
- [ ] Design-Parität nach `penpot-to-gestalt` (Diff ≥ 97 oder Geometrie-Beweis).

## Phase 5 — Lernschleife (Decision 0011, kein Ergebnis im Chat)

| Erkenntnis aus diesem Task | Schicht |
| --- | --- |
| gemessene Werte, Vorfälle, Umgebung | `docs/audits/` (Site) bzw. `.agents/memory/` (Core) |
| offene Fäden, Plan | `.agents/notes/` |
| bindende Regel (z. B. „Link-Feld-Regel", „gelesenes Feld muss im Blueprint sein") | `.agents/decisions/NNNN-….md` + `.agents/rules/` |
| Workflow, den du zum zweiten Mal fährst | **dieser Skill** (erweitern, nicht forken) |
| Tripwire für eine Regel, die nicht verletzt werden darf | Test (`tests/…`), der die Verletzung hörbar macht |

## Selbstiteration (dieser Skill ist ein Produktteil)

1. **Regel bewiesen falsch oder API umbenannt?** Skill im **selben Commit** wie
   die Arbeit korrigieren (Zero-Debt). Ein Skill, der auf tote APIs verweist, ist
   ein Bug — Behandlung wie einen.
2. **Drift-Marker aktualisieren:** die Zeile „Verifiziert gegen" bekommt den
   Core-Sha/das Datum der letzten Nachprüfung. Ohne Marker: vor Verwendung
   nachprüfen (`core/entries/field-registry.php`, `core/helpers.php`,
   `core/template/renderer.php`, `core/router.php`).
3. **Neue Regel ≠ Chat-Einwand.** Eine Regel, die in der Review fällt, wird in
   § Regeln oder § Anti-Pattern geschrieben, sonst verpufft sie (Decision 0011 §4).
4. **Nicht duplizieren.** Design-Wert-Regeln bleiben in `penpot-to-gestalt`,
   Extension-Mechanik in `gestalt-extension`. Querverweis statt Kopie — Kopien altern
   asynchron (genau der Mechanismus des dokumentierten Drifts,
   `.agents/audits/2026-10-01-skill-drift-penpot-to-gestalt.md`).

## Anti-Pattern (aus dem Audit 2026-10-01, alle real beobachtet)

- `snippet()` / `site/snippets/` — existiert nicht mehr (E19/E25 → `component()`).
- Feldtypen aus älterer Doku (`color`, `toggle`, `radio`, `gallery`, `code`,
  `heading`, `divider`, `info`, `hidden`, `password`, `slug`, `layout`).
- Footer-Links als `text`-Feld mit Komma-Liste („Instagram, Github, LinkedIn") —
  drei Links, null editierbare Ziele.
- Code-Fallback für ein Feld, das im Blueprint fehlt (`f_legal`).
- Root-relative URLs im Site-Snapshot (Decision 0005 verbietet sie).
- Absolute URLs in Link-Feldern statt Slug-Referenzen.
- Template-Helper für Extension-Verhalten (Decision 0010, Gesetz 1).
- Zitate/Tabellen durch `Str::markdown` erzwingen wollen.
- Eine Frontpage als ein einziges Template ohne Parts.
- Einen Board-`margin-left: -4px` als Abstand lesen (es ist eine optische
  Korrektur) oder zehn gleiche Abstände als zehn Literale schreiben.

## Definition of Done

- [ ] Rolle pro Phase benannt; Nutzen in einem Satz.
- [ ] Repo-Besitz entschieden (Phase 0.1), Struktur-Form entschieden (Phase 0.2) —
      beide begründet, nicht implizit.
- [ ] Blueprint vorhanden und **vollständig**: jedes vom Template gelesene Feld
      existiert; Feldtypen nur aus der verifizierten Vokabular-Tabelle.
- [ ] Jeder sichtbare Link ist ein Feld (1.3), href-geguardet, intern als Slug.
- [ ] Studio-weite Werte in globals-Collection, wiederholte Struktur in
      `site/components/`, Verhalten als Extension (kein Template-Helper).
- [ ] Content vollständig feld-/variablengetrieben; jeder Fallback = gemessener
      Design-Wert und im Audit genannt.
- [ ] i18n: Labels über `__()`, Content-Fallback englisch.
- [ ] Zahlenwerte nach Ladder-Regel (Token → Ladder → Variable → Literal mit
      Beleg); optische Korrekturen einzeln und im Audit gelistet.
- [ ] Verifikation Phase 4 vollständig, **inkl. Panel-Editierbarkeit**.
- [ ] Design-Parität nach `penpot-to-gestalt` (Diff ≥ 97 oder Geometrie-Beweis).
- [ ] Audit-Doku geschrieben (benannte Abweichungen), `tasks.md` aktualisiert.
- [ ] Lernschleife bedient: memory/notes/decision/Skill-Erweiterung, wo fällig.
- [ ] Ein Task = ein Branch = ein PR = ein Merge; sha in `tasks.md`.

## Referenzen (Links statt Kopien)

- Workflow Design-Werte: `.agents/skills/penpot-to-gestalt/SKILL.md`
- Workflow Extensions: `.agents/skills/gestalt-extension/SKILL.md`
- Bindendes Gesetz Template-Code-frei: `.agents/decisions/0010-plugins-template-code-free.md`
- Lernschleife/Skills als Verteilungseinheit: `.agents/decisions/0011-agentic-cms-learning-loop.md`
- Blueprints (Core-Doku): `.agents/features/blueprints.md`
- Prime Directive: `.agents/rules/00-prime-directive.md` · PHP: `.agents/rules/php.md` · Security: `.agents/rules/security.md`
- Drift-Nachweis dieses Skills: `.agents/audits/2026-10-01-skill-drift-penpot-to-gestalt.md`
- Code-Wahrheit: `core/entries/field-registry.php`, `modules/content/src/entries/blueprint.php`,
  `modules/content/src/pages/page.php`, `core/template/renderer.php`, `core/helpers.php`,
  `core/utils/str.php`, `api/pages/blueprint.php`
