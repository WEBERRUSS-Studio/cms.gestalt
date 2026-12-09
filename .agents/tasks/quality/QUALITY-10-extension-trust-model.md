# QUALITY-10: State the extension trust model — upload is code execution

> **Priority:** 🟡 P2 | **Status:** 🟡 In progress (branch `docs/quality-10-extension-trust-model`, PR → `main`)
> **Created:** 2026-12-07 | **Evidence base:** `AGENTS.md` § Extensions System, Decisions
> 0006 and 0031 § 5 — ZIP upload is the only install path, the marketplace is deleted
> **Source:** second architecture pass, 2026-12-07

"No marketplace" removes the discovery and rating surface, and that is the right call for
this project. It does not remove the trust question: installing an extension means unpacking
PHP into `extensions/` and loading it in-process. A malicious or buggy extension runs with
the web user's privileges — it is equivalent to a malicious admin, not to a sandboxed
plugin. Today that is implicit in the code and in the decision records; it is not stated
where an operator or a future maintainer will read it.

## Subtasks

- [x] 1. **Write a "Trust model" section** in the extensions documentation (the shipped
      `extensions/` README or the extension feature doc, whichever is the canonical reader
      path) with three sentences: upload = code execution; capabilities are the admin's
      capabilities; there is no sandbox and none is promised. — `docs/developer-guide.md`
      § Extensions, new rule "Upload means execution" (there is no shipped `extensions/README`
      — the guide is the canonical reader path, and it carries the install-path rule the new
      sentence attaches to).
- [x] 2. **Put the same sentence on the panel upload screen** — the place where the act
      happens, not only the place where it is documented. — `extension.upload_confirm` (en +
      de) now names it at the confirm moment: same dialog, same buttons, copy only.
- [x] 3. **Cross-link it from `AGENTS.md` § Extensions System** so an agent reading the
      install path sees the boundary before it writes an installer. — new "Trust boundary
      (QUALITY-10)" bullet naming the guide, the confirmation, and the guard test.
- [x] 4. **Do not build a sandbox.** — none built; the sentence says plainly there is none.

## Definition of Done

- [x] The trust model is stated in the canonical extension docs and on the upload screen.
- [x] `AGENTS.md` links to it.
- [x] No code change beyond copy; no capability is claimed that does not exist. —
      diff: one docs bullet, two translation values, one AGENTS bullet, one new test,
      board rows. `tests/core/ExtensionTrustStatementTest.php` keeps all three places honest.

## Notes

- This is a documentation row, not a security fix. The security position is already the
  correct one for the product: the admin is the trust root.
- Keep the wording short. A paragraph that sounds like a legal disclaimer will be skipped;
  one sentence that says "an extension can do anything the admin can" will not.
