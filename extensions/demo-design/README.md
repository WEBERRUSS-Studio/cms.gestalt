# Demo Design

The shipped reference for what a design extension is in cms.gestalt: **an
extension that declares a template directory** — v1.3 TASK-14, Decision 0031,
named by the design-extension vocabulary. There is no third package kind, no `designs/`
install root and no DesignManager: the manifest carries

```json
"templates": "templates"
```

and Core resolves `template.file` through it — every frontend render (page,
collection, entry) asks `Router::templateFile()`, and an activated package
with a declared directory may answer `{name}.php` from its own tree. No
package code is involved (Decision 0010: config delivers the behavior).

A WordPress theme corresponds to a design extension in cms.gestalt — with one
difference of scope: the design extension is the site's designed presentation
layer (templates, package-served CSS/JS/assets, optional `template.file`
hook logic), not a skin swapped over templates it does not ship.

## Anatomy

```
demo-design/
├── extension.json      # "templates": "templates" — that's the whole wiring
├── templates/
│   └── news-item.php   # overrides site/templates/news-item.php when active
└── css/
    └── design.css      # served from the package dir — extensions/* (except
                        # runtime/) are web-servable by the shipped rules
```

## Activating

Extensions page → Demo Design → Activate (per Decision 0059 the lifecycle
lives on the operator channel: `cli/gestalt ext:activate demo-design`). While
active, every news entry renders through this package (look for the
`Demo Design` badge); deactivate and the site template answers again.
Deactivated packages are inert — the switch contract holds for design
extensions like for every extension.

## Writing your own design extension

1. Copy this directory, rename the slug.
2. Put `{template}.php` files in `templates/` — the names are the ones the
   content uses: page templates (`about`, `home`, …), collection listings
   (the collection's `template:`), entry partials (the `entryTemplate:`).
3. Template scope is unchanged: page templates get `$page`, collections get
   `$collection` and `$entries`, entries get `$collection` and `$entry` —
   plus the global helpers (`e()`, `url()`, `component()`, `__()`, …).
4. Ship css/js anywhere in the package and reference them with
   `url('extensions/<slug>/…')`.

A package may also listen to the `template.file` filter with code
(`"hooks": {"template.file": "hooks/template-file.php"}`) for logic a
directory cannot express; the declared directory is consulted last, config
over code.
