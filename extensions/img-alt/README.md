# Image Alt Text (img-alt)

Reference extension of the three-pillar architecture (decision 0031): one
documented hook, config-driven behaviour, no domain, no data model, no route,
no template code. It fills the empty `alt=""` of every `<img>` tag in rendered
content with alt text derived from the file name — `sunset-beach.jpg` becomes
`alt="Sunset beach"`.

The workflow it demonstrates is the one
`.agents/skills/cms-gestalt-template/SKILL.md` routes to a plugin: content stays
plain Markdown, the behaviour lives in the extension layer.

## What it does

- Subscribes to the `content.markdown` **filter** (Decision 0010's flagship
  hook) through the manifest `hooks` field — the only wiring in
  `extension.json`.
- The filter receives the rendered HTML of `Str::markdown()` and rewrites
  `<img>` tags whose `alt` attribute is empty or missing:
  - the derived text comes from the `src` file name — decoded, without
    query/fragment and extension, with `-` `_` `.` `+` collapsed to the
    configured separator;
  - a **non-empty alt is never touched** — the author said it, it stays;
  - when the derivation yields nothing (no file name in the src), the tag is
    left alone: an invented alt would be worse than an empty one;
  - the derived text is escaped like every other attribute value the renderer
    emits.
- **Deactivated = inert.** The manager loads the hook file only for activated
  extensions, so a deactivated img-alt changes nothing anywhere. That is the
  definition of done for this extension, and
  `tests/core/extensions/ImgAltExtensionTest.php` proves it in both directions.

## Installation

Shipped in `extensions/img-alt/`. Panel → Extensions → **Activate**. The ZIP
pipeline installs it like any extension; the manifest is validated by the same
`ManifestValidator` that checks every package (decision 0031 §4 — one
validator, two kinds, the manifest file present decides).

## Configuration

`config.json` (committed defaults) merged with `runtime/config.json`
(machine-local, gitignored) — the shape `extensions/password` uses:

```json
{
    "capitalize": true,
    "separator": " "
}
```

| Key | Type | Default | Meaning |
| --- | ---- | ------- | ------- |
| `capitalize` | bool | `true` | Capitalize the first character of the derived text (UTF-8 aware). |
| `separator` | string | `" "` | Replaces `-` `_` `.` `+` inside the file name. |

Config is read per call, so editing `runtime/config.json` takes effect on the
next render — no cache to flush.

## Hooks and events

| Event | Kind | File |
| ----- | ---- | ---- |
| `content.markdown` | filter | `hooks/content-markdown.php` |

The hook file returns one closure and declares no functions: loading it twice
in a process can never collide. (The `{slug}_{hook}` function naming applies to
the bootstrap layer — `index.php` — which this extension does not need: it has
no lifecycle behaviour of its own.)

## Boundary

- Core names no extension, and this extension names no core domain (decision
  0031 §2, enforced by `ExtensionBoundaryTest`).
- It adds no field, no route, no template code — if a behaviour needs those,
  it is a Module, not an extension.
