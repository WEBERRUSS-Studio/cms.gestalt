# QUALITY-13: One sanitising policy — repair the shipped path, delete the unreachable one

> **Priority:** 🔴 P0 | **Status:** ✅ Merged 2026-12-08 — branch `fix/quality-13-sanitizer-single-policy`, merge commit `322a1a1c` — the line had never been flipped; corrected 2026-12-10 against the board table
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `13795134`
> **Source:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md`
> findings F1, F2, F4 · decision
> [0034](../../decisions/0034-sanitising-policy-is-single-and-dependency-free.md)

`Sanitizer::html()` runs one of two policies, and the one it runs depends on a directory that
the repository does not control. HTMLPurifier is loaded from `vendor/ezyang/htmlpurifier/`
through a hard-coded `file_exists()` guard (`sanitizer.php:13-16`) while being declared in no
`composer.json`, no `composer.lock` and no `installed.json` (all measured 0 hits). A released
installation ships no `vendor/` at all (`bin/publish-paths.txt`), so the DOMDocument fallback is
the policy every third party and every release ZIP runs — silently, because `getPurifier()`
returns `null` and nothing reports which policy an installation is under.

The fallback has a defect. `_sanitizeDomNode()` unwraps a non-allowed element by moving its
children to the parent and then calling itself on the moved child (`:233`) — but the method
iterates a node's *children*, never the node itself. A moved-up element therefore skips the tag
check **and** the attribute check. Measured:

```
EIN  <p><div><div onclick="alert(1)">T</div></div></p>
B    <p></p><div onclick="alert(1)">T</div>

EIN  <picture><source src="javascript:alert(1)"></picture>
B    <source src="javascript:alert(1)">
```

Nothing is exploitable today only because the renderer escapes (`Str::markdown()` at `:195`) and
no shipped template echoes a field value raw. That is two accidents, not a control. This is P0
because a security control fails on every delivery line, not because a live hole is open.

## Subtasks

- [ ] 1. **Red test first**: `tests/core/security/SanitizerPolicyTest.php` asserting through the
      public `Sanitizer::html()` — no reflection — that no `on*` attribute and no
      `javascript:`/`vbscript:`/`data:` URL survives at nesting depth 2 and depth 5, and that an
      HTML comment never reaches the output. It must be red on the current tree, and the failure
      message must name the surviving node.
- [ ] 2. **Fix the unwrap**: one per-element function that decides dangerous / unwrap / filter for
      the node itself, then descends. The fix shape is already measured (audit § F3): every
      payload above dies at any depth, comments disappear, and legitimate content
      (`<strong>`, `<a href title>`) returns byte-identical. Watch the 50-line rule.
- [ ] 3. **Delete the unreachable policy**: remove `:13-16`, `getPurifier()`, and the dead
      `HTML.SafeIframe` / `URI.SafeIframeRegexp` / `HTML.Allowed` / `HTML.DefinitionID` block.
      Decision 0034. A host that still holds the orphan `vendor/ezyang/` directory must behave
      identically to one that does not — prove it by running the test twice, once with the
      directory renamed.
- [ ] 4. **Decide the allowlist instead of inheriting it.** One test case per element with a
      reason: `figure`, `figcaption`, `span`(+`style`), `abbr`, `cite`, `sub`, `sup`, `u`, `s`,
      `div`, `section`, `picture`/`source`, and the comment question. Both directions asserted:
      allowed stays, unlisted is removed *with* its subtree or unwrapped — pick one and say why.
      Precedent in the same file: `SVG_ALLOWED_ELEMENTS` (`:417`) and the subtree removal at
      `:516`.
- [ ] 5. **State the policy at runtime.** One line the operator can read (log line on boot, or
      a `Sanitizer::policy()` the test and the panel diagnostics can call) so a future
      divergence cannot hide the way this one did for months.
- [ ] 6. **Non-vacuity proof**: re-introduce the old call at `:233`, watch subtask 1 fail naming
      the payload, revert.

## Definition of Done

- [ ] `grep -rn "HTMLPurifier\|htmlpurifier" core api modules` → **0 hits**.
- [ ] The same test file passes with and without `vendor/ezyang/` present on the host.
- [ ] A tag/attribute census test exists: every allowed element and attribute is named there,
      and an unlisted element is provably removed.
- [ ] No stored content was rewritten; the change is in the code path, not in the data.
- [ ] Suite green, `bin/check-public-paths.sh` unchanged and green, panel E2E green
      (`95-security.spec.js` covers the escaping half).

## Notes

- The orphan directory is **host state**, not repository state — it cannot be deleted by this
  PR. It must be deleted on the dev host (and in `/opt/cms-vendor`, the CI image, if it is in
  there) as part of landing this; the test of subtask 3 is what proves the repository no longer
  cares.
- Content stored while the dev host ran HTMLPurifier keeps its old shape (`<span style>` kept,
  `figure` destroyed). This decision does not rewrite stored content; if a stored-value audit is
  wanted, it is its own row.
- Do **not** fix F2 by escaping at output time instead — that would put the guarantee in the
  template layer, where `Field::__toString()` (`field.php:110`) is deliberately raw.
- Related and separate: QUALITY-14 carries decision
  [0035](../../decisions/0035-content-field-is-markdown-not-html.md) — content fields stop calling
  `Sanitizer::html()`, so this repair has exactly one legitimate caller left
  (`core/request.php:361`). Land this first: an `html` field type before the unwrap fix is a live
  stored-XSS. QUALITY-09 (`composer audit`) gets cheap once the orphan is gone.
