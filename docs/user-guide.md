# User Guide

For people who run the site: create content, keep it correct, undo mistakes.
No code, no server access assumed.

Current as of main `dae05978`, 2026-12-07. Screen names are the panel's own
labels, taken from `panel/index.php` and `panel/translations/en.json`.

## Signing in

Open `/panel/` in your browser and enter your username and password. The panel
is part of the site, so the address is your site's address plus `/panel/`.

- **Forgotten password:** there is no self-service reset. The site
  administrator changes it — in the panel under **Users**, or in the site's
  configuration file if the account cannot be reached at all.
- **Signed out on its own:** sessions expire after a period of inactivity;
  sign in again. Nothing is lost, because a draft you had typed is still in
  the editor until you leave it.

## Where things are

The sidebar is grouped. Content group: **Pages**, **Collections**, **Globals**,
**Files**, **Trash**. Admin group: **Blueprints**, **Site Settings**,
**Translations**, **Extensions**, **Updates**, **Users**, **API Tokens**.
Top of the panel: **Dashboard**, **View Site**, a search box
(`Ctrl`/`Cmd` + `K` searches entries), and a dark/light switch.

## Content

### What a Markdown field supports

A page's or entry's content field is Markdown — a documented subset, and the
panel names it in the field help. Supported: headings (`#`–`######`), **bold**
(`**` or `__`), *italic* (`*` or `_`, bound to word boundaries — `entry_name`
stays an identifier), ~~strikethrough~~, `` `inline code` ``, links, images,
unordered lists (`-`), ordered lists (`1.`), and horizontal rules (`---`).

Not supported — these render as the text you typed: nested lists (a nested
item becomes a flat item of the same list), tables, blockquotes (`>`), and
fenced code blocks (a line of three backticks; only inline backticks exist).
Raw HTML is shown as typed, never rendered: a content field is Markdown, not
an HTML field.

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
  short-lived signed link the panel generates for the entry — never in the
  normal page listing. If the site shows an entry you did not expect,
  check its status before anything else.
- **Dates matter.** Listings sort and filter by the entry's date. An entry with
  a future date will not appear among the recent ones.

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
(`revisions: true` in the collection's blueprint). Open **Revision history**
from the page or entry list to see the versions and go back to an earlier one.
It is a dialog over the list, not a tab inside the editor. If two people edit
the same field, the last save wins — and the save that overwrote recorded what
was there before it, so the other version is in the revision history and can
be restored from there.

## Languages

If the site has several languages, an entry has one file per language
(`my-article.md`, `my-article.de.md`). Language switching while editing is in
the editor, and **Translations** shows how each locale stands across the site.
A page in a language that has no file falls back to the default language — that
is why an empty translation slot shows the text in another language rather
than nothing.

## Site settings, users, tokens

- **Site Settings** — name, locales, and what templates may read. Only change
  what you came for; these values drive the frontend.
- **Users** — accounts, roles and what each role may do. A role restricts the
  API as well as the panel, so a "forbidden" answer in the panel is usually a
  role setting.
- **API Tokens** — tokens for programs that talk to the site. A token carries
  the permissions of its user; give each integration its own token so you can
  turn one off without touching the others.
- **Extensions** — turn add-ons on or off (see the developer guide for what an
  extension is). Off means off: the add-on stops changing anything.
- **Updates** — check for a new version and apply it. An update is verified
  against signing keys the site operator pins (`CMS_UPDATE_TRUSTED_KEYS`), and a
  development checkout reports the channel instead of offering to update. That
  refusal is a deliberate safety gate, not a bug — see the developer guide.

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
