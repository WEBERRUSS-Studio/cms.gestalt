# User Guide

For people who run the site: create content, keep it correct, undo mistakes.
No code and no server access assumed.

Current as of main `6c6d45b`, 2026-12-16. Screen names are the panel's own
labels, taken from `panel/index.php` and `panel/translations/en.json`.

## Signing in

Open `/panel/` in your browser and enter your username and password. The panel
is part of the site, so the address is your site's address plus `/panel/`.

- **Forgotten password:** there is no self-service reset. The site administrator
  changes it — in the panel under **Users**, or in the site's configuration file
  if the account cannot be reached at all.
- **Two-factor authentication:** there is none in v1 — accounts live in the site's
  configuration and there is no per-user secret storage yet, so 2FA waits for that
  design.
- **Signed out on its own:** sessions expire after a period of inactivity; sign
  in again. Nothing is lost: a draft you had typed stays in the editor until you
  leave the page.

## Where things are

The sidebar is grouped. **Content**: **Pages**, **Collections**, **Globals**,
**Files**, **Trash**. **Admin**: **Blueprints**, **Settings**, **Extensions**,
**Updates**, **Users**, **API Tokens**. At the top: the logo opens the
**Dashboard**, **View Site** opens the live site, a search box
(`Ctrl`/`Cmd` + `K` searches entries), and a dark/light switch.

## Keyboard operability

The panel is fully operable without a mouse. This is verified, not assumed —
every claim below is backed by the sweep and job evidence of QUALITY-52:

- **Every route.** Every registered panel route has been swept; every control
  on every screen carries an accessible name (21 screens, zero unnamed-control
  findings).
- **Every task.** Every editor and operation completes keyboard-only — pages,
  entries, blueprints, globals, translations, file upload, block reorder and
  the block picker, the image viewer, users, API tokens, the extension install
  path, site settings, password change, updates — each proven by completing it
  and reading the result back (22 completion jobs).
- **Every dialog.** Confirm, prompt, type-to-confirm, the shortcuts list, the
  block picker and the image viewer each move focus inside, keep Tab inside,
  close on Escape, and return focus to what opened them.
- **Shortcuts.** `Ctrl`/`Cmd` + `K` focuses the search, `?` lists the
  shortcuts, `Escape` closes dialogs, `Ctrl`/`Cmd` + `S` saves in editors,
  `Ctrl`/`Cmd` + `Z` goes back.

Hit-target sizes are measured against the WCAG 2.5.8 24px line. One class is
still below it — the blueprint editor's field-move buttons — and is recorded
as the designer's batch (it pairs with the token pass); every other target
either meets the line or carries the WCAG spacing exception.

## Content

### What a Markdown field supports

A page's or entry's content field is Markdown — a documented subset, and the
panel names it in the field help. Supported: headings (`#`–`######`), **bold**
(`**` or `__`), *italic* (`*` or `_`, bound to word boundaries — `entry_name`
stays an identifier), ~~strikethrough~~, `` `inline code` ``, links, images,
unordered lists (`-`), ordered lists (`1.`), and horizontal rules (`---`).

Not supported — these render as the text you typed: nested lists (a nested item
becomes a flat item of the same list), tables, blockquotes (`>`), and fenced code
blocks (a line of three backticks; only inline backticks exist). Raw HTML is
shown as typed, never rendered: a content field is Markdown, not an HTML field.
Links and images pointing at `javascript:` or `data:text/html` addresses are
refused at render time and appear as text, not as links.

### Embeds

The starter design's video block plays **YouTube** (privacy-enhanced,
`youtube-nocookie.com`) and **Vimeo** (`player.vimeo.com`) embeds. These are
the only embed origins the site's Content Security Policy admits into a
frame; an embed from any other origin is refused by the browser and the
block's link fallback stays visible. Embed origins are a declaration, not a
setting: a design package that renders an embed declares its hosts in the
package's manifest (`embed_hosts`), and the policy learns them from the
activated design packages — no core change, no site configuration.

### Pages

A page is a fixed part of the site — home, about, contact. Open **Pages**, pick
one, edit, save. A page's Markdown body is the content; the fields above it
(title, template, locale) come from its header. If a page is missing from the
list, it is missing on the server too — pages are files, and the panel lists
what exists.

### Collections and entries

A collection is a group of items that share a form: news, events, references.
Each item is an **entry**, and the form an entry fills in is its collection's
**blueprint**. Under **Collections** you see the collections and their entries.

- **Published vs draft.** An entry is only shown on the site when its status is
  published. A draft is visible in the panel and through a **preview link** — a
  signed link valid for 15 minutes, generated by the panel for that entry —
  never in the normal page listing. If the site shows an entry you did not
  expect, check its status before anything else.
- **Which preview is which.** The entry editor's **Preview in panel** button
  docks the real template render in a frame under the editor header — the same
  signed link, refreshed (re-signed) on demand. The external-link **Preview**
  button opens that same signed link in a new tab. The block editor's live
  preview is a client-side approximation of the blocks, not the template.
- **Scheduled publishing.** An entry can carry the status **scheduled** with a
  future `publish_at` date and time — collections that offer scheduling show the
  field; a collection without a `publish_at` field cannot schedule (the blueprint
  says so when you try). Until the moment passes, the entry stays hidden on the
  site like a draft, and the entry list shows a **scheduled** badge with
  “publishes {time}”. The switch to published happens on the site's scheduled
  task (`publish:scheduled`, run every few minutes by the host's cron) — so the
  badge shows the plan, and publication follows within that interval, not at the
  exact second. The operator runbook carries the cron half.
- **Dates matter.** Listings sort and filter by the entry's date. An entry with
  a future date will not appear among the recent ones.
- **Image focus.** When a site defines sized image presets, an image field's
  preview is clickable: one click marks the crop centre — the point kept when
  the site renders a cropped size of that image. Click again to move it;
  replacing the image clears it.

### Globals

**Globals** holds the values that belong to the whole site rather than to one
page — the strings a template repeats everywhere. Edit them there; the change
appears wherever the template uses them.

### Files

**Files** is the media list: upload a file, use it in a field, replace it later.
Images get a generated thumbnail automatically. Files are stored on the server
under the site's media folder, so a file that another editor already linked
should be replaced rather than deleted.

### Trash

Deleting puts content in **Trash**. From there you can restore it or remove it
for good. Restore first anyway: after a permanent delete the item is gone from
the panel, and while the software keeps one last snapshot of its content (a
revision is recorded before a destructive delete), getting that back is a job
for whoever has access to the server's files, not a button.

### Undoing a mistake

Saving an existing page keeps a revision of the version it replaces; entries do
the same as long as their collection has revisions on, which is the default
(`revisions: true` in the collection's blueprint). Open **History** from the
page or entry list to see the versions and go back to an earlier one. It is a
dialog over the list, not a tab inside the editor.

Every version carries a **What changed** button: it renders what changed
between that version and its neighbour — which fields were added, removed or
changed, and for long text the line-level diff — in both directions when both
neighbours exist; a second click collapses the region. **Restore** brings that
version back, and the confirm names the fields the restore would change
before you answer it.

If two people open the same page or entry, each session announces itself: the
second editor sees a banner — **“Being edited by {name} since {time}”** — with
a **Take over** button. The banner is a courtesy, not a lock: both can keep
typing. **Take over** ends the other session's claim explicitly (the break is
server-logged) and the banners update on both sides; it saves nothing and
discards nothing — so coordinate first, then take over. The last line of
defence is at save time:

If two people edit the same field, the second save to arrive does not silently
overwrite: it meets a **conflict dialog** that names the conflicting fields and
offers three answers — **Keep editing** (your changes stay; the fields carry a
warning mark that clears when you edit them), **Load their version** (your
unsaved changes are discarded, after a confirmation), or **Overwrite their
changes** (your version wins, with their state as the new base). In the page
editor, autosave pauses while a conflict is unresolved — the status line says
so — and resumes after a successful save or a reload. Fields only one person
touched still merge without a word; the dialog only appears when both writers
changed the same field.

## Languages

If the site has several languages, an entry has one file per language
(`my-article.md`, `my-article.de.md`). Language switching while editing is in the
editor. Every page and every entry carries a **translations view**: from
**Pages** or **Collections** it shows how each locale stands for that item, and
a missing translation is confirmed and created from there. A page in a language
that has no file falls back to the default language — that is why an empty
translation slot shows text in another language rather than nothing.

## The discovery path

Crawlers and readers get their way in through three router routes, all
toggleable per install in `site/config.php` (`seo` section):

- **`/robots.txt`** — always served: it allows everything but `/panel/` and
  `/api/`, and names the sitemap while the sitemap toggle is on. robots.txt
  itself is never the opt-out — it is the door that tells crawlers where the
  doors are.
- **`/sitemap.xml`** — every page and every **published** entry, with a
  `lastmod` from the content file and hreflang alternates for every available
  language (the same absolute-prefix rule the pages' own head carries). A
  draft never rides. Over `seo.sitemapPageSize` URLs (default 1000), the
  sitemap becomes an index and the pages ride `/sitemap-1.xml`,
  `/sitemap-2.xml`, …
- **`/{collection}/feed.xml`** — one Atom feed per collection: title, link,
  date and excerpt of every **published** entry, newest first, excerpt
  HTML-escaped. Protected content never leaks into a feed — the same posture
  the media layer keeps.

An opted-out install (`'seo' => ['sitemap' => false]`,
`'seo' => ['feed' => false]`) serves no sitemap and no feeds; the routes then
404 like any unknown path.

## Settings, users, tokens

- **Settings** — name, locales, and what templates may read. Only change what
  you came for; these values drive the frontend.
- **Users** — accounts, roles and what each role may do. A role restricts the
  API as well as the panel, so a "forbidden" answer in the panel is usually a
  role setting.
- **API Tokens** — tokens for programs that talk to the site. A token carries
  the permissions of its user; give each integration its own token so you can
  turn one off without touching the others. The list shows whose token each
  row is; a token bound to another account is marked. As an administrator you
  can **revoke any** token — the incident door when a credential leaks — but
  **rotate** stays with the token's owner: rotating someone else's token means
  creating a new one under their name, so the administrator path is revoke,
  then let that user mint a fresh token. Every revoke leaves an audit line
  naming actor, owner and the token id (never the secret). Changing a
  password is incident response too: it drops **all** of the account's API
  tokens (the answer names them) and signs out its other browser sessions —
  mint fresh tokens afterwards if the integrations should keep running.
- **Extensions** — turn add-ons on or off (the developer guide says what an
  extension is). Off means off: the add-on stops changing anything.
- **Updates** — check for a new version and apply it. An update is verified
  against signing keys the site operator pins (`CMS_UPDATE_TRUSTED_KEYS`), and a
  development checkout reports the channel instead of offering to update. That
  refusal is a deliberate safety gate, not a bug.

## The MCP editorial interface

An AI agent can work on the site under your own identity through the MCP
editorial interface: it authenticates with an API token bound to your account
and exercises only the permissions your role holds — the token never widens
what you may do.

- **What the agent may do.** Read the corpus — collections, entries, pages,
  globals, media and blueprints — and run analysis reports: missing fields,
  media without alt text, locale gaps, stale entries, duplicate titles. It may
  draft revisions: create or update entry drafts, page drafts, translation
  drafts, and media metadata.
- **What stays human.** Publishing, deleting, trashing, restoring, uploading,
  moving or deleting files, structure changes and user or token administration
  are not tools at all — they stay acts in the panel. An MCP write never
  changes published content in place: it creates a draft, or the call refuses
  on the published target by name.
- **Where drafts appear.** A drafted revision shows up as a draft in the entry
  or page editor, like any other draft. Review it and publish it in the panel;
  the agent never publishes on your behalf.
- **What the agent did.** The API Tokens page carries an *MCP activity* view:
  every tool call — who, which tool, against what, with which outcome — newest
  first, filterable by actor and tool. Never content bodies, never token
  material.
- **Minting the token.** API Tokens → Create, then check *MCP working token*:
  it fills the normed working scope and a 30-day expiry. The token stays bound
  to the user you choose in the form; rotate and revoke remain the usual token
  acts.

## Before going live

The site administrator runs a deployment preflight on the server before the
site is announced:

```bash
php cli/gestalt doctor --url=https://your-site.example/
```

It answers every check by name — the PHP version floor, required extensions,
the writable directories, the site configuration — and probes the server that
actually serves the site against the product's protected-path list: content,
drafts, credentials and the dependency inventory must be refused there. A
check that cannot reach the server is a failure, never a silent pass. Until
the preflight answers green, the site is not ready to announce.

## When something looks wrong

| What you see | What it usually means |
| --- | --- |
| A page you edited did not change on the site | The cache has not caught up: ask the administrator to flush it, or save the page again |
| An entry is missing from a listing | Not published, wrong date, or wrong language file |
| "Forbidden" in the panel | Your role does not allow that action |
| Panel asks to sign in again | Session expired |
| Site asks for a password before showing anything | A password gate extension is active — that is the site owner's decision |
| A field you expect is not in the form | The blueprint does not define it — that is a design/developer change, see the other guides |

Content is plain Markdown with a YAML header, and files are stored per item.
That is the recovery path: a text editor on the server can always read and fix
content, and every revision is kept as a file too.