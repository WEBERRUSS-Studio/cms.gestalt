# cms.gestalt

**A design-driven, agent-oriented CMS foundation.**

cms.gestalt is an open-source, lightweight flat-file CMS developed by
**WEBERRUSS Studio** — a design practice for progressive thinking, technology
and open culture.

Instead of adapting your design to the limitations of existing tools, develop
the tools your design demands.

Built around a decoupled core, modules and extensions, cms.gestalt provides a
foundation for developing bespoke digital experiences — without the overhead
of a comprehensive plugin ecosystem. Explicit architectural boundaries,
automated tests and dedicated agent instructions keep project-specific
extensions structured and maintainable.

A key focus is the workflow from design to code: read the design from **Penpot**
or **FigCraft** — the two tools the shipped skill is actually verified against —
measure its values instead of estimating them, and check the rendered result
against the source. The workflow itself is source-agnostic and committed to this
repository as a skill
([`.agents/skills/design-to-cms-gestalt/`](.agents/skills/design-to-cms-gestalt/SKILL.md)),
including iterative refinement through design feedback and board comments.

Designed for developers and designers comfortable working with coding agents:
the method assumes a harness, not a particular one — it is the same workflow in
any of them. The project also explores local open-weight models as part of a
more flexible and independent development setup.

The project is under active development and is being tested through the
implementation of the WEBERRUSS Studio website.

Rather than treating technology as a fixed toolset, cms.gestalt approaches it
as a material for design: something to understand, develop and shape around
the needs of each project.

**Open source · MIT License · Work in progress**

---

cms.gestalt is a content management system without a database. Content is plain
Markdown and YAML, the engine is plain PHP, and the path from URL to rendered
page is short enough to read in one sitting. It is a deliberate answer to the
complexity of modern content management: fewer moving parts, no framework to
outlive, no schema to migrate, no abstraction layer between you and your data.

**Performance is measured, not claimed.** On the reference machine, an anonymous
page render completes in ~3 ms (median of 5), the panel's document in ~1 ms
warm, and a global search over a 300-entry fixture scores in 7.6 ms warm (105.9 ms
cold, including the content scan) — the method, the full table and the reproduction
command (`php bin/perf-report.php`) live in
[`docs/performance.md`](docs/performance.md). The scale ceiling is enforced in CI
by [`tests/core/ScaleTripwireTest.php`](tests/core/ScaleTripwireTest.php).

The core stays decoupled on purpose — it knows no module, and
`tests/core/CoreBoundaryTest.php` is what keeps that true. Everything that grows
does so in two layers above it — **Modules** and **Extensions** — so the
foundation can stay stable while the system is extended, by hand or by an agent,
against standards the repository itself carries.

## What it is for

Small to mid-sized projects where flat-file simplicity wins: portfolio sites,
editorial, documentation, company sites, and client work where the content has
to outlive the software that edited it. Because content is Markdown and YAML, it
is never trapped — it opens in any editor, diffs in git, and moves to another
system without an export step. Where a project genuinely needs a database, the
architecture takes it as an extension hook rather than as a core dependency.

## Principles

- **Vanilla-first.** No framework in the engine, none in the panel. A framework
  is a dependency with a breaking-update cycle and a stream of third-party debt
  attached. The panel is Vanilla JavaScript with no build step: what ships is
  what is written.
- **First-party building blocks.** No off-the-shelf marketplace packages — the
  project does not operate a marketplace at all. Extensions are written for this
  architecture and integrated properly instead of bolted on.
- **Headless by nature.** Content is stored decoupled from presentation, so any
  frontend can consume it — the shipped templates are one consumer among others,
  and the REST API is another.
- **Total transparency.** The architecture is legible: a request can be traced
  from the URL through routing to the final HTML without passing through layers
  of generated indirection.

## Architecture: three pillars

**Decoupled core. Agentic extension.** The structure enforces the open-closed
principle: the system is open for expansion through new modules and extensions,
and closed to modification inside the foundation.

| Pillar | Directory | Role |
| --- | --- | --- |
| **Core** | `core/` | The foundation: file parsing, routing, discovery, registry, the event bus. It does not know about any feature domain. |
| **Modules** | `modules/` | Feature domains — a blog, a newsletter, an auth flow. Each module co-locates its data model, routes, content structures and helpers in one directory, so a change in one domain cannot quietly break another. |
| **Extensions** | `extensions/` | Behaviour that hooks into existing flows through events and hooks (inversion of control): an SEO check on save, automatic alt-tagging, a deploy step. No standalone domain of its own. |

**Agent safety is a property of this shape.** If an agent only ever writes inside
`modules/` and `extensions/`, the blast radius of a mistake is bounded by the
sandbox the architecture provides, and the context it needs to work is one
directory rather than the whole tree.

**The design layer.**

Your design is a layer of its own, and it sits beside the three pillars — not
inside them.

- **It ships as packages.** `site/` is your overlay: fields, fonts, JS,
  translations, and any template or component you deliberately override. The
  design itself is a package — `default-design` arrives with 16 templates,
  7 components and over 4 000 lines of CSS; `demo-design` is a starter.
  Templates react to content and carry no logic of their own; switch the
  package off and you land on Core's no-template state. The design is the
  presentation, nothing more.
- **It runs on tokens, not literals.** Spacing, colour and type come from
  design tokens — the spacing ladder and ~50 custom properties in
  `default-design/css/base.css`. Change one token and the whole visual language
  moves with it. The panel's own chrome is held to the same rule.
- **It resolves in one rule.** A template or component resolves: your `site/`
  override first, then the active design packages in activation order, then the
  core default. Nested calls follow the same chain. No exceptions, no special
  cases.
- **It is guarded at the server.** Package templates are not web-reachable —
  the shipped Apache and nginx configs deny them exactly as they deny `site/`.
  And you can render the live site through a design package that isn't even
  active, over a signed, expiring preview link.
- **It is built with you, not for you.** The design-to-code workflow is a
  shipped skill that reads measured values straight from Penpot or FigCraft
  boards — no estimating. And `docs/designer-guide.md` is written for designers
  who never touch PHP.

**Where this stands today** (measured 2026-12-14): all three pillars are built and
shipped. The Core (`core/`) carries the mechanics — parsing, routing, discovery,
the event and hook registry with its `{domain}.{action}` naming — plus the runtime
of both package layers, and names no package. `modules/` holds the feature domains
(`content`); `extensions/` holds the hook behaviour and the shipped
design packages (`default-design`, `demo-design`, `hello-world`, `img-alt`,
`mcp`, `password`, `protected-media`, `webhooks`) —
installed at the command line (`cli/gestalt ext:install`,
`ext:list`, `ext:activate`, `ext:deactivate`, `ext:preview`, `ext:remove`) —
the panel carries status and per-extension settings, not the lifecycle
(Decision 0059) —
attached through hooks, inert while deactivated.
The separation is enforced by a test (`tests/core/CoreBoundaryTest.php`), not by
prose; what is still open is named in the Roadmap section below.

**One install per site is the multisite answer.** A site is a directory: code
is shared, content and site configuration live per install, and the update
channel and `doctor` keep N installs honest — a staging install is the sibling
answer for verifying before production. Multisite inside a single install
(per-site panels and users over install-level content constants) is a
redesign, not a feature, and it is not on the roadmap.

**The size ratchet is measured, and it still has debt on it.** The 600-lines-per-file
ceiling (`tests/core/FileCohesionRuleTest.php`, which reads the ceiling from
`AGENTS.md` so document and gate cannot drift) was armed on 2026-12-08, when the
largest first-party source file was `panel/js/app.js` at 11,155 lines.
That file measured 414 lines when it left the debt list and reads 448 today — it
grew after leaving, which is allowed (re-measured 2026-12-16).
The ledger — `tests/baselines/file-length.txt` — names the files still owed and
tracks them by line count; four files were listed at this writing (issue #486
re-counted it; prose no longer carries a stale subset). A ratchet that reports
empty would be worth less than one that names what is still owed.

## How it is developed

cms.gestalt is built through a standing partnership between a human designer and
AI agents, and the method is part of the product:

- **The knowledge layer comes first.** Architecture rules, decisions and project
  memory are committed alongside the code, so an agent acts on committed project
  knowledge instead of a transient conversation. Designers hold decision
  authority over the visual language; agents translate that intent into code
  against measured values.
- **The integrity loop.** No change is accepted without proof: the failing test
  is written before the implementation, and the suite — PHPUnit for PHP, Jest
  for panel JS, Playwright for the panel end to end — is the contract. The public
  repository carries the whole suite and the CI definition, so this is checkable
  by anyone who clones it.
- **Continuous correction.** What a task teaches is written back into the
  project's records, so the system's knowledge compounds instead of evaporating
  with the session.
- **Guides per role.** [`docs/`](docs/) carries a user guide, a designer guide
  and a developer guide, each written for someone who has never seen this
  codebase. Where a
  guide and the code disagree, the code wins and the guide is a bug.

## Capabilities

**Content.** Flat-file storage in Markdown and YAML; collections with blueprint
field definitions (`_config.yml`) that generate the editing form; pages with
hierarchy and a configurable homepage; block-style composition of complex layouts
from predefined structural elements; entry lifecycle with publish states, tagging,
soft delete and full revision history; native multi-locale content with locale
switching; search across the content base.

**Administration.** A responsive Single-Page panel in Vanilla JS with client-side
routing, dark mode, a blueprint editor for designing content structures, a media
browser with thumbnail generation and drag-and-drop uploads, user management with
role-based permissions, activity log and dashboard.

**Technical.** Zero framework dependencies; CSRF protection, rate limiting,
security headers, strict path validation and output encoding; atomic content
writes so a concurrent save or a crash cannot corrupt a file; runtime cache with
explicit invalidation; file-based so backups are a directory copy.

**Deployment.** Runs on any standard web server. Routing needs no rewrite rules —
every URL maps to a real file on disk — and the shipped `.htaccess` and
`nginx.conf` carry the deny rules that keep content, configuration and the
dependency inventory from being served as plain text. Subdirectories are
supported; the base path is detected.

The full feature list, by role — editor, designer, developer, operator,
integrator, agent — is catalogued in [`docs/features.md`](docs/features.md).

## Tech stack

| Component | Technology |
| --- | --- |
| Backend | PHP 8.3+ (strict types, PSR-12) — the CI matrix executes 8.3 (the floor) and 8.4 |
| Storage | Flat files: Markdown + YAML |
| Frontend | Pure PHP templates |
| Admin panel | Vanilla JS (ES6+), no build step |
| API | REST, session or token authenticated |
| Verification | PHPUnit, Jest, Playwright — test-first |

**One identity, one place.** The product is **cms.gestalt**. The Composer
package keeps the name `gestalt/cms`: a package name is an ecosystem
identifier — Packagist, every install's lockfile, every `composer require`
line — not the market name, and renaming it is an ecosystem-visible act; the
inversion stays a named future path, not a surprise. The npm name `cms.gestalt`
holds the panel's JavaScript test tooling only — the package is `private: true`
and is not a distribution channel. The studio's home is
**[weberruss.studio](https://weberruss.studio)**; signed updates come from
[GitHub Releases](https://github.com/WEBERRUSS-Studio/cms.gestalt/releases).

## Requirements

- **PHP 8.3+**, minimum constraint in `composer.json`. `mbstring` is expected — a few
  helpers fall back to byte lengths when it is missing, so text handling degrades rather
  than fails. **`gd` is optional** and only affects media: without it (or without JPEG
  support inside it) the thumbnail is skipped and the original file is kept.
- **A web server**: Apache, nginx, Caddy — or the PHP built-in server for
  development and verification.

## Installation

1. **Build and deploy the generated artifact** from a clean source checkout:
   ```bash
   bash bin/build-release.sh --deployment-dir
   ```
   `--deployment-dir` without a value uses `dist/public/`; without the option,
   the build remains ZIP-only. For a **new installation**, upload and extract
   `dist/public/` into the intended
   web-server directory. The source checkout is development input, not the
   deployment payload. `dist/` is generated, gitignored output: do not edit or
   commit it. For an **existing installation**, do not extract the complete
   artifact over it; follow the non-destructive procedure in
   [Generated deployment artifact](docs/operator-runbook.md#generated-deployment-artifact).
2. **Create and set permissions** for the writable directories: `content/` and `uploads/`
   ship in the tree; create `.backups/` and `.cache/` first with
   `mkdir -p .backups .cache`, then include all four when you set permissions.
3. **Configure the site.** Copy `site/config.example.php` to `site/config.php`
   and set the site settings and the admin credentials. `site/config.php` holds
   password hashes: it is gitignored and must never be committed.
4. **Open the panel** at `/panel/` and log in.
5. **Run the preflight before announcing the site:**
   ```bash
   php cli/gestalt doctor --url=https://your-site.example/
   ```
   It answers every check by name — PHP floor, `mbstring`, the writable
   directories, the site config — and probes the server that actually serves
   the site with the product's protected-path list. A check that cannot reach
   the server is a failure, never a silent pass. Without `--url` it checks the
   shipped configs at file level and prints the instruction to probe. A dev
   stand-in — `php -S localhost:8080 router.php`, the shipped router mimics
   Apache's routing — answers the live legs against localhost, but `php -S`
   does not read `.htaccess`: the path-protection probe goes red there, and
   red against a dev server is not a production finding.
6. **How this install gets its fixes, on day one:** the **git-deploy path**
   under [Update](docs/operator-runbook.md#update) is the primary update path for `0.1.0`; the signed
   channel debuts with its trust anchor, its first signed artifact and its
   operator drill (decision
   [0072](.agents/decisions/0072-the-010-update-story-git-deploy-primary-channel-promised.md)).

## Server configuration

- **Apache**: works out of the box through the shipped `.htaccess`.
- **nginx**: the shipped `nginx.conf` is required, not optional — it carries both
  the routing fallback and the deny rules. A default nginx serves `content/`,
  `.env` and the dependency inventory as readable text.
- **Verify against the running server** rather than trusting the config file: the
  release process probes files *inside* protected directories, because a directory
  that answers 403 while a file inside it answers 200 is the failure that hides
  itself.

## Content structure

Content lives in **collections**: a directory holding one blueprint
(`_config.yml`) and one file per entry. Every content file is YAML
frontmatter — fields in a `---` fence, the Markdown body after it:

```markdown
---
title: My First Post
status: published
---
This content is written in **Markdown**.
```

(The body is the `content` field; a file without the fence at byte 0 carries
no fields. Content written by older versions used a `=== field` block format —
`php cli/gestalt content:migrate` converts it, the window documented in the
[developer guide](docs/developer-guide.md).)

Translations are sibling files by locale (`my-first-post.de.md`,
`my-first-post.en.md`); page trees use an ordered prefix (`00.landing/`).

## Roadmap

Deliberately short — a capability earns a place by serving the shape above. The
three layers described in the architecture section are **built**: the `modules/`
domains and the `extensions/` layer exist, and their separation is enforced by a
test rather than by prose. What is in flight, undecided, or named as *not* coming
is in [roadmap.md](roadmap.md), which carries the cost of each open decision
instead of a wish list.
**MCP** (Model Context Protocol) as an editorial companion to the
REST API was decided on 2026-12-11 and is built: scoped to draft writes and
read-only analysis for editors, token per user bound to the panel role,
publishing left to humans in the panel, templates and structure out of scope —
the decision is recorded ([0056](.agents/decisions/0056-mcp-is-an-editorial-interface.md))
and the tool catalog normed
([docs/mcp-tool-catalog.md](docs/mcp-tool-catalog.md)); the user and developer
guides describe the shipped surface.
Notable changes are recorded in
[changelog.md](changelog.md); contributing is described in
[CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT — see [LICENSE](LICENSE). Third-party works that ship inside this repository
(fonts, vendored panel bundles) and their licenses are listed in
[THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
