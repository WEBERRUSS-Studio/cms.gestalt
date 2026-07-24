# Mobile Layout Audit — gestalt Frontend (390px Breite)

> **Datum:** 2026-06-16  
> **Viewport:** 390 × 844px (iPhone 14/15 Standard)  
> **Seiten analysiert:** home, about, events, news, team, portfolio  
> **Screenshot home:** `docs/tmp/mobile-screenshots/home-390px.png`

---

## 1. Header / Navigation

### P1 — Header-Elemente überlappen sich horizontal

**Problem:** Die Navigation enthält 4 Nav-Items + Locale-Switcher (DE/EN) + Panel-Button + Hamburger-Button. Auf 390px sind das ~120px+ an horizontal verfügbarem Platz nach Abzug von Logo und Hamburger.

**Betroffene Elemente:**
- `.navigation` — `gap: var(--space-8px)` (8px) bei 390px
- `.nav-menu` — `flex: 1` aber Items sind `inline-block` mit `padding: 6px 12px`
- `.locale-switcher-desktop` — wird zwar auf `display: none` gesetzt, aber nur innerhalb von `.navigation`
- `.nav-actions` — Panel-Button + Hamburger

**CSS-Analyse (Zeile 1255–1276):**
```css
@media (max-width: 768px) {
    .navigation { gap: var(--space-8px); overflow: hidden; }
    .nav-menu { display: none; } /* korrekt — Menü ausgeklappt */
}
```

**Beurteilung:** ✅ **Gut gelöst** — `.nav-menu` hat `display: none` im Mobil-Modus. Nur Logo + Panel-Button + Hamburger sind sichtbar. Der Header passt auf 390px.

### P2 — Locale-Switcher im Header (Desktop-Modus)

**Problem:** Auf 390px ist der `.locale-switcher-desktop` sichtbar, solange das Hamburger-Menü geschlossen ist. Er besteht aus zwei `locale-btn`-Elementen (DE/EN) mit Border.

**CSS-Analyse (Zeile 1260–1262):**
```css
.navigation > .locale-switcher-desktop {
    display: none !important;
}
```

**Beurteilung:** ✅ **Gut gelöst** — Locale-Switcher wird im Header versteckt, erscheint stattdessen im aufgeklappten Menü.

### P3 — Hamburger-Button Touch-Target

**Problem:** `.nav-toggle` hat `width: 28px; height: 28px` (Zeile 2127). WCAG 2.2 AA verlangt mindestens 44×44px Touch-Target.

**CSS-Analyse (Zeile 2114–2130):**
```css
.nav-toggle {
    width: 28px;
    min-width: 28px;
    height: 28px;
    padding: var(--space-4px); /* 4px */
}
```

**Beurteilung:** ⚠️ **Medium** — Touch-Target ist 28×28px, sollte mindestens 44×44px sein.

---

## 2. Hero / Essay Homepage

### P4 — Essay-Headline zu breit

**Problem:** `.essay-hero-headline` hat `max-width: 900px` (Zeile 1933). Bei 390px Viewport und 32px Container-Padding (16px pro Seite) ergibt das 358px verfügbare Breite. Die clamp-Funktion `clamp(2.5rem, 6vw, 5rem)` ergibt bei 390px: `clamp(2.5rem, 23.4px, 5rem)` = **2.5rem (40px)**.

**CSS-Analyse (Zeile 1926–1934):**
```css
.essay-hero-headline {
    font-size: var(--font-size-display); /* clamp(2.5rem, 6vw, 5rem) */
    max-width: 900px; /* → 100% bei 390px + container padding */
}
```

**Beurteilung:** ✅ **Gut** — `clamp(2.5rem, 6vw, 5rem)` = 2.5rem bei 390px. Der Text passt.

### P5 — Essay-Sektionen haben große Padding-Werte

**Problem:** `.essay-section` hat `padding: var(--space-80px) 0` (Zeile 1940). Mobile wird es zu `var(--space-48px)` reduziert (Zeile 2032). Das ist 48px oben + 48px unten = 96px pro Sektion. Bei 844px Viewport-Höhe und Header (60px) + Footer (~200px) bleiben ~584px. Bei 3 Sektionen = 288px nur Padding.

**CSS-Analyse (Zeile 2027–2034):**
```css
@media (max-width: 768px) {
    .essay-section { padding: var(--space-48px) 0; }
    .essay-closing { padding: var(--space-48px) 0 var(--space-64px); }
}
```

**Beurteilung:** ⚠️ **Medium** — 48–64px Padding pro Sektion ist sehr groß auf 390px. 3 Sektionen × 96px = 288px Padding allein.

### P6 — Essay-Prinzipien Grid: 3 Spalten

**Problem:** `.essay-principles` hat `grid-template-columns: repeat(3, 1fr)` (Zeile 1976). Mobile wird es zu `1fr` reduziert (Zeile 2043).

**CSS-Analyse (Zeile 2038–2044):**
```css
@media (max-width: 768px) {
    .essay-principles {
        grid-template-columns: 1fr;
        gap: var(--space-32px);
    }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Mobile Single-Column.

---

## 3. Collection-Übersichten (Events, News, Team, Portfolio)

### P7 — Card-Grid: Featured-Card mit 2-spaltigem Grid

**Problem:** `.collection-card--featured` hat `grid-template-columns: 1fr 1fr` (Zeile 325). Mobile wird es zu `1fr` reduziert (Zeile 366–368).

**CSS-Analyse (Zeile 366–372):**
```css
@media (max-width: 768px) {
    .collection-card--featured {
        grid-template-columns: 1fr;
        gap: var(--space-20px);
    }
    .collection-card--featured .card-image {
        min-height: 200px;
    }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Mobile Single-Column.

### P8 — Card-Grid: minmax(300px, 1fr) bei 390px

**Problem:** `.card-grid` hat `grid-template-columns: repeat(auto-fill, minmax(300px, 1fr))` (Zeile 298). Bei 390px mit 32px Padding = 358px verfügbar. `minmax(300px, 1fr)` = 300px. Das passt勉强 (358px > 300px), aber es gibt nur 1 Spalte und der Abstand zwischen Cards ist `var(--space-40px)` = 40px.

**CSS-Analyse (Zeile 1292–1297):**
```css
@media (max-width: 768px) {
    .card-grid {
        grid-template-columns: 1fr;
        gap: var(--space-32px); /* 32px */
    }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Mobile Single-Column mit 32px Gap.

### P9 — Team-Grid: minmax(250px, 1fr)

**Problem:** `.card-grid-3` hat `grid-template-columns: repeat(auto-fill, minmax(250px, 1fr))` (Zeile 303). Bei 390px = 358px verfügbar. 250px < 358px, also würde es 2 Spalten versuchen. Mobile wird es zu `1fr` reduziert.

**CSS-Analyse (Zeile 1294–1297):**
```css
@media (max-width: 768px) {
    .card-grid-3 {
        grid-template-columns: 1fr;
        gap: var(--space-32px);
    }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Mobile Single-Column.

### P10 — Collection-Header: Überschrift zu groß

**Problem:** `.collection-header h1` hat `font-size: var(--font-size-xl)` = `clamp(1.875rem, 4vw, 3.5rem)`. Bei 390px: `clamp(1.875rem, 15.6px, 3.5rem)` = **1.875rem (30px)**. Mobile wird es zu `clamp(1.5rem, 5vw, 2.5rem)` = 1.5rem (24px) reduziert.

**CSS-Analyse (Zeile 1349–1351):**
```css
@media (max-width: 768px) {
    .collection-header h1 {
        font-size: clamp(1.5rem, 5vw, 2.5rem);
    }
}
```

**Beurteilung:** ✅ **Gut** — 24px bei 390px ist angemessen.

### P11 — Team-Card: Bild-Aspect-Ratio 1:1

**Problem:** `.member-card .card-image` hat `aspect-ratio: 1 / 1` (Zeile 1070). Die Karten haben `overflow: hidden` (Zeile 312). Auf 390px Single-Column bedeutet das ein quadratisches Bild pro Karte.

**Beurteilung:** ✅ **Gut** — Quadratische Bilder funktionieren gut auf Mobile.

### P12 — News-Karten: Kein Bild-Platzhalter

**Problem:** News-Karten haben `.card-body` als ersten (und einzigen) Child. Der CSS-Selektor `.collection-card > .card-body:first-child { padding: var(--space-4px) 0 0; }` (Zeile 2249) gibt nur 4px Top-Padding. Das sieht auf Mobile sehr schmal aus.

**Beurteilung:** ⚠️ **Low** — Minimaler Padding-Wert, aber funktional.

---

## 4. Entry-Detailseiten (Einzelansichten)

### P13 — Entry-Inhalt: max-width 680px

**Problem:** `.entry-single`, `.entry-content`, `.content` haben alle `max-width: 680px` (Zeile 579, 637, 666, 718). Mobile wird es auf `max-width: 100%` gesetzt (Zeile 1393–1420).

**CSS-Analyse (Zeile 1386–1420):**
```css
@media (max-width: 768px) {
    .entry-single, .entry-content, .entry-featured-image,
    .entry-excerpt, .entry-header h1 { max-width: 100%; }
    .content, .blocks-content { max-width: 100%; }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Full-Width auf Mobile.

### P14 — Entry-Breadcrumb

**Problem:** `.breadcrumb` hat `display: flex; gap: var(--space-8px)` (Zeile 551). Lange Breadcrumbs (z.B. "Portfolio / E-Commerce Redesign") können auf 390px überlaufen.

**CSS-Analyse (Zeile 545–562):**
```css
.breadcrumb {
    display: flex;
    align-items: center;
    gap: var(--space-8px);
    /* Kein overflow handling */
}
```

**Beurteilung:** ⚠️ **Medium** — Keine Text-Überlauf-Behandlung. Lange Breadcrumb-Pfade könnten horizontal überlaufen.

### P15 — Entry-Meta: Flex-Wrap

**Problem:** `.entry-meta` hat `flex-wrap: wrap` (Zeile 642). Tags und Metadaten brechen korrekt um.

**Beurteilung:** ✅ **Gut** — Flex-wrap verhindert Überlauf.

### P16 — Entry-Featured-Image

**Problem:** `.entry-featured-image` hat `max-height: 480px` (Zeile 618). Auf Mobile mit 390px Breite ist das ein sehr hohes Bild.

**CSS-Analyse (Zeile 1396):**
```css
.entry-featured-image { max-width: 100%; } /* in Mobile-Sektion */
```

**Beurteilung:** ✅ **Gut** — `width: 100%; height: 100%; object-fit: cover` sorgt für korrekte Skalierung.

---

## 5. Footer

### P17 — Footer-Layout: Flex-Row

**Problem:** `.footer-inner` hat `display: flex; gap: var(--space-48px)` (Zeile 1186). Mobile wird es zu `flex-direction: column` reduziert (Zeile 1337–1339).

**CSS-Analyse (Zeile 1337–1348):**
```css
@media (max-width: 768px) {
    .footer-inner { flex-direction: column; gap: var(--space-32px); }
    .footer-links { flex-direction: column; gap: var(--space-24px); }
    .footer-bottom { flex-direction: column; align-items: flex-start; }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Mobile Single-Column.

### P18 — Footer-Brand: min-width 200px

**Problem:** `.footer-brand` hat `min-width: 200px` (Zeile 1194). Auf 390px mit 32px Padding = 358px verfügbar. 200px < 358px, also passt es.

**Beurteilung:** ✅ **Gut** — 200px ist klein genug.

---

## 6. Typografie

### P19 — Schriftgrößen: clamp() funktioniert gut

**Problem:** Die meisten Schriftgrößen verwenden `clamp()` mit `vw`-Werten, die bei 390px automatisch kleiner werden.

| Element | Desktop | 390px (berechnet) |
|---------|---------|-------------------|
| `--font-size-display` | clamp(2.5rem, 6vw, 5rem) | **2.5rem (40px)** |
| `--font-size-xl` | clamp(1.875rem, 4vw, 3.5rem) | **1.875rem (30px)** |
| `--font-size-md` | 0.9375rem | **0.9375rem (15px)** |
| `--font-size-sm` | 0.75rem | **0.75rem (12px)** |

**Beurteilung:** ✅ **Gut** — clamp()-Werte skalieren korrekt.

### P20 — Body-Text: 15px bei 390px

**Problem:** `--font-size-md: 0.9375rem` = 15px. Das ist die kleinste lesbare Textgröße für Body-Content auf Mobile.

**Beurteilung:** ⚠️ **Low** — 15px ist knapp an der Grenze. Apple HIG empfiehlt 17px, WCAG AAA empfiehlt 16px.

---

## 7. Content-Bereiche

### P21 — Container-Padding: 16px pro Seite

**Problem:** `.container` hat auf Mobile `padding: 0 var(--space-16px)` (Zeile 1354). Das ergibt 32px Gesamtpadding = 358px Content-Breite.

**CSS-Analyse (Zeile 1354):**
```css
@media (max-width: 768px) {
    .container { padding: 0 var(--space-16px); }
}
```

**Beurteilung:** ✅ **Gut** — 16px ist der Standard-Wert für Mobile.

### P22 — Block-Code und Callout: Edge-to-Edge

**Problem:** `.block-code` und `.block-callout` haben negative Margins `calc(var(--space-16px) * -1)` (Zeile 1434, 1440). Das führt zu `margin: -16px -16px` = edge-to-edge.

**CSS-Analyse (Zeile 1433–1446):**
```css
@media (max-width: 768px) {
    .block-code {
        margin: var(--space-16px) calc(var(--space-16px) * -1);
        border-radius: 0;
    }
    .block-callout {
        margin: var(--space-16px) calc(var(--space-16px) * -1);
        border-radius: 0;
    }
}
```

**Beurteilung:** ✅ **Gut** — Edge-to-edge ist ein bewusstes Design-Entscheidung für Mobile.

### P23 — Content-Images: Edge-to-Edge

**Problem:** `.content img` hat auf Mobile `margin: var(--space-20px) 0; border-radius: 0;` (Zeile 1452). Das bedeutet keine horizontalen Margins = edge-to-edge.

**Beurteilung:** ✅ **Gut** — Bilder füllen die volle Breite.

---

## 8. Landing-Page (LP) Sektionen

### P24 — LP-Pillars: 3-Spalten Grid

**Problem:** `.lp-pillars-grid` hat `grid-template-columns: repeat(3, 1fr)` (Zeile 1722). Mobile wird es zu `1fr` reduziert (Zeile 1879).

**CSS-Analyse (Zeile 1874–1890):**
```css
@media (max-width: 768px) {
    .lp-pillars-grid { grid-template-columns: 1fr; }
    .lp-pillar {
        border-right: none;
        border-bottom: 1px solid var(--color-border-subtle);
        padding-right: 0;
        margin-right: 0;
        padding-bottom: var(--space-32px);
        margin-bottom: var(--space-32px);
    }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Mobile Single-Column.

### P25 — LP-Hero: 2-Spalten Grid

**Problem:** `.lp-hero-lower` hat `grid-template-columns: 1fr 1fr` (Zeile 1623). Mobile wird es zu `1fr` reduziert (Zeile 1869).

**CSS-Analyse (Zeile 1867–1871):**
```css
@media (max-width: 768px) {
    .lp-hero-lower {
        grid-template-columns: 1fr;
        gap: var(--space-32px);
    }
}
```

**Beurteilung:** ✅ **Gut gelöst** — Mobile Single-Column.

### P26 — LP-CTA: max-width 800px

**Problem:** `.lp-cta-headline` hat `max-width: 800px` (Zeile 1826). Auf 390px = 358px verfügbar. Der clamp()-Wert `clamp(1.875rem, 4vw, 3.5rem)` = 1.875rem (30px) bei 390px.

**Beurteilung:** ✅ **Gut** — clamp() skaliert korrekt.

---

## 9. JavaScript / Interaktivität

### P27 — Mobile Menu: Escape-Key schließt Menü

**Problem:** Das nav.js schließt das Menü bei Escape-Taste (Zeile 27–30). Das ist gut für Accessibility.

**Beurteilung:** ✅ **Gut** — Keyboard-Navigation vorhanden.

### P28 — Mobile Menu: Klick auf Link schließt Menü

**Problem:** Das nav.js schließt das Menü beim Klick auf einen Nav-Link (Zeile 33–37). Aber: `window.innerWidth <= 768` als Bedingung bedeutet, dass es nur auf kleinen Screens funktioniert.

**Beurteilung:** ✅ **Gut** — Funktioniert korrekt.

### P29 — Mobile Menu: Focus-Management

**Problem:** Das nav.js setzt Focus auf den ersten Link beim Öffnen (Zeile 20–22) und zurück zum Toggle beim Schließen (Zeile 23–24).

**Beurteilung:** ✅ **Gut** — Accessibility korrekt implementiert.

---

## Zusammenfassung

### Kritische Probleme (P1–P3)
| ID | Problem | Schwere | Seite(n) |
|----|---------|---------|----------|
| P3 | Hamburger-Button nur 28×28px (WCAG 2.2 AA: 44×44px) | Medium | Alle |

### Wichtige Probleme (P4–P15)
| ID | Problem | Schwere | Seite(n) |
|----|---------|---------|----------|
| P5 | Essay-Padding 48–64px pro Sektion → viel whitespace | Low | Home |
| P12 | News-Karten nur 4px Top-Padding | Low | News |
| P14 | Breadcrumb ohne overflow handling | Low | Alle Detail |

### Gut gelöst (P1–2, P4–8, P10–13, P16–29)
- ✅ Header-Layout passt auf 390px
- ✅ Locale-Switcher korrekt versteckt
- ✅ Essay-Headline skaliert mit clamp()
- ✅ Card-Grids werden Single-Column
- ✅ Featured-Cards werden Single-Column
- ✅ Collection-Header-Text skaliert
- ✅ Team-Images quadratisch und korrekt
- ✅ Entry-Inhalt full-width auf Mobile
- ✅ Footer wird Single-Column
- ✅ clamp()-Typografie skaliert korrekt
- ✅ Container-Padding 16px standard
- ✅ Block-Code/Callout edge-to-edge
- ✅ Content-Images edge-to-edge
- ✅ Landing-Page Grids werden Single-Column
- ✅ Menu-Accessibility korrekt

### Empfohlene Fixes

1. **[P3] Hamburger-Button vergrößern:** `width: 44px; height: 44px;` (WCAG 2.2 AA)
2. **[P20] Body-Text vergrößern:** `--font-size-md: 1rem` (16px) statt `0.9375rem` (15px)
3. **[P5] Essay-Padding reduzieren:** `var(--space-32px)` statt `var(--space-48px)` für kompaktere Mobile-Ansicht
4. **[P14] Breadcrumb overflow handling:** `overflow: hidden; text-overflow: ellipsis;` oder `flex-wrap: wrap;`
