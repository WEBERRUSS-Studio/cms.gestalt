# Developer Guide

For people changing Core, writing a module or an extension, or operating the
server this runs on. Assumes you can read PHP and have a checkout.

Current as of main `6c6d45b`, 2026-12-16. The binding rules are this repository's
`AGENTS.md` and [`.agents/rules/`](../.agents/rules/); decisions are
[`.agents/decisions/`](../.agents/decisions/). Where this page and those
disagree, they win.

## The three pillars

Decided in [0031](../.agents/decisions/0031-name-the-layers-core-modules-extensions.md).
All three exist and are shipped.

| Layer | Directory | Owns | Never |
| --- | --- | --- | --- |
| **Core** | `core/` | Mechanics: request, routing, template rendering, cache, events, security, file IO, and the *runtime* of both package layers (`core/modules/`, `core/extensions/`) | a content model, a package name, a package's storage layout |
| **Module** | `modules/<slug>/` | A domain: its data model, its collections, its services. Installed: `content` (entries, pages, blueprints, collections, revisions, search) — any module directory of your own follows the same contract | – |
| **Extension** | `extensions/<slug>/` | Behavior through hooks and lifecycle: the shipped eight — `default-design`, `demo-design`, `hello-world`, `img-alt`, `mcp`, `password`, `protected-media`, `webhooks` (inventory: [features.md § Developers](features.md#developers)) | a data domain; a marketplace (decided against, and its machinery is deleted) |

The boundary is not prose: `tests/core/CoreBoundaryTest.php` fails when Core
names a package — at token level, and since the PILLAR-08 review fixes (#52,
merged) including a package's **cache-key roots** (`page:content:`,
`site:children`, `collection:entries:`): storage layout belongs to the package.
Rule 7 covered `api/`: an endpoint could reference a package-owned class only
through the seam `api/bootstrap.php` re-aliased into the global namespace. That
seam was emptied name by name (ARCH-11) and its mechanism removed on 2026-12-11
(Decision [0047](../.agents/decisions/0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md)):
an endpoint now binds every class it names with its own `use` line or the FQCN,
and `tests/api/ApiGlobalAliasTest.php` refuses a bare unbound name — it would be
a runtime "Class not found", or for extension-owned names like `Locale`, the
wrong class.

### How a module is discovered

`modules/<slug>/module.json` is the whole contract — no registration code. A
module manifest, shaped like this (a hypothetical `events` domain — the tree
ships the `content` module, nothing else):

```json
{
  "name": "Events",
  "slug": "events",
  "version": "1.0.0",
  "license": "MIT",
  "description": "First-party module: the Events domain. Its collection, blueprint and entries live co-located inside this directory; Core discovers it by manifest and never by name.",
  "author": "Your Studio",
  "gestalt_min_version": "0.1.0",
  "collections": { "events": "content" }
}
```

`collections` maps collection names to module-relative directories — the
manifest declares what the module serves, the directory is its identity. The
`content` module declares no collections; it declares the seam Core resolves
content through instead: `"content-provider": "gestalt\\ContentDomainProvider"`.

`core/modules/module-registry.php` scans the directory once per request, checks
the manifest (`manifest-validator.php`), refuses what collides, and autoloads
`src/` by namespace-relative path with a basename fallback. A refused module is
recorded in `refused()`, never silently skipped. Collisions checked: slug, name,
collection — and the content provider: **one provider per site**, first claimant
wins, second module is refused. Identity is physical — directory, manifest,
class-name refusal; module classes stay in the `gestalt` namespace (Decision
[0040](../.agents/decisions/0040-module-identity-is-physical-not-namespaced.md)).

### The content provider contract

Core mechanics resolve content through one seam,
`core/modules/content-provider.php`. Its return types are Core **shape**
interfaces, so "Core knows the shape, never the name" is enforceable rather than
a claim: `ProviderPage`, `ProviderCollection`, `ProviderEntryList`,
`ProviderEntry`, `ProviderGlobalsEntry`. The content module's `Page`,
`Collection`, `Entry`, `EntryList` implement them.

Two return types stay wide, deliberately and documented: `site()` returns an
`object` (Core only puts it into template scope) and `ProviderPage::content()`
is `mixed` (the no-argument render path). Those are the remaining duck-typed
spots — they are listed so nobody mistakes them for an oversight.

The content-directory listing lives behind the same contract (ARCH-02): Core
scans no content tree; the content module owns page discovery. What happens when
no module provides content: the registry logs one warning per resolution and
every content route answers **503** with a named cause — not the ordinary 404 of
a healthy site, because the content is not missing, the machinery that reads it
is.

### Extensions

`extensions/<slug>/extension.json` declares name, slug, semver, license,
`gestalt_min_version` and the lifecycle hooks (`activation_hook`,
`deactivation_hook`, `uninstall_hook`); behavior attaches to events. Rules that
matter when writing one:

- **Install path is the operator channel** — `cli/gestalt ext:install` (or a
  manual copy into `extensions/`). Discovery is local only.
- **Install means execution**: installing an extension runs its PHP with the
  CMS process's privileges — the extension's capabilities are the installing
  admin's, and there is no sandbox between the install and the filesystem. The
  only real control is the package's origin, which is exactly why discovery is
  local-only and there is no marketplace (Decisions
  [0006](../.agents/decisions/0006-no-plugin-marketplace.md) and
  [0031](../.agents/decisions/0031-name-the-layers-core-modules-extensions.md)).
  The consent lives at the act, in the CLI: `ext:install` shows the manifest
  and the boundary sentence before it writes anything; `ext:activate` names
  the code execution. The panel's old upload confirmation is gone by design —
  the consent moved to the CLI, it did not disappear — and the panel names
  the server-level boundary on the extensions page, in both locales.
  `tests/core/ExtensionTrustStatementTest.php` fails if any of the statements
  — this guide, the CLI prompts, the panel copy, `AGENTS.md` — goes quiet.
- **Deactivated means inert**: no hooks, no routes, no output.
- **Design extensions are extensions that declare a `templates` directory.**
  `"templates": "templates"` in the manifest and a `{name}.php` per template
  name in that directory — every frontend render resolves through
  `Router::templateFile()`, and an activated package may answer from its own
  tree (`template.file` filter, re-validated: a real file inside the install
  only). No code required; a package may also hook `template.file` itself for
  logic a directory cannot express. Assets ride the same rule — everything in
  the package except `runtime/` is web-servable — but the PRESENTATION
  roots (`templates/`, `components/`) are not URL doors: both shipped
  configs and the `extensions/.htaccess` layer guard refuse direct PHP
  execution there (DES-04, Decision 0067 R2), exactly as `site/` is
  denied, and a package needs no per-file guard for its safety. Declared
  endpoints (the webhooks `api.php` shape) sit outside the presentation
  roots and keep answering. The shipped reference is
  `extensions/demo-design/` (named "design extension" by
 the design-extension naming — a WordPress theme corresponds to a design extension in
  cms.gestalt).
- **A design package may also declare `"components": "components"`** (DES-03):
  one package-relative directory whose `{name}.php` files join the component
  resolution chain — the whole rule in one sentence (Decision 0067 R1): *a
  template or component resolves: `site/` override → active design extensions
  in activation order → core/site default; nested calls follow the same
  chain.* Both halves are now that sentence exactly (`Renderer::findComponent`
  and the `template.file` chain, pinned by `ComponentResolutionChainTest`).
  The pilot closed the template half's ambiguity (DES-06, verified against
  the product tree): the starter design ships as the `default-design`
  extension — 13 templates, 7 components, the whole stylesheet tree — and
  `site/templates/` and `site/components/` are the override door they always
  claimed to be: they ship no PHP of their own. What the installation puts
  there is a deliberate override and nothing else.
- **…and `"assets": ["css"]`** (DES-05, Decision 0067 R3): the package-relative
  roots the static export must carry. Packages declare, the verifier collects —
  `export:static` copies the declared roots of ACTIVE packages and
  `export:verify` accepts exactly the same list (one source, no second). A
  package asset exports at the same root-relative path it serves online,
  `extensions/<slug>/<root>/…` — the slug is the namespace, no rewrite, no
  collision. `demo-design` declares `"css"` as the dogfood.
- **`default_activated` is an ask, not a switch** (DES-06): the shipped
  starter design must answer on a fresh install — pages resolving to nothing
  would be a broken product — so `default-design` declares
  `"default_activated": true`. The default fires ONLY while the slug sits on
  the installation's `extensions.verified` trust list (Decision 0031 §2, the
  same reach rule that keeps `verified` out of every manifest, audit SEC-3):
  an installed package never activates itself. Explicit state always wins —
  `ext:deactivate` is final until `ext:activate`, and activation is resolved
  state everywhere (the template filter, the component chain and the field-group
  registry all gate on the resolved value, never on the raw settings file).
- **A design preview is one request's state, signed and short-lived** (DES-07,
  Decision 0067 D3): `ext:preview <slug>` prints a URL whose
  `design_preview` parameter carries `<slug>.<expiry>.<hmac>` — the same
  signing seam as the draft preview (v1.3), domain-separated so a design
  token never passes the entry door and back. For that one request the
  previewed package takes the design slot of R1's chain — `site/` override
  still beats it, the active chain defers to it — and nothing else changes:
  the package stays inactive, the settings store is never touched. Four
  guards are the contract, one paragraph: the token's signature and expiry
  are the door (a forged, expired or foreign token renders the live design
  in silence); every preview response carries `X-Robots-Tag: noindex,
  nosnippet, noarchive, noimageindex` so a shared link never enters search;
  preview responses never enter the page cache, read or write; and the
  static export cannot freeze a preview, because the export runner refuses
  any route URL carrying a query string. Pinned by
  `DesignPreviewTokenTest`, `DesignPreviewResolutionTest` and
  `RenderRouteQueryTest`, and drilled on a live instance (signed URL
  renders the variant with the robots header; forged and expired tokens
  refused; the settings file never created).
- **The vocabulary is `core/events/hook-names.php`.** It is complete in both
  directions: every event the software dispatches is declared there, and every
  declared event is dispatched by something — a name nothing fires is not a
  contract, it is a listener that never wakes up. `HookNameRegistryTest` refuses a
  call site that spells its event as a string literal and refuses a declared name
  nothing dispatches; `HookNamesTest` pins the strings themselves, because the
  string is what an extension binds to. Subscribe through the constant:
  `\gestalt\Events::on(\gestalt\HookNames::ENTRY_UPDATED, $listener)`.
- **A package may add to the vocabulary** (Decision
  [0037](../.agents/decisions/0037-module-manifests-may-declare-hook-names.md)): its
  manifest's `hooks` key names the events it fires. `CoreBoundaryTest` checks every
  hook string in `modules/` and `extensions/` against the Core registry plus that
  package's own declarations, so a misspelled event name is a red test rather than
  an event nobody receives.
- **A package may declare reusable field groups**: the optional
  `field_groups` key maps group slugs to package-relative `.yml` files
  (same shape as `site/fields/` — a `fields:` block). An activated
  package's groups register with `FieldGroupRegistry`; a deactivated
  package contributes nothing, and a group the project already has under
  the same slug in `site/fields/` wins — packages add structure, they do
  not hijack it. Module manifests (`module.json`) do not carry the key:
  the content domain declares fields in its collections' blueprints.
- **A package can join the locale detection chain**: `LocaleDetector::
  registerStrategy($name, $callable, $priority)` adds a detection step
  above or below the built-ins (url 100, session 90, browser 80) — the
  callable receives the available locales and answers a locale or null to
  abstain. The availability gate belongs to the chain, so no strategy can
  smuggle in an unconfigured locale, and a failing strategy is logged and
  skipped rather than taking the request down. `Locale::detect()` is this
  chain; there is no second order to fork.
- **A package may declare settings the panel can edit**: the optional
  `settings` key maps setting keys to typed declarations
  (`text | textarea | number | boolean | select`, with `label`, `default`,
  `options`, `help`). The declaration is also the save endpoint's
  contract: `ExtensionSettingsValidator` refuses undeclared keys by name
  and type-mismatched values, so the panel can generate a form (the
  extensions page does, from the schema the list API ships) and hand-edit
  writes hit the same gate. hello-world ships a `log_level` select to
  show the whole path. Module manifests do not carry the key.
- A shipped extension that writes a file (settings, cache) carries its own
  `.htaccess`, because the deny set belongs to the product, not to the host
  (`HtaccessSyntaxTest` pins what those guard sets must contain).
- Zero template code in consuming projects: an extension that needs project
  markup to work has the wrong split (see
  `.agents/skills/cms-gestalt-extension/SKILL.md`).
- **One package is privileged in effect, and that is stated, not configured:**
  `password` gates the whole frontend before routing; its failure modes are
  "the site is open" or "the owner is locked out". Its four contract properties
  are pinned as a set (`PasswordGatePrivilegeContractTest`); the lockout
  recovery path is `/panel/` — panel and API never load the gate, so the owner
  can always switch it off. No `privileged` manifest marker: nothing enforces
  one (installed code runs with the admin's capabilities — Decision 0010), and
  a key nobody reads is decoration (Decision 0039, ARCH-04).

#### The operator channel — and what the panel is not

**The panel configures extensions; it does not introduce them.** Installation,
activation, deactivation and removal are the operator channel's:

| Command | What it does |
| --- | --- |
| `cli/gestalt ext:list` | lists the installed packages and their activation state (`--json` for machines) |
| `cli/gestalt ext:diff <dir-a> <dir-b>` | compares two installations' extension sets — slug, version, activation; exit 1 on drift, `--json` for machines |
| `cli/gestalt ext:install <zip\|dir>` | installs a package — shows the manifest and the boundary sentence, then asks (`--yes` skips the ask, never the sentence) |
| `cli/gestalt ext:activate <slug>` | activates — names the code execution before it runs (`--yes` skips the ask, not the note) |
| `cli/gestalt ext:deactivate <slug>` | deactivates — stopping code is the safe direction, so no confirm |
| `cli/gestalt ext:remove <slug>` | removes — asks for the slug retyped |
| `cli/gestalt make:extension <slug>` | scaffolds a package that passes the same manifest gate every install path runs |

**Updating a package.** The installer refuses collisions on purpose — the
refusal is the overwrite protection, and no update path exists (measured). A
ZIP install updates by `ext:remove` + `ext:install`, or by the documented
copy-over (a package directory is plain files); a git-installed package
updates by `git pull` in its own tree.

**Recovering without the panel.** The panel cannot activate, deactivate or
remove anything any more — and it does not need to: `ext:deactivate <slug>`
stops a misbehaving package (its hooks detach; deactivated means inert),
moving the package directory aside stops it harder, and the activation state
is one git-ignored file — `extensions/.settings.json` — an operator can edit
when every other door is shut.

**Who holds `admin`.** The settings door is admin-gated — by design. An
installed package's code runs with the installing admin's capabilities (there
is no sandbox), so `admin` is the trust decision, not a settings convenience:
a customer who should tune settings gets a scoped role, and the settings form
is tuned by whoever already holds that trust.

#### Hardening the host around installed extensions

The product builds no sandbox and will not pretend otherwise — so the
controls that limit what a bad package can do live on the host. These are
recommendations for deployments that install third-party packages, not
requirements: a default install works without them.

**`disable_functions`** — a baseline `php.ini` line that removes the usual
execution and exfiltration primitives:

```ini
disable_functions = exec,passthru,shell_exec,system,proc_open,popen,curl_exec,curl_multi_exec,parse_ini_file,show_source,dl,putenv,ini_alter,pcntl_exec
```

The sockets (`socket_create` and friends) belong on the list too when
nothing in the stack needs them. Trade-off to know: the CMS's own self-update
fetches over HTTP, so disabling `curl_exec` disables the update mechanism —
that is a legitimate choice, just not a free one.

**`open_basedir`** — confine file access to the installation:

```ini
open_basedir = <DEPLOY_ROOT>:/tmp
```

A compromised package then sees the project and the temp directory, not
`/etc`.

**PHP-FPM per-pool isolation** — the stronger shape when you run FPM anyway:
serve the site from one pool and keep installed-package risk out of any pool
that can write outside the project, with the two values above set as
`php_admin_value` so the application cannot relax them.

An older recommendation, **Suhosin**, is no longer developed and is not
needed on PHP 8.x; the measures above are the current answer.

`tests/core/ExtensionTrustStatementTest.php` fails if this guidance or the
trust statement around it goes quiet in the public guide.

### Image values, focus points and size presets (EDT-03, Decision 0077)

An **image field value** is one of two shapes, and both are valid everywhere:
the bare path or URL (`/uploads/studio/photo.jpg`), or the additive JSON
shape `{"path": …, "focus": [x, y]}` — normalized 0..1 coordinates naming
the crop centre an editor clicked into the panel preview. There is no
migration: old values keep working, and the view layer answers a path
wherever a URL string is expected (the entries API's top-level `image`
field carries the path of either shape; the raw `fields` map carries what
was stored).

A **size preset** is site config — `assets.variants.presets` maps a name
to a size: a bare integer is a width (fit, no crop), `{width, height}` is
a cover crop anchored at the focus point. Templates ask through one
helper:

```php
<img src="<?= e(url(image_variant($entry->get('image'), 'card'))) ?>" alt="…">
```

The answer is the portable variant URL when one applies and **the source
path in every other case** — preset undeclared, external URL, missing
source, source smaller than the preset, or GD absent: no variant is ever
a URL that points at nothing, and GD absence is reported by
`cli/gestalt doctor`, never silent. Generation is lazy and one-generator:
the first request writes the file into the already-served
`uploads/.image-variants/`, named by the source's content hash
(`photo@<hash8>-card-w.jpg`), so a re-upload at the same name simply
never matches the old bytes again — the self-heal is in the name, and the
old files are pruned by the next generation run. Protected media never
enters this machinery (the generator refuses `uploads/protected/`;
Decision 0077 rule 6 keeps MEDIA-06's door shut).

## Command line

`cli/gestalt` is the shell door: it boots the core only — no session, no
CSRF, no Request — and rides the same module classes the endpoints ride, so
there is one creation path per domain, never one per door.

```
php cli/gestalt                       # the command list, with version
php cli/gestalt clear:cache           # the same flush the API endpoint reaches
php cli/gestalt content:migrate [--dry-run] [--dir=]   # frontmatter migration (window below)
php cli/gestalt create:admin --user=NAME --password=SECRET [--role=admin] [--email=]
php cli/gestalt make:collection --name=blog --fields=title,body
php cli/gestalt make:entry blog --title="First Word"
php cli/gestalt make:extension --name=acme-tools [--title=] [--target=]
php cli/gestalt docs                          # blueprint docs to stdout (--out=FILE writes)
php cli/gestalt import wordpress --file=export.xml --collection=blog   # content import (see docs/migrations/)
php cli/gestalt backup /var/backups/gestalt
php cli/gestalt restore --archive=…tar.gz    # lists; writes only with --yes [--into=]
php cli/gestalt doctor [--url=<base-url>]    # deployment preflight — step 0 of going live
php cli/gestalt managed:status                    # managed mode: on/off, flag path, effect
php cli/gestalt managed:on | managed:off          # lock/unlock the structure (the flag file)
php cli/gestalt blueprint:show --collection=NAME  # the blueprint as JSON (--page=SLUG)
php cli/gestalt blueprint:validate --file=JSON    # the panel's rules + orphan report — no write
php cli/gestalt blueprint:set --file=JSON --collection=NAME [--dry-run]
php cli/gestalt collection:config --collection=NAME  # show / write _config.yml [--file= | --set=] [--dry-run]
php cli/gestalt collection:delete --name=NAME     # archives to .backups/ first [--yes]
```

The rules live where they already live: `create:admin` applies the password
strength check, the argon2id hash and the config write-lock of the users
endpoint; `make:collection` and `make:entry` write through the content
module (the blueprint format, trash declaration and cache invalidation are
the shipped ones, not a hand-rolled file); `backup` runs `bin/backup.sh` —
one backup policy in the product, this command keeps its exit code.
`make:extension` generates a package that passes the same manifest gate
every install path runs. It is the scaffolding door: the extensions panel
page used to offer a second one — its create form posted to
`api/extensions/generate.php` — and that door is retired with EXTUX-04. The
lifecycle and the scaffolding are the operator channel's
(`cli/gestalt ext:* / make:extension`); the panel is the settings door.

Three things the feature sketch asked for were decided against, recorded so
they are not re-sketched: an `init` command (the checkout is the product —
there is no installer concept to build), a separate `make:field` command
(a custom field type joins the FieldRegistry through a package, which
`make:extension` creates; a loose PHP file outside a package is dead code),
and a second PHP archiver behind `backup`.

Two refusal layers keep the CLI out of the web: both shipped server configs
deny `cli/` at the URL layer (pinned by `tests/core/HtaccessSyntaxTest.php`,
probed by `bin/check-public-paths.sh`), and the entry point exits 404 under
a non-CLI SAPI. Interactive prompts exist, but a non-interactive run gets a
refusal and a flag instead of a hang — CI can run every command.

`doctor` (QUALITY-48) is the deployment preflight, and it follows the same
one-policy-several-doors rule: the probe half of it runs
`bin/check-public-paths.sh` — the `backup` command's pattern — instead of
keeping a second path list in PHP (a second list is QUALITY-37's drift
class). With `--url=` it probes the server that actually serves the site and
keeps the script's words and exit code; a dead or unservable URL is a
failure, never a vacuous pass. Without `--url` it answers at file level —
both shipped configs, the probe script — and prints the instruction to probe.
The checks around the probe: the PHP floor (read from `composer.json`, the
floor's stated source), `mbstring` (required), `gd` (absence stated as the
thumbnail consequence it is, never a failure), the four writable directories
named per directory, and `site/config.php`.

### Migrating content to frontmatter

The runtime reads and writes YAML frontmatter only (Decision 0050): fields
live in a `---` fence at byte 0 of the file, the Markdown body follows the
closing fence. Content files written by older versions use the `=== field`
block format, and after the hard cut (FORMAT-04) those are unreadable by
design — no fence at byte 0 means no fields. The window between pull and
migrate is one command wide, and it has an order: **pull → backup → dry-run
→ migrate → verify.**

```
php cli/gestalt backup /var/backups/pre-migrate   # one backup policy, the panel's too
php cli/gestalt content:migrate --dry-run          # plan only: lists files, zero writes
php cli/gestalt content:migrate                    # rewrite in place
php cli/gestalt content:migrate                    # idempotent: a second run reports skips
```

Verify after the run: browse the frontend, save one entry through the panel —
the saved file comes back frontmatter byte-for-byte (an E2E assertion pins
it). Scope: collection entries and their locale variants, page `index*.md`
files (nested pages included) and trashed entries; revisions, `_fields.yml`,
uploads and the lock sidecars are left alone. The old grammar's frozen home
is `core/utils/legacy-format-reader.php` — the converter's read, deleted once
no installation can hold old content (the scanner test pins that it is the
last copy).

### The parser input contract

The parsers are hand-rolled by principle — no YAML or Markdown library, no new
dependency (Decision 0053). What that means, guaranteed and not, is stated
here once; the net that keeps the statements true is
`tests/core/utils/ParserAdversarialTest.php` and
`ParserRoundTripPropertyTest.php` (QUALITY-54). A hostile or exotic input
produces a **defined answer** — never a warning, a fatal, or a collapsed
renderer.

**The YAML dialect** (`core/utils/yaml-parser.php`):

- Guaranteed: block mappings at 2-space indentation; `- ` list items; scalars
  (booleans, numbers, quoted strings, null/`~`); single-line flow mappings
  (`{ key: value, ... }`, nesting included); literal block scalars (`|-`, `|`,
  `|+` with their chomping); whole-line `#` comments skipped; CRLF handled; a
  leading byte-order mark stripped at the entry.
- Not supported: flow sequences (`[a, b]`), anchors and aliases (`&`/`*`),
  folded scalars (`>`), multi-line quoted scalars, tab-indented structure
  (tabs count as characters, not levels — indent with spaces).
- Graceful degradation, by design: a malformed or unbalanced flow value stays
  the raw string; a type-lookalike a writer would quote is quoted by the
  dumper; duplicate keys resolve last-wins. A line the grammar cannot place is
  skipped — the skip stays (tolerant read is the decision), but it is not
  silent (QUALITY-75): one warning line per read names the source file and the
  line numbers.
- Limits: `MAX_DEPTH = 64` — block nesting past it answers a
  `_truncation_error` marker; flow nesting past it degrades terminally (the
  guard's refusal never re-enters — measured: the re-entry once amplified into
  a memory exhaustion at extreme depth, the fix and the pin are in the same
  PR).

**The config dumper** (`dumpConfig()` and friends): the writer that pairs with
the parser — a config read and written again comes back key-for-key for the
shapes the dumper emits. Two documented limits: comments do not survive a
round trip (they are not in the parsed config), and newlines inside a scalar
become spaces (the dialect is line-based).

**The content grammar** (`core/utils/content-reader.php` +
`core/utils/frontmatter-writer.php`): the fence is a `---` line at byte 0, the
interior lazy, the closing fence any `---` line; the body maps to `content`
when the fence carries none. Field names lowercase on read; values keep their
wire shape (strings). The round-trip property — what the writer emits, the
reader returns field-for-field — is seeded-property tested over the
adversarial value pool (Unicode, newlines, `:`, `#`, `---`, quotes,
backslashes, type-lookalikes, empty, very long).

**The Markdown subset** (`Str::markdown()`, QUALITY-15): headings (`#`–
`######`), horizontal rules, paragraphs, unordered and ordered lists; inline
bold/italic/strike/code/link/image with raw HTML escaped first and link URLs
scheme-checked. Nested lists, tables, blockquotes and fenced code blocks are
not syntax. Markdown has **no round-trip property** — HTML is lossy — its
property is *bounded and defined*: pathological input (10⁵ emphasis markers,
bracket storms, a megabyte line) renders escaped HTML inside a measured time
bound, and when PCRE's backtrack budget is exhausted the inline chain degrades
— the escaped text stands — never a fatal.

**The size limits** (two, at two doors): `Config::MAX_INPUT_LENGTH` (10 000)
truncates query strings on the search paths via `Sanitizer::string()`; the
content ceiling (1 MB, Decision 0035) truncates the API write path. Both are
pinned per limit and per path by the corpus test.

## Managed mode

Managed mode is the installation-level promise: **the panel cannot change the
installation's structure.** The switch is a file — `site/managed.php` — whose
existence is the mode. Only `cli/gestalt` writes it; the panel has no write
path to it (a test pins the absence), and the site config never carries the
flag: one door, one flag, no second spelling (Decision
[0060](../.agents/decisions/0060-managed-mode-is-installation-level-the-operator-is-a-channel.md)).

### What the mode changes

The API refuses structure acts with a 403 whose message names the mode —
ten endpoints: `api/pages/blueprint.php` (POST only — the GET read stays),
`api/blueprints/update.php`, `api/collections/{create,delete,duplicate,update}.php`,
`api/update/{apply,schedule,rollback,download}.php`. Every read stays
readable — the mode freezes structure, it does not hide content. The list is
one list: `MANAGED_GATED` in `tests/core/ApiGateCoverageTest.php` pins the
ten surfaces, and a new structure endpoint that joins neither that list nor
the read list fails the gate.
`tests/api/ManagedGateEndpointsTest.php` proves the 403 contract (the exact
wire keys) and that reads stay open with the flag on.

The panel follows the server: structure acts leave the UI, and deep links to
locked surfaces render a managed read-only state with a way back instead of
an error toast — the collections' blueprints render their fields read-only,
the Updates page explains that the operator applies updates. The panel side
is pinned end to end by `tests/e2e/specs/94-managed.spec.js`.

### The operator channel

```
php cli/gestalt managed:status                     # on/off, flag path, effect summary
php cli/gestalt managed:on                        # write the flag (atomic temp+rename)
php cli/gestalt managed:off                       # remove the flag
php cli/gestalt blueprint:show --collection=NAME  # the blueprint as JSON (--page=SLUG)
php cli/gestalt blueprint:validate --file=JSON    # the panel's rules + orphan report — no write
php cli/gestalt blueprint:set --file=JSON --collection=NAME [--dry-run]
php cli/gestalt collection:config --collection=NAME  # show / write _config.yml [--dry-run]
php cli/gestalt collection:delete --name=NAME     # archives to .backups/ before the delete
```

`blueprint:validate` carries the panel's own rules for pages **and**
collections — the CLI is never the weakest write path. `blueprint:set`
validates, writes a backup to `.backups/blueprints/<scope>/<target>/` before
the write, and logs the act; `--dry-run` plans without writing.
`collection:delete` archives the whole collection to
`.backups/collections/<name>/<ts>/` first, and asks the name be retyped
unless `--yes` — a pipe gets a refusal that points at the flag, never a hang.

### The update path

Managed mode gates the mutating update endpoints (MGD-03): the panel's
update door returns 403 on a managed install, by design. The operator
updates through one of two paths, and **neither reopens the panel**.

**The signed channel (the `update:*` commands).** The same applier the web
updater drives — check, backup, swap, migrate, rollback — on the terminal:

```
php cli/gestalt update:status                    # version, update.enabled, blocked reason, backups
php cli/gestalt update:check                     # is a newer version reachable?
php cli/gestalt update:apply <version>           # backup → swap → run core migrations
php cli/gestalt update:rollback                  # restore the latest backup
```

Two switches are the operator's, and the commands surface them rather than
hiding them:

- `update.enabled` (in `site/config.php`) is the self-update switch;
  `update:apply` refuses while it is off, and says so.
- **A git checkout blocks self-update.** On a git install the signed channel
  is not the path — `update:apply` reports the checkout and points at git
  (below). The signed channel is for non-git installs with a reachable, trusted
  release channel; its trust anchor is the union the operator owns (Decision
  0064): the code pin plus `site/update-trust.php`. The operator's door to the
  anchor is the CLI — `cli/gestalt update-trust:list | add | remove`; the
  panel has no write path to the file, and the union fails closed on a
  key_id collision with different material.

**Migrations are the load-bearing detail.** A core migration is a file in
`core/migrations/<from>_to_<to>-<slug>.php`; the applier runs every pending
migration in the version gap after the file swap, and records each in
`content/.migrations.json` (user-owned). `update:apply` drives that run and
prints what it applied. On the git path the migration door is
`cli/gestalt migrate:run` : after the pull it converges the
record to the tree — every migration whose target sits at-or-below the
installed version and which the record never ran, oldest first. Idempotence
is the convention that makes re-runs safe; a failed migration stays
unrecorded, so the retry is honest. `update:status` names the pending ids
before the act and `doctor` fails an install whose record lags its tree —
the debt is visible, never silent.

**The git-deploy runbook (the vendor-free fallback).** A managed install that
is a git checkout updates with git — no platform, no studio key, no signed
channel:

```
# 1. back up the install (the mode flag and the trust file ride along)
php cli/gestalt backup /var/backups/gestalt-pre-deploy
# 2. pull the new version
#    (the operator's git remote of choice; the public repo is the vendor-free source)
git pull
# 3. run the migration door — the same Migrator the applier uses, converging
#    content/.migrations.json to the pulled tree
php cli/gestalt migrate:run
# 4. restart the PHP process pool (an FPM reload or a service restart — the
#    deploy's opcode half; with validate_timestamps=0 the pull is invisible
#   until it happens)
# 5. flush discovery after the file swap and migration, before smoke
php cli/gestalt clear:cache
# 6. smoke: the site renders, the panel loads, update:status reports the new
#    version and no pending migrations
```

The git path needs no studio-only credential, host, or knowledge: the source
is the public repository, and the migration run is the one `Migrator` the
applier uses — behind the named `migrate:run` door. **The panel door stays closed throughout** — the update happens
on the filesystem and the terminal; the panel's update endpoints keep
returning 403 on a managed install, and nothing here reopens them.

**Reversing the git-deploy** — the sequence has a written way back
(UPDATE-04), the same legs as the deploy in reverse. Do not reset unless the checkout is clean and
the fresh archive verification succeeds:

```
git status --short    # must be empty — commit or stash local changes first
php cli/gestalt backup /var/backups/gestalt-pre-reversal
php cli/gestalt restore --archive=/var/backups/gestalt-pre-reversal/daily/gestalt-YYYY-MM-DD.tar.gz  # verify only
git log --oneline -5        # or git reflog — name the pre-pull commit
git reset --hard <pre-pull-commit>
# restart the PHP process pool — a reversal is a file swap like the deploy;
# with validate_timestamps=0 the old code stays served until the pool turns
php cli/gestalt clear:cache # flush discovery after the reversed file swap
php cli/gestalt update:status   # smoke reversed: the OLD version, no pending migrations
```

The content half is a named fork, not a silent default: `git reset`
moves code only — `content/.migrations.json` and any content a migration in
the window changed stay forward; the record speaks forward only and no door
lowers it. No content mutation in the window: nothing further (the record
entries are inert against the older tree). Migrated content: restore the
backup's content half or accept the forward-migrated state — the operator's
call. The smoke leg re-walks as it opened: site renders, panel loads,
`doctor` green, `update:status` names the old version.

### The operator's runtime rules

Measured rules for the terminal channel — recorded here because the
panel no longer shows the operator where these live.

- **CLI user and file ownership.** In managed mode the panel never writes
  structure files, so CLI writes cannot lock it out. On an *unmanaged*
  install both doors write the same files: run the CLI as the webserver's
  user (`sudo -u www-data php cli/gestalt …`) or align ownership
  and umask, or the next panel save can fail on a file the CLI created.
  Measured: the writers move files in atomically (temp + rename) under the
  process umask; no writer chowns.
- **Concurrent writes.** Entry writes hold the one content write lock
  (an flock on `<file>.lock`). Blueprint and collection-config writes are
  atomic single-file renames: a concurrent pair cannot tear a file, it is
  last-writer-wins — the same semantics the panel endpoint has (it does
  not lock either), so the CLI is not a weaker door. A lock would add
  coordination the panel does not have; the surfaces are safe without one.
- **`.backups/` retention.** Nothing prunes it automatically: every
  `blueprint:set`, `collection:config` write and `collection:delete`
  leaves its previous file under `.backups/`. The directory is denied at
  the web level, so pruning is safe — `bin/backup.sh`'s rotation covers
  the archive target, not this directory. Prune by cron or by hand when
  it grows (the [Operator Runbook](operator-runbook.md) carries the procedure).
- **opcache visibility of `managed:on/off`.** The flag's *existence* is
  an `is_file()` per request — opcache never touches it — and its content
  is the constant `return true;`, so both switches take effect without
  an FPM reload even under `opcache.validate_timestamps=0` (the CLI cannot
  invalidate FPM's opcache — a different process — and needs none). The
  one stale case: a *manual content edit* of an existing flag file under
  `validate_timestamps=0` — reload FPM after it. The PHP default
  (`validate_timestamps=1`, `revalidate_freq=2`) picks edits up in ~2s.
  The doctor gate names the posture on every install (OPR-09): `validate_timestamps=0` answers a WARN pointing at the runbook's
  restart step — the deploy act's opcode half. The gate measures the CLI's
  ini; the serving pool's may differ, and the restart step is the
  discipline that makes the deploy's truth independent of any ini.
- **Refusals are not logged, by decision.** The managed-mode 403 gate
  sits *before* the rate limiter, so a log line per refusal would hand an
  unauthenticated caller unbounded log growth on every gated endpoint.
  The refusal is observable in the webserver's access log, which the
  operator already rotates.

### The honest promise — and its non-promise

Managed mode is an **accident guard, not a sandbox**. An operator with
filesystem access can change anything: that access is full authority by
definition, and the mode does not pretend otherwise. What it guards against
is the panel door — every admin session, including `admin` — from changing
structure by accident or by habit. **The admin role is not a boundary in
managed mode**: the gates refuse admins too; the mode is not a role.

### Recovery runbook

- **Operator unreachable, structure frozen:** that is the mode working. The
  one action is `managed:off` from the CLI.
- **CLI unreachable:** the flag is a file — `site/managed.php`. Removing it
  turns the mode off; panel and API return to their unmanaged gates on the
  next request, because the flag is read per request and never cached.
- **A structure act was refused:** the 403 names managed mode. The refused
  act spends no user's rate-limit bucket — the gate sits before it.

### Backup and restore

`bin/backup.sh` carries the flag as **archived installation state**: the
archive holds `site/managed.php` (and, where present, the operator trust
file `site/update-trust.php` — Decision 0064) alongside `site/config.php`
and the other state version control does not. A restore that dropped the
flag would bring a managed install back **unmanaged** — `ManagedMode`
reads silence as mode-off — which is the documented fail-open case, and
the one `doctor` (OPR-05) is to surface rather than this row to prevent.
The deliberate opposite is the EXIT-06 source bundle: it **excludes** the
flag on purpose, because the exited install belongs to the customer.
Backup includes, bundle excludes — both by decision.

### The other layer: packages

Extension lifecycle in a managed installation is the extensions campaign's
answer — Decision
[0059](../.agents/decisions/0059-extensions-are-managed-from-the-terminal.md):
the `ext:*` commands manage extensions from the terminal. Two layers, named
once each: this mode freezes **structure** (blueprints, collections, updates);
0059 moves the **package** lifecycle (install, activate, deactivate, remove)
to the same terminal door. Neither duplicates the other.

## Conventions that bite

- **Every URL maps to a real file.** No route may depend on a rewrite rule:
  `/api/search` → `api/search.php`. The shipped server config only carries the
  front-controller fallback for human frontend URLs.
- **Confidentiality is carried by shipped rules**, not by the host: the deny
  sets live in `nginx.conf` and `.htaccess`, and the product ships them (the
  rule and the measurement behind it are in this repository's
  `AGENTS.md` § Deployment target — publicly they are in `changelog.md` and
  pinned by `tests/core/HtaccessSyntaxTest.php`; a parent `.htaccess` is not
  final). Check the running server, not the file:
  `bin/check-public-paths.sh "$DEV_URL"` exits 1 if a protected path answers —
  `bin/` is tracked here and ships in the install artifact (the one allowlist
  `bin/publish-paths.txt` decides the release set; `tests/core/PublishPathsTest.php`
  refuses an unlisted top-level path). From a published checkout, probe the same
  paths with `curl` against the two shipped configs and expect 403/404. A default
  nginx or Apache serves `content/`, `.env`, `.logs/`, `.backups/` and the
  dependency inventory.
- **One bad file degrades one entry, never a collection** (QUALITY-75): a
  content read that cannot place a line or cannot open a file skips THAT entry
  or THAT line with one named warning, and the listing — and every page that
  renders entries — still answers. The same posture covers the cache store: a
  `.cache` that cannot be created runs the whole request uncached (misses, one
  warning), it never answers a 500-wave. A corrupt cache FILE has been handled
  this way since the beginning (miss, unlink); content and the store joined it.
- **API endpoints** include `api/bootstrap.php` first, then `Auth::require()` or
  `Auth::requirePermission(...)`, then `Csrf::validate()` on any mutation.
  `tests/core/ApiGateCoverageTest.php` enforces the shape at token level; a new
  endpoint without a gate is red, and every exemption names a reason and an
  expiry.
- **Saves carry the version they were loaded with** (Decision 0063). The two
  write doors — `api/entries/update.php` and `api/pages/update.php` — require
  the `version` + `field_versions` pair the writer loaded; both come from the
  matching show door (`entries/show.php`, `pages/show.php`), and the panel's
  store attaches and refreshes them automatically. The comparison is
  per-field: a field only one writer touched merges silently (the three-way
  rule), a field both touched answers **409** with `conflict_fields`, the
  server's current values and a fresh claim — the panel turns that into the
  conflict dialog, not a toast. A missing or malformed pair answers **400**
  (reload the record); the token-less model path keeps the pre-0063 semantics,
  and both are pinned (`ContentVersionConflictTest`, `SameFieldConcurrencyTest`).
- **Namespaced files must qualify global classes.** `catch (Throwable $e)` inside
  `namespace gestalt` refers to `gestalt\Throwable` and never matches;
  `string|DateTime` fatals on return. Write `\Throwable`, `\DateTime`, or
  import. Guarded by `tests/core/NamespaceRelativeGlobalTypeTest.php`.
- **Method length is measured**: the limit (50 lines) is read from `AGENTS.md`
  and existing offenders are listed in `tests/baselines/code-length.txt`. Add a
  long method → red. Split a listed one → delete its line in the same commit.
- **File length is measured**: the ceiling (600 lines) is read from `AGENTS.md`
  by `tests/core/FileCohesionRuleTest.php`; existing debt sits in
  `tests/baselines/file-length.txt` and the list may only shrink. The ceiling is
  deliberately not `app.js`-sized — that would ratify the monolith.
- **HTML escaping has one sink.** Print through `Html::e()` (PHP) or `e()`
  (templates) — never `htmlspecialchars()` at the call site. The sink spells out
  PHP's own default, `ENT_QUOTES | ENT_SUBSTITUTE` with UTF-8, so
  `Html::e($s) === htmlspecialchars($s)`: `ENT_SUBSTITUTE` is the flag that stops
  a malformed value answering an empty string, and `ENT_HTML5` is deliberately out
  because it breaks `Str::markdown()`'s escape→decode→re-escape round trip
  (Decision 0045). Refused by `tests/core/HtmlEscapingSinkTest.php` at token
  level — one call in the whole tree, inside `Html::e()`.

## Testing

| Layer | Command | What it proves |
| --- | --- | --- |
| PHP | `php vendor/bin/phpunit` | Core + modules + API behavior (the suite reports its own current count — prose does not carry a number that ages per merge) |
| Panel JS | `npx jest --ci` | panel logic in isolation |
| Panel E2E | `npx playwright test --config tests/e2e/playwright.config.js` | real browser against a `php -S` instance of **this** tree (port 8123); asserts zero console errors |
| Public paths | `bin/check-public-paths.sh <base-url>` | the running server refuses protected paths |
| Dependency audit | `bin/sca-baseline.sh` | advisory diff against the shrink-only baseline (the `sca` CI job); `bin/security-audit.sh` is the same audit in full, for where the network lives |
| HTTP smoke | `curl -sf "$DEV_URL/index.php"`, `…/panel/` | no 500 |

CI (`.github/workflows/ci.yml`) runs `php -l`, PHPUnit on the floor matrix (PHP 8.3
and 8.4), PHPUnit Coverage (PHP 8.4), PHPStan (PHP 8.4), Jest (panel JS), E2E (panel,
Playwright), the secret scan (tree + history + messages) and the dependency audit
(the `sca` job) on every PR and every push to main.

The dependency audit is a CI job since the security board's SEC-08: `bin/sca-baseline.sh`
audits both lockfiles against `tests/baselines/sca-advisories.txt`, a **shrink-only**
ledger — a new advisory reddens the pipeline, clearing one shrinks the ledger, and an
unparseable audit output fails instead of skipping. `tests/core/SecurityAuditGateTest.php`
still audits the real lockfiles from inside the PHPUnit job when one exists (skipped,
with the reason, when offline).

Two verification habits the project paid for:

1. **Verify on your own tree's route**, never `$DEV_URL` — that serves the main
   checkout, a different tree. A Playwright/`php -S` instance of the worktree is
   the route; on a LAN address for anything a human must see
   (`E2E_HOST=<LAN_ADDRESS>`).
2. **A red run is attributed before it is acted on.** A CI job that dies at
   `Checkout` is the runner's egress, not your change; and one flaky auth spec
   (`01-auth.spec.js › logout`) fails on unchanged code too — measure alternately
   against the base commit, ≥8 runs each, before reading anything into it.

## The API wire — what an integrator builds on

Decision [0073](../.agents/decisions/0073-api-wire-no-prefix-stability-contract-named-public-surface.md)
answers the three questions an outside consumer asks, in the integrator's words:

- **There is no `/v1` prefix, and there will not be one this line of
  releases needs.** The promise is the shape, not the path: the JSON wire of
  an endpoint is **stable within a major release line**. A breaking wire
  change is a major-version act. The contract starts at `0.1.0` — until that
  tag, both public surfaces (the REST wire and the shipped MCP interface) are
  pre-contract: a pre-`0.1.0` tree may change shape without a major-version
  act, and the tag itself is the expiry of that caveat.
- **The public surface is a named list, not the whole API.** External
  integrations build against the read endpoints: `collections` index+show,
  `entries` index+show, `pages` index+show, `search`, `blueprints`
  index+show+docs, `files` index+folders+usage+thumbnail, `revisions`
  index+show, `locales` index+translations. A token may reach other
  endpoints whenever its permission intersection allows (0056's rule,
  unchanged) — but outside the list you are on **panel surface**: stable
  under the same contract, no integration support, and the panel may
  reshape it a major ahead. The ops and auth endpoints (`tokens/*`,
  `update/*`, `users/*` mutations, `login`, `logout`, `csrf-token`,
  `activity`, `cache`, `rate-limit-stats`) are not public surface at all.
- **The machine-readable contract for that list: `docs/api/openapi.json`.**
  Generated from the endpoint files — every parameter it names is one the
  endpoint reads, every error code one the file contains — with
  `php tests/fixtures/api/build-openapi.php`, and reddened on drift by
  `tests/core/ApiOpenApiDocsTest`. It describes the named list, never the
  panel surface beside it.
- **Deprecations are public and slow.** A deprecated wire shape is
  announced in the changelog with its removal version, the panel and the
  MCP catalog move in the announcement release, removal lands no earlier
  than the next major — and the wire tests pin the deprecated shape until
  it is gone.
- **Two pagination shapes, named side by side — not a contradiction to solve.**
  The REST wire answers one list meta: `{ current_page, per_page, total,
  total_pages, has_more, has_prev }` — the contract carries it as the
  `RestPaginationMeta` field schema, and every paginated list endpoint on the
  public surface answers exactly it. The MCP surface keeps the shape its
  catalog norms: `{ page, per_page, total, total_pages, has_more }` (the
  [tool catalog](mcp-tool-catalog.md) §4). Unifying them would rewrite either
  the catalog or the panel for one field's gain — each side's contract carries
  its own shape as fields, not prose.
- **The API is server-to-server — that is the CORS posture, not an oversight.**
  No `Access-Control-*` header ships anywhere in the tree; the MCP endpoint's
  Origin validation to the site's own host is the same posture. Browser-side
  consumers discover the missing headers by failing, so the recipe is written:
  put a same-origin proxy in front of the API — the consumer's own origin
  answers the browser, a proxy layer forwards to the install:

  ```nginx
  # the consumer's own origin — the browser sees one origin, no CORS
  location /gestalt-api/ {
      proxy_pass https://cms.example.org/api/;
      proxy_set_header Host cms.example.org;
  }
  ```

  …or consume the API from a server, where neither cookie nor CORS applies. A
  configured CORS allowlist is out of posture: session cookies plus CSRF make
  cross-origin browser access a trap, and such a feature would carry its own
  decision and its own credential story.
- **The permission names are a public catalogue: [`docs/api/permissions.md`](api/permissions.md).**
  Generated from the auth gate's own source and drift-pinned like the contract
  — the role ladder, what each permission gates, which roles hold it. A token
  exercises the permissions it was issued with, intersected with the bound
  user's role; the catalogue is the first read of what the API can be asked
  to do.

Extensions are not API consumers: a package uses the PHP service seam of
core and the modules, never its own installation's HTTP wire.

## The MCP editorial interface

The extension at `extensions/mcp/` (Decision 0056) exposes the content corpus
to MCP clients over HTTP: `POST /extensions/mcp/api.php`, a JSON-RPC body,
the `MCP-Protocol-Version: 2026-07-28` header plus `MCP-Method` (and
`MCP-Name` for calls), the token via `X-Api-Token`. The transport subset, the
refusal shapes and the absent-tools list are normed in
[`mcp-tool-catalog.md`](mcp-tool-catalog.md); the battery that walks them over
the transport is `tests/extensions/mcp/McpPermissionSlipTest.php`.

The permission universe is exactly two names — `mcp.read` and
`mcp.draft.write` — and the effective permission is the token scope ∩ the
bound user's role, the same intersection the panel runs. A token with no MCP
name never reaches a tool; a role without the name never grants one.

The tool table below mirrors the live registry: `tests/extensions/mcp/`
`McpDocsDriftTest.php` compares it with `mcp_registry()` and reddens on drift
in either direction — a tool that exists but is undocumented, or a documented
tool that no longer exists.

| Tool | Surface | Domain | What it answers |
| --- | --- | --- | --- |
| `list_collections` | `mcp.read` | `collection.view` | List the collections with their blueprint field summaries. |
| `list_entries` | `mcp.read` | `entry.view` | List a collection's entries, newest first, paginated. |
| `get_entry` | `mcp.read` | `entry.view` | Read one entry: fields, body and the revision head. |
| `list_pages` | `mcp.read` | `page.view` | List the site's pages, paginated. |
| `get_page` | `mcp.read` | `page.view` | Read one page: its fields and body. |
| `get_globals` | `mcp.read` | `entry.view` | Read every globals collection's field values. |
| `list_media` | `mcp.read` | `file.view` | List the uploads as metadata — never binaries. |
| `read_blueprint` | `mcp.read` | `collection.view` | Read a collection's blueprint — full field definitions, read-only. |
| `report_missing_fields` | `mcp.read` | `entry.view` | Report the entries missing required fields — deterministic, read-only. |
| `report_missing_alt_texts` | `mcp.read` | `file.view` | Report the media images without alt text — metadata only, never binaries. |
| `report_locale_gaps` | `mcp.read` | `entry.view` | Report the entries missing a translation for a configured locale. |
| `report_stale_entries` | `mcp.read` | `entry.view` | Report the entries untouched for longer than the threshold — drafts and published. |
| `report_duplicates` | `mcp.read` | `entry.view` | Report duplicate entry titles and slug collisions within a collection. |
| `collection_overview` | `mcp.read` | `entry.view` | Count a collection's entries by status and locale. |
| `create_entry_draft` | `mcp.draft.write` | `entry.create` | Create a draft entry. The entry is born draft; creating never publishes. |
| `update_entry_draft` | `mcp.draft.write` | `entry.edit` | Update a draft entry — fields and/or body. A published target refuses; published content is never changed in place. |
| `create_page_draft` | `mcp.draft.write` | `page.create` | Create a page. Pages declare no publish state — the result reports status null (a page exists as soon as it is created). |
| `update_page_draft` | `mcp.draft.write` | `page.edit` | Update a page — title, fields and/or body. Pages declare no publish state; the result reports status null. |
| `set_translation_draft` | `mcp.draft.write` | `entry.create` | Set a translation draft: a locale variant born draft (the base is never touched) or an existing draft variant revised. A published variant refuses. |
| `set_media_metadata` | `mcp.draft.write` | `file.edit` | Set a media file's metadata (title, alt, description). The upload itself is never touched — metadata only. |

Every `tools/call` is audit-recorded (actor, tool, target — names and ids
only — result, timestamp) in `content/mcp_audit.jsonl`, the file the panel's
MCP activity view reads. Retention is a configured posture applied by an
explicit operator act (`cli/gestalt mcp:audit-prune`) — the boundary
(product surface vs. operator duty) is written in
[data-protection.md](data-protection.md). An MCP write never changes published content in
place: the resulting state is always draft, or the call refuses on a published
target by name. Publish, delete, trash, restore, file upload/move/delete,
structure changes and user/token administration stay human acts in the panel —
the absent-tools list in the catalog is normative and the battery carries it.

## Known gaps, stated plainly

- **Static analysis runs, and the baseline is the debt ledger.** PHPStan 2.4 at
  level 5 (`phpstan.neon.dist`, run as the `PHPStan` CI job and pinned by
  `tests/core/StaticAnalysisGateTest.php`); every type error the tree carries
  lives in `phpstan-baseline.neon` and that file only shrinks — a new error fails
  the run, a stale entry fails the gate test. What it paid for on its first run
  is listed in `changelog.md` (ARCH-01): `php -l` parses, it does not resolve
  types.
- **Method-body length is a gated debt ledger.** The rule is 50 lines per body;
  `tests/baselines/code-length.txt` is the debt — 35 entries at this writing (2026-12-16,
  largest `modules/content/src/entries/search-relevance.php::score` at 119). The count is
  checked both ways: a new long body fails the suite, and a listed body that came back
  inside the limit fails until its line is deleted — so the ledger only shrinks. Prose
  does not carry the numbers: the ledger sorts by size and the gate keeps it honest.
- **File-length debt is four entries, not nineteen.** The godfile campaign (board closed
  2026-12-12) emptied the old 19-file ledger; the 2026-12-15 merge wave grew four files
  back over the 600-line ceiling. `tests/baselines/file-length.txt` is the ledger —
  4 entries at this writing (largest `core/router.php` at 686); the ratchet refuses
  growth and stale entries, and each split rides its own PR like the campaign's did.
- **The panel's "max 30 lines per function" rule is a gate.** It got its baseline on
  2026-12-10: `tests/panelFunctionLength.test.js` over `tests/baselines/js-code-length.txt`
  — 128 entries at this writing, measured 2026-12-16 (largest
  `panel/js/blockMenu.js::initBlockMenu` at 309), same
  two-direction ratchet as the PHP ledgers.