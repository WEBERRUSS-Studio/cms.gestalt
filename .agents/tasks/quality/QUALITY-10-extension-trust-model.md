# QUALITY-10: State the extension trust model — upload is code execution

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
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

- [ ] 1. **Write a "Trust model" section** in the extensions documentation (the shipped
      `extensions/` README or the extension feature doc, whichever is the canonical reader
      path) with three sentences: upload = code execution; capabilities are the admin's
      capabilities; there is no sandbox and none is promised.
- [ ] 2. **Put the same sentence on the panel upload screen** — the place where the act
      happens, not only the place where it is documented.
- [ ] 3. **Cross-link it from `AGENTS.md` § Extensions System** so an agent reading the
      install path sees the boundary before it writes an installer.
- [ ] 4. **Do not build a sandbox.** If one is ever wanted, it is a new decision with its
      own threat model (PHP process isolation, capability drop), not a doc task.

## Definition of Done

- [ ] The trust model is stated in the canonical extension docs and on the upload screen.
- [ ] `AGENTS.md` links to it.
- [ ] No code change beyond copy; no capability is claimed that does not exist.

## Notes

- This is a documentation row, not a security fix. The security position is already the
  correct one for the product: the admin is the trust root.
- Keep the wording short. A paragraph that sounds like a legal disclaimer will be skipped;
  one sentence that says "an extension can do anything the admin can" will not.
