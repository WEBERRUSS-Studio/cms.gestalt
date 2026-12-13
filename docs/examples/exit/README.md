# Worked example — leaving cms.gestalt for a static site generator

This directory is the proof that "your content outlives the software" is a
mechanism, not a slogan. It takes a cms.gestalt **export** and rebuilds the same
site with **Hugo** — a different static site generator — from the export and the
[public exit specification](../../exit-specification.md) alone. No cms.gestalt
runtime, no panel, no PHP on the target.

The example is self-contained: `export/` is a complete (if small) export, and
`hugo/` is the target site. Both build steps run with tools you install
yourself; nothing here is committed pre-built.

## What an export is

Two commands produce the two artifacts a migration reads:

```
php cli/gestalt export:manifest --out=export    # manifest.json — the route list
php cli/gestalt export:source   --out=bundle.zip # the source bundle — the way back
```

- **`manifest.json`** is the machine-readable contract: every rendered route,
  every collection field, every media file, the locale policy, and the `lossy`
  list (what a static target cannot carry — see the specification). It is
  *generated, complete and countable*. This example's `export/manifest.json` is
  that artifact for the content tree in `export/content/`.
- **The content tree** is the installation's content: YAML frontmatter + Markdown
  — the same format on the way in and the way out. It is already the target's
  input format, which is why the migration is small.

## The manifest, field by field

This example's manifest carries four routes, one collection, one media file:

| Field | In this example | What a target reads from it |
| --- | --- | --- |
| `format` / `format_version` | `cms-gestalt-exit` / `1.0.0` | the format's identity + the schema's semver |
| `profile` | `public` | v1 freezes public sites only (the honesty clause) |
| `locale` | `{default: en, available: [en]}` | the locale policy the routes were built under |
| `routes[]` | 4: `/home/`, `/about/`, `/news/hello-world/`, `/news/about-this-example/` | the URL list the target reproduces; each names its `source` content file |
| `collections[]` | `news` — 2 entries, field→type map | the blueprints: which fields a target should expect |
| `media[]` | `uploads/studio/cover.svg` — sha256, bytes, alt, `used_by` | the asset list + which routes reference it |
| `url_map[]` | *(empty)* | aliases/redirects to reproduce — v1 carries no alias mechanism; the slot is here for targets that have one |
| `lossy[]` | the seven-entry public list | what does **not** survive, and its target-side replacement |

Note the undated entry: `/news/about-this-example/` comes from
`about-this-example.md`, a filename with no date prefix. It carries a route
exactly like a dated entry — the route inventory is the router's own read path,
and the presence of an entry's base file is what contributes its default locale.
The route is the manifest's: it is derived from the entry's filename, and the
frontmatter `slug` field is editorial metadata that does not override it.

## The migration, in two steps

**1. Map the export to the target.** One script, driven entirely by the manifest:

```
php map-to-hugo.php export hugo
```

It reads each route, injects the route URL as the page's `permalink`, carries
the Markdown body across verbatim, copies the manifest's media to the target's
static tree, and normalizes media references to absolute (`/uploads/…` — the
export's own convention; the rewrite covers exports whose content carries
relative inline links). The target's content tree is a function of the export —
regenerated, never merged.

**2. Build the target.**

```
hugo --source hugo --destination hugo/public
```

Hugo reads the frontmatter natively and emits the routes the manifest names.

## Verify the result

The target is correct when every manifest route resolves on it:

```
# every route the manifest declares has a built page
for url in $(python3 -c "import json;[print(r['url']) for r in json.load(open('export/manifest.json'))['routes']]"); do
  test -f "hugo/public${url}index.html" && echo "OK  $url" || echo "MISS $url"
done
```

The example's own build (recorded 2026-12-13, Hugo v0.172.2): **4 routes mapped,
1 media file copied, 15 pages built**, every route resolving — `/`, `/home/`,
`/about/`, `/news/`, `/news/hello-world/`, `/news/about-this-example/`, plus the
tag pages. The undated entry renders; the cover the frontmatter's `image` field
names renders on the built page (`<img src="/uploads/studio/cover.svg">`), the
file the manifest lists.

## What does not survive

The `lossy` list names it, and the target must not pretend otherwise: built-in
search, forms, users/roles, API tokens, webhooks, the password gate, panel
editing. Each carries its target-side replacement in the manifest and the
specification. Content, media, routes and the URL map survive — that is the
whole promise, and it is stated here exactly, not implied.

## The way back

The export is generated, never patched. To update a frozen target, re-export and
re-map; to return to cms.gestalt, restore the **source bundle** (`export:source`)
into an installation — not the rendered HTML. The bundle is the master copy.