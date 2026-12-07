# 00 — Prime Directive (invariants)

Applies to **every** piece of code and **every** decision. Exceptions only via a decision record in `../decisions/`.

## Rules

1. **Vanilla first.** PHP core and panel frontend without a framework, without a build step. A new dependency only with a documented reason (PR + changelog).
2. **Zero-Debt.** Every task leaves the code no worse than it was found. Take the refactoring with you, do not defer it.
3. **Iron Loop.** Change → test → verify (HTTP + console errors) → commit. A task without verification is **not done**. (The canonized definition — applied to runtime: `robustness.md`, applied to failures: `debugging.md`.)
4. **Never trust input.** Every external value (request, upload, file, config) is sanitized/validated before use. Details: `security.md`.
5. **Humanly readable code.** No tricky one-liners, no deep nesting, no magic numbers. Readable names before brevity.

## Why

A flat-file CMS without a framework: the code is the product. Every layer has to stay readable and maintainable by one person — that is the maintenance budget (the release-readiness audit of 2026-09-09 § 4 measures it; that audit is a private workshop record, not shipped here).
