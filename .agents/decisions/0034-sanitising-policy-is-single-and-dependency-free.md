# 0034 — The HTML sanitising policy is single, and it carries no dependency

**Date:** 2026-12-07
**Status:** accepted
**Deciders:** user (chose the policy) + agent (measurement and record)
**Related:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md`
(findings F1, F2, F4), [0031](0031-name-the-layers-core-modules-extensions.md) (Core is
mechanics), [0029](0029-public-source-history-is-a-filtered-branch.md) /
[0025](0025-release-ships-what-git-tracks.md) (what a release contains),
QUALITY-13 (`.agents/tasks/quality/QUALITY-13-sanitizer-single-policy.md`),
`.agents/memory/htmlpurifier-orphan-in-vendor-switches-the-security-policy.md`

## Context

`core/security/sanitizer.php` has carried two sanitising policies at once. Policy A is
HTMLPurifier, configured at `:61-115`, loaded through a hard-coded path into
`vendor/ezyang/htmlpurifier/` guarded by `file_exists()` at `:13-16`. The package is declared
nowhere: not in `composer.json`, not in `composer.lock`, not in `vendor/composer/installed.json`
— all measured 2026-12-07. It exists only as an orphan directory in the dev host's gitignored
`vendor/`, which every task worktree inherits through the `ln -s <main>/vendor .` boot step.
Policy B, the DOMDocument fallback (`:151-300`), is therefore what a clean `composer install`
and every release ZIP run, since `vendor` is in no scope of `bin/publish-paths.txt`.

Measured consequences: the two policies disagree on 11 of 23 probed inputs; parts of policy A's
own configuration are dead (the `iframe` allowance is contradicted by `HTML.Allowed` and
`$dangerousTags`; `figure`/`figcaption` are listed but removed under the XHTML 1.0 Strict
doctype); and policy B has an unwrapping defect at `:233` that lets an `on*` handler and a
`javascript:` URL survive into stored content. The product has zero runtime dependencies by
decision and by `composer.json`.

## Decision

**One policy.** HTMLPurifier and its hard-coded loader are removed from Core; the DOMDocument
path becomes *the* policy — after its unwrapping defect is fixed and its allowlist is decided
deliberately rather than left as a side effect. The sanitizer ships no third-party dependency,
and the policy that CI tests is the policy that a released installation runs.

## Consequences

- **The dev host and every worktree change behaviour.** Any host carrying the orphan `vendor/`
  directory sanitises differently than it does today; after this decision, the difference is
  gone rather than hidden. The orphan directory itself is host state, not repository state, and
  is deleted on the dev host as part of the work (it cannot be deleted from a commit).
- **Content written under policy A may change meaning.** Anything a host stored while HTMLPurifier
  was active (e.g. `<span style>` kept, `figure` destroyed) stays stored as-is; the decision does
  not rewrite existing content. A stored-value audit is out of scope for the fix and belongs to
  QUALITY-13's allowlist subtask.
- **A widened, decided allowlist, not today's accidental one.** `figure`, `figcaption`, `span`,
  `abbr`, `cite`, `sub`, `sup`, `u`, `s`, `div`, `section` and `picture` each get a yes/no with a
  reason, in the test. The SVG path in the same file is the precedent: a `private const`
  allowlist plus structural subtree removal (`sanitizer.php:417`, `:503-531`).
- **QUALITY-09 becomes cheap.** With the orphan gone, `composer audit` covers dev tooling only;
  the runtime surface stays empty, which is the property this decision protects.
- **Nothing here licenses an `html` field type.** `Field::html()` returns a stored string raw for
  any type that is not `markdown`/`content`. The separate question of whether editors may write
  HTML in a content field was answered on the same day by
  [0035](0035-content-field-is-markdown-not-html.md): they may not, and `Sanitizer::html()`
  leaves the content paths — this decision keeps the one caller that asks for it explicitly
  (`core/request.php:361`) and repairs that policy.

## Alternatives (briefly)

- **Declare HTMLPurifier** (`composer require`, pin it in `composer.lock`): rejected — it would be
  the product's first runtime dependency and it would still be missing from the release ZIP until
  the 0029/0025 allowlist changes, so the divergence would survive, just documented.
- **Keep both, differential test:** rejected for now. It is only worth its cost if policy A is
  actually wanted; F4 of the audit shows that would first mean making `figure`/`figcaption` and
  the iframe configuration real, which is more work than deciding the allowlist once.
