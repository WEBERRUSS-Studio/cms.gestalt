# Features by role

A catalogue of what the system does, organised by the role that uses it. This
file is an **index, not a second source of truth**: every line links to the
record that owns the detail — the guide, the decision, the contract or the
code. When a line here disagrees with its target, the target wins and this
line is a bug (see [`README.md`](README.md) § What is authoritative).

Current as of main `6c6d45b`, 2026-12-16.

## Editors & site administrators — the panel

- **Single-page admin panel** at `/panel/` — Vanilla JS with no build step,
  client-side routing, dark/light switch, grouped sidebar —
  [user guide](user-guide.md).
- **Full keyboard operability** — every route swept (21 screens, zero
  unnamed controls), 22 keyboard-completion jobs proven; shortcuts
  `Ctrl`/`Cmd`+`K` search, `?` help, `Ctrl`/`Cmd`+`S` save, `Ctrl`/`Cmd`+`Z`
  back, Escape closes dialogs —
  [user guide § Keyboard operability](user-guide.md#keyboard-operability).
- **Pages** — fixed site screens with hierarchy (`NN.slug` directories),
  the front door is the first directory, per-page template —
  [user guide § Pages](user-guide.md#pages).
- **Collections & entries** — items sharing one form; published vs draft
  status; listings sort and filter by date —
  [user guide § Collections and entries](user-guide.md#collections-and-entries).
- **Block-based composition** — complex layouts built from predefined
  structural elements without leaving the flat-file ecosystem —
  [designer guide § Blueprints](designer-guide.md#blueprints-what-an-editor-can-enter).
- **Markdown field subset** — documented in the field help; raw HTML shown as
  typed, `javascript:`/`data:text/html` links refused at render —
  [user guide § What a Markdown field supports](user-guide.md#what-a-markdown-field-supports).
- **Signed preview links** — 15-minute links for drafts, generated from the
  panel — [user guide](user-guide.md#collections-and-entries).
- **Docked preview** — the entry editor's **Preview in panel** button docks
  the real template render in a frame under the header, the same signed link
  re-signed on demand —
  [user guide § Which preview is which](user-guide.md#collections-and-entries).
- **Trash** — soft delete with restore and permanent removal; Trash does not
  create a revision, and permanent deletion has no restore button. Earlier
  revisions remain separate in **History** when they exist —
  [user guide § Trash](user-guide.md#trash) and
  [user guide § Undoing a mistake](user-guide.md#undoing-a-mistake).
- **Revision history** — every save of a page (and of an entry whose
  collection keeps revisions, the default) archives the replaced version;
  restore from a dialog over the list, where each version's **What changed**
  button renders the field-level diff against its neighbour and the restore
  confirm names what it would change —
  [user guide § Undoing a mistake](user-guide.md#undoing-a-mistake).
- **Conflict dialog** — concurrent edits to the same field meet a named
  three-way choice (keep editing / load theirs / overwrite); autosave pauses
  while unresolved — [user guide](user-guide.md#undoing-a-mistake).
- **Edit presence** — opening an editor announces the session: a co-editor
  sees a “Being edited by … since …” banner with an explicit **Take over**
  (server-logged, saves nothing) — [user guide](user-guide.md#undoing-a-mistake),
  [Decision 0074](../.agents/decisions/0074-editing-claims-advisory-presence-never-a-gate.md).
- **Native multi-locale content** — one file per locale, a translations view
  per page and entry, missing translations confirmed and created in place,
  default-locale fallback —
  [user guide § Languages](user-guide.md#languages).
- **Globals** — site-wide values templates read everywhere —
  [user guide § Globals](user-guide.md#globals).
- **Media browser** — drag-and-drop upload, automatic thumbnails (`gd`
  optional, original kept without it), replace-not-delete guidance —
  [user guide § Files](user-guide.md#files).
- **Image focus points** — one click marks the crop centre for sized image
  presets — [user guide](user-guide.md#collections-and-entries),
  [developer guide § Image values](developer-guide.md).
- **Asset variants** — sized image presets live in site config; variants are
  generated lazily into `uploads/.image-variants/`, named by the source's
  content hash, and `image_variant()` returns the portable variant URL or
  falls back to the source when no size applies —
  [developer guide § Image values](developer-guide.md),
  [Decision 0077](../.agents/decisions/0077-asset-variants-presets-config-public-dir-focus-in-value.md).
- **Users & roles** — a role restricts the API as well as the panel —
  [user guide § Settings, users, tokens](user-guide.md#settings-users-tokens).
- **API tokens** — per-integration tokens carrying their user's permissions;
  administrators revoke any token (audit line, never the secret), rotation
  stays with the owner; a password change drops all of the account's tokens
  and its other sessions —
  [user guide](user-guide.md#settings-users-tokens).
- **Extensions on/off** — deactivated means inert —
  [user guide](user-guide.md#settings-users-tokens).
- **Updates from the panel** — verified against pinned signing keys
  (`CMS_UPDATE_TRUSTED_KEYS`); a development checkout reports the channel
  instead of offering to update —
  [user guide](user-guide.md#settings-users-tokens),
  [operator runbook § Update](operator-runbook.md#update).
- **MCP activity view** — every agent tool call (actor, tool, target,
  outcome), filterable, never content bodies —
  [user guide § The MCP editorial interface](user-guide.md#the-mcp-editorial-interface).
- **Activity log & dashboard** — [user guide § Where things are](user-guide.md#where-things-are).

## Designers

- **Design is the source of truth** — a Penpot (or FigCraft) board is measured,
  never estimated; the workflow is committed as a skill —
  [`.agents/skills/design-to-cms-gestalt/`](../.agents/skills/design-to-cms-gestalt/SKILL.md),
  [designer guide](designer-guide.md).
- **Pixel-diff verification** — rendered code diffed against the board
  export; the bar is a score of 97+ or a geometry proof —
  [designer guide § From board to code](designer-guide.md#from-board-to-code-and-how-it-is-checked).
- **Design tokens** — colours, typography, spacing, radii and shadows live in
  the token catalog; the implementation mirrors them —
  [designer guide § Design tokens](designer-guide.md#design-tokens).
- **Spacing ladder** — `4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 …`,
  tokens not literals, optical corrections named —
  [Decision 0012](../.agents/decisions/0012-spacing-ladder-variables-and-optical-corrections.md).
- **Blueprint editor** — the form an editor gets is designed as deliberately
  as the layout; 19 bundled field types registered through the field-type
  registry — [designer guide § Blueprints](designer-guide.md#blueprints-what-an-editor-can-enter).
- **Field groups** — reusable field sets in `site/fields/<group>.yml` via
  `extends:`; `seo`, `author`, `social` ship as editable starting points; an
  activated package may declare its own groups but never override a project
  one — [designer guide § Reusing fields](designer-guide.md#reusing-fields-field-groups).
- **Conditional fields** — `if:` conditions, type-aware comparisons,
  `and:`/`or:`/`not:`; hidden fields are refused server-side on save —
  [designer guide](designer-guide.md#when-a-field-only-sometimes-applies).
- **Per-field translation fallback opt-out** — `fallback: false` for values
  that must never masquerade as translated —
  [designer guide](designer-guide.md#when-a-translation-borrows-and-when-it-must-not).
- **Components** — reusable fragments; overrides in `site/components/`,
  rendered with `component()`; the page-vs-collection-vs-globals-vs-component
  decision table — [designer guide](designer-guide.md#page-collection-or-globals).

## Developers

- **Three pillars** — decoupled core, modules, extensions; the boundary is
  enforced by [`tests/core/CoreBoundaryTest.php`](../tests/core/CoreBoundaryTest.php),
  not by prose —
  [Decision 0031](../.agents/decisions/0031-name-the-layers-core-modules-extensions.md),
  [developer guide § The three pillars](developer-guide.md#the-three-pillars).
- **Feature-domain modules** — `modules/content` (entries, pages, blueprints,
  collections, revisions, search); discovery is manifest-driven through `module.json`, no
  registration code —
  [developer guide § How a module is discovered](developer-guide.md#how-a-module-is-discovered).
- **Eight shipped extensions** — `default-design`, `demo-design`,
  `hello-world`, `img-alt`, `mcp`, `password`, `protected-media`, `webhooks`;
  installed at the CLI, settings in the panel, inert while deactivated —
  [developer guide § Extensions](developer-guide.md#extensions).
- **Event bus & hooks** — `{domain}.{action}` naming, inversion of control —
  [developer guide](developer-guide.md#extensions).
- **Content-provider contract** — the seam a database or external store hangs
  on; the scale ceiling is pinned by
  [`tests/core/ScaleTripwireTest.php`](../tests/core/ScaleTripwireTest.php) —
  [developer guide § The content provider contract](developer-guide.md#the-content-provider-contract).
- **REST API** — session or token authenticated, OpenAPI spec in
  [`docs/api/openapi.json`](api/openapi.json); the wire carries a stability
  contract with a named public surface —
  [Decision 0073](../.agents/decisions/0073-api-wire-no-prefix-stability-contract-named-public-surface.md),
  [developer guide § The API wire](developer-guide.md#the-api-wire--what-an-integrator-builds-on).
- **CLI `cli/gestalt`** — the operator channel: doctor, backup, restore,
  create:admin, make:collection/entry/extension, content:migrate,
  import wordpress, blueprint:show/validate/set, collection:config/delete,
  managed:on/off/status, clear:cache, publish:scheduled, media:protect/
  unprotect, export:static/source/manifest/verify, docs, update —
  [developer guide § Command line](developer-guide.md#command-line).
- **Frontmatter migration** — the old `=== field` block format converts via
  `content:migrate` — [Decision 0050](../.agents/decisions/0050-content-format-is-yaml-frontmatter.md),
  [developer guide](developer-guide.md#migrating-content-to-frontmatter).
- **WordPress import** — `import wordpress --file=export.xml` with a mapping
  example in [`docs/migrations/`](migrations/).
- **Static export** — a product surface with manifest, profiles and
  verification — [Decision 0061](../.agents/decisions/0061-static-export-is-a-product-surface.md),
  [exit specification](exit-specification.md).
- **Managed mode** — the structure lock for production installs, with its
  operator channel — [developer guide § Managed mode](developer-guide.md#managed-mode).
- **Verification** — PHPUnit, Jest, Playwright test-first; PHPStan level 5
  with a zero-entry baseline; CI matrix PHP 8.3/8.4 —
  [developer guide § Testing](developer-guide.md#testing).
- **Measured ratchets** — the 600-lines-per-file ceiling and the
  code-length baselines — [roadmap](../roadmap.md).
- **Zero runtime dependencies** — `composer.json` requires PHP and nothing
  else; the marketplace is decided against, machinery deleted —
  [roadmap § Not on the roadmap](../roadmap.md#not-on-the-roadmap-stated-so-it-stops-being-assumed).

## Operators

- **Host anywhere** — Apache, nginx, Caddy or the PHP built-in server;
  routing needs no rewrite rules — every URL maps to a real file;
  subdirectories supported, base path detected —
  [README § Server configuration](../README.md#server-configuration).
- **Shipped deny rules** — `.htaccess` and `nginx.conf` keep `content/`,
  credentials and the dependency inventory from being served as plain text —
  [README](../README.md#server-configuration).
- **Deployment preflight** — `php cli/gestalt doctor --url=…` answers every
  check by name and probes the serving server against the protected-path
  list; a check that cannot reach the server is a failure —
  [user guide § Before going live](user-guide.md#before-going-live),
  [operator runbook](operator-runbook.md).
- **Signed update channel** — Ed25519 signature over the artifact's SHA-256,
  verified against keys the installation pins —
  [Decision 0032](../.agents/decisions/0032-update-channel-is-the-release-platform.md),
  [Decision 0072](../.agents/decisions/0072-the-010-update-story-git-deploy-primary-channel-promised.md).
- **Backup & restore** — `backup`/`restore` around one backup policy; the
  `.backups/` directory; a file-based install backs up as a directory copy —
  [operator runbook § Backup and restore](operator-runbook.md#backup-and-restore).
- **Scheduled publishing** — the cron leg publishes entries whose
  `publish_at` has passed —
  [operator runbook § Scheduled publishing](operator-runbook.md#scheduled-publishing-the-cron-leg).
- **Atomic IO** — content writes cannot corrupt on a concurrent save or a
  crash — [README § Capabilities](../README.md#capabilities).
- **Runtime cache** — with explicit invalidation; performance is measured,
  not claimed — [`performance.md`](performance.md).
- **Lifecycle, recovery, handover** — the procedural layer —
  [`operator-runbook.md`](operator-runbook.md).
- **The exit surface** — leaving the system is specified, with a worked
  example — [exit specification](exit-specification.md),
  [`examples/exit/`](examples/exit/README.md).

## Integrators

- **REST API over every domain** — entries, pages, collections, blueprints,
  files, locales, revisions, search, trash, tokens, users, site, activity,
  cache, CSRF token, rate-limit stats, update, login/logout —
  [`api/`](../api/), [developer guide § The API wire](developer-guide.md#the-api-wire--what-an-integrator-builds-on).
- **Webhooks** — outgoing events as an extension —
  [`extensions/webhooks/`](../extensions/webhooks/).
- **Protected media** — signed-URL endpoint, token contract and TTL bounds,
  Range/streaming for audio/video, bypass battery; protection is no
  unauthenticated fetch and no search indexing, explicitly not DRM —
  [Decision 0057](../.agents/decisions/0057-protected-media-is-an-extension-with-signed-urls.md),
  [protected-media spec](protected-media.md).
- **Rate limiting** — with proxy-posture bucket configuration —
  [operator runbook § Proxy posture](operator-runbook.md#proxy-posture-rate-limit-buckets).
- **Headless by nature** — Markdown + YAML is the universal data standard;
  the shipped templates are one consumer, the REST API another —
  [README § Principles](../README.md#principles).

## AI agents

- **MCP editorial interface** — an editor-facing companion: HTTP endpoint,
  token per user, rights intersected with the bound user's panel role,
  mandatory expiry — [Decision 0056](../.agents/decisions/0056-mcp-is-an-editorial-interface.md).
- **Normed tool catalog** — read/context, analysis and draft-write toolgroups
  behind `mcp.read` and `mcp.draft.write`; the invariant: an MCP write never
  changes published content in place; the absent-tools list is normative —
  [`mcp-tool-catalog.md`](mcp-tool-catalog.md).
- **Publishing stays human** — not a tool, not a scope, not a refusal path —
  [mcp-tool-catalog § 2](mcp-tool-catalog.md#2-permissions).
- **Audit shape** — actor, tool, target, result, timestamp per call; never
  content bodies, never token material —
  [mcp-tool-catalog § 8](mcp-tool-catalog.md#8-audit-shape).
- **The knowledge layer** — `AGENTS.md`, `.agents/rules/`, decisions, memory:
  agents act on committed project knowledge; agent writes stay inside
  `modules/` and `extensions/`, bounding the blast radius —
  [README § How it is developed](../README.md#how-it-is-developed).

## Visitors — the frontend

- **Measured latency** — ~3 ms anonymous render median on the reference
  machine; the claim carries its method and reproduction command —
  [`performance.md`](performance.md).
- **Locale switching** — native multi-language serving —
  [user guide § Languages](user-guide.md#languages).
- **Discovery paths** — `/robots.txt` (always served, names the sitemap when
  the toggle is on), `/sitemap.xml` (published pages and entries, lastmod,
  hreflang alternates) and one Atom feed per collection — toggleable per
  install — [user guide § The discovery path](user-guide.md#the-discovery-path).
- **Password gate** — an optional extension that secures the whole site —
  [`extensions/password/`](../extensions/password/).
- **Hardened output** — CSRF protection, security headers, strict path
  validation, output encoding — [README § Capabilities](../README.md#capabilities).

## In flight, and deliberately not coming

- **In flight** — PILLAR-07 wave 4 (panel endpoints into module services),
  the PILLAR-08 review findings, method-length debt —
  [roadmap](../roadmap.md).
- **Not on the roadmap** — a marketplace; runtime dependencies beyond PHP —
  [roadmap](../roadmap.md#not-on-the-roadmap-stated-so-it-stops-being-assumed).