# Designer Guide

For designers who define what a site looks like and what can be edited. You do
not need to know PHP, but you do decide the two things a CMS is made of: the
values a screen uses, and the fields an editor gets.

Current as of main `59ea1bfb`, 2026-12-09. The workflow rules quoted here are
the project's own: `.agents/rules/css.md` and Decision
[0012](../.agents/decisions/0012-spacing-ladder-variables-and-optical-corrections.md);
the design-to-code procedure is the skill
[`.agents/skills/design-to-cms-gestalt/SKILL.md`](../.agents/skills/design-to-cms-gestalt/SKILL.md),
and the structure decisions are the skill
[`.agents/skills/cms-gestalt-template/SKILL.md`](../.agents/skills/cms-gestalt-template/SKILL.md).

## Design in Penpot

Penpot is the source of truth for design. A board is not a picture of the
future page; it is the specification the implementation is measured against.
Values are **read from the board**, never estimated from memory or rounded to
what seems tidy — if the board says 26 px, the question is whether the board
should say 24 px, not whether 26 will pass.

## Spacing and sizing

Spacing, margins, padding and radii follow the ladder defined by Decision 0012:

`4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 …`

Two rules come with it:

1. **Values are tokens, not literals.** In the board use the token; in the code
   the token becomes a named variable. A raw number in CSS that duplicates a
   ladder step is a maintenance bug the audit tools flag.
2. **An optical correction is named, not smuggled in.** Centering an icon in a
   circle may need 7 px. That is allowed, but it is recorded as a measured
   optical correction — an off-ladder value that is *explained*. Snapping a
   measured board value to a ladder step and calling it a match is the failure
   mode the rule exists to prevent.

## Design tokens

Colors, typography, spacing, radii and shadows live as tokens in the Penpot
token catalog. A screen that hardcodes `#3B82F6` cannot be re-themed, and the
implementation mirrors the tokens it finds. If a token is missing, that is a
design decision to add, not a value to invent per screen.

Note on line-height: the token catalog carries it as documentation, but the
current Penpot plugin API has no property to bind it to a shape, so line-height
is applied in CSS. This is a known limitation, not an oversight.

## From board to code, and how it is checked

1. Design the board with tokens.
2. The board is extracted (`design-to-cms-gestalt` skill) into a normalized export:
   geometry, fills, strokes, radii, shadows, layout, typography.
3. The implementation is built from the measured values — plus the CMS side,
   because a page is content first: fields, blueprint, template.
4. The result is verified by rendering the code and pixel-diffing it against
   the board export. The project's bar is a **score of 97 or above**, or a
   geometry proof of the specific measurements when a pixel diff cannot be
   fair (text rendering, sub-pixel edges). Below that, the work is not done.

What this buys you: a "close enough" implementation stops being possible. If
the diff is red, the diff heatmap says where, and the exact value is measurable
on both sides.

## Blueprints: what an editor can enter

A collection's blueprint is `content/collections/<name>/_config.yml`. It defines
the fields, their labels, defaults and validation. A designer decides this form
as deliberately as the layout, because the form is what makes the design
refillable by someone else.

The field-type registry is Core mechanics
(`core/entries/field-registry.php`); the bundled types ship with the content
module and register themselves into it
(`modules/content/src/entries/field-types.php`):

`text` · `textarea` · `number` · `email` · `url` · `date` · `datetime` · `time` ·
`checkbox` · `select` · `multiselect` · `tags` · `file` · `image` · `tel` ·
`structure` · `markdown` · `blocks` · `section`

- `structure` holds nested, repeatable groups — the answer to "a card has a
  title, an image and three of these".
- `section` groups fields in the editor without making them a separate model.
- `blocks` is for ordered mixed content blocks.
- A new field *type* is not a design change but a development change: it is
  registered through the field-type registry, and the panel gains a control for
  it. Ask for it; do not work around it with a text field holding JSON.

### Reusing fields: field groups

A set of fields used by more than one blueprint lives once in
`site/fields/<group>.yml`, and every blueprint that wants it names it in a
top-level `extends:` key (a sibling of `fields:`):

```yaml
# content/collections/news/_config.yml
extends: [seo, author]
fields:
  body:
    type: markdown
```

Inline definitions win over group fields of the same name, so a blueprint can
adjust one field of a group without forking it. The shipped install carries
three example groups — `seo`, `author`, `social` — as editable starting
points, not contracts: rename them, rewrite them, delete them. An activated
extension package may also declare its own groups (`field_groups` in its
manifest, same YAML shape); a package can add a group but never override one
that lives in the project's `site/fields/`.

The default design's head reads the `seo` group on every rendered page:
`seo_title` rides the `<title>` (and `og:title`), `seo_description` the meta
description (and `og:description`), `seo_image` the `og:image`/`twitter:image`
— unset fields fall back to the page's own title and the site description.
The `author`/`social` groups are yours to read (DES-08 wired the SEO trio;
the rest stays operator surface).

### When a field only sometimes applies

A field can carry an `if:` condition; the panel then shows it only when the
condition holds, and the server refuses values for hidden fields on save —
hiding a field genuinely removes it from the entry, which is why conditions
are written against the other fields' values:

```yaml
fields:
  show_author:
    type: checkbox
    label: Show author
  author_name:
    type: text
    label: Author name
    if:
      show_author: true
```

Comparisons are type-aware (`===`, `!==`, `>`, `<`, `>=`, `<=`, `in`,
`not_in`), clauses combine with `and:` / `or:` and invert with `not:`.

### When a translation borrows, and when it must not

A locale variant of an entry (`news.de.md` next to `news.md`) shows the base
file's value for any field it does not carry — the fallback keeps a partly
translated page readable. For a field whose default-language text must never
masquerade as the translated one (a locale-specific phone number, an
address, a legal notice), the blueprint opts that field out:

```yaml
fields:
  phone:
    type: text
    fallback: false
```

The opt-out is render-time only: the editor always shows what the file
itself contains, so an empty field stays visibly empty there — that is
what tells the editor the field still needs translating.

## Page, collection, or globals

Decide this before drawing, because it decides who can edit what later:

| It is… | Then |
| --- | --- |
| one fixed screen (home, contact) | a **page** with its own template |
| many items sharing a form (news, events, references) | a **collection** with a blueprint and an entry template |
| site-wide values (footer, contact data) | **globals** |
| a repeated part inside several screens (card, teaser, nav item) | a **component** — the shipped starter design provides them in its `default-design` package; an override goes in `site/components/`, rendered with `component()` |

The board should show the state an editor can reach. A screen whose text is
outlined, or a card drawn four times instead of once as a component, is a board
that will produce a site nobody can update.