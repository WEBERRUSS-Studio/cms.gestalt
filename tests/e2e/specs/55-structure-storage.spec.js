/**
 * Usage scenario: what a structure field leaves on disk, measured where the
 * claim actually lives — the transport, not a unit test.
 *
 * Why this file exists (QUALITY-25 subtask 5): the `=== field` format had two
 * writers. `Entry::renderFields()` stored nested data as JSON;
 * `Content::renderFields()` — the writer behind every `Page::save()` — imploded
 * every array, so a structure field saved through the page endpoints came out as
 * the literal `Array, Array` while the endpoint reported success.
 *
 * The reason no PHPUnit test could see it is the reason this spec does: the
 * panel posts through `FormData`, which JSON-stringifies every array, so a unit
 * test only ever sees the string shape. A JSON request body delivers a real
 * array — that is the path where the writer's array branch fires
 * (the panel-array-fields-travel-as-JSON memory record, ops zone).
 *
 * Contract: `/api/pages/create.php` + `/<NN>.<slug>/_fields.yml` (the endpoint
 * writes the default blueprint); `/api/pages/update.php` takes `_slug` plus the
 * blueprint fields and stores them through `Page::save()`; the page file is
 * `<INSTANCE_DIR>/content/<NN>.<slug>/index.md` in the suite's own instance, so
 * the bytes can be read instead of inferred.
 */

const fs = require("fs");
const path = require("path");
const { test, expect } = require("../fixtures");
const cfg = require("../lib/config");

const SLUG = "e2e-structure-storage";
const CONTENT_DIR = path.join(cfg.INSTANCE_DIR, "content");

/** The page directory the endpoint created, found the way a reader would. */
function pageDir() {
  const match = fs
    .readdirSync(CONTENT_DIR)
    .find((name) => name.endsWith("." + SLUG));
  expect(match, `no directory for ${SLUG} under content/`).toBeTruthy();
  return path.join(CONTENT_DIR, match);
}

test.describe("Structure storage", () => {
  test("a page save carrying nested structure data leaves JSON on disk", async ({
    api,
    sweep,
  }) => {
    const created = await api.post("/api/pages/create.php", {
      slug: SLUG,
      title: "Structure storage",
      template: "default",
      content: "Precondition for the storage claim.",
    });
    expect(created.status, JSON.stringify(created.body).slice(0, 200)).toBe(
      201,
    ); // /api/pages/create.php answers Created
    sweep.push(async () => {
      await api.post("/api/pages/delete.php", { _slug: SLUG });
    });

    // The default blueprint the endpoint writes has no structure field, so the
    // spec declares one in the instance — setup, not the claim.
    const dir = pageDir();
    const fieldsFile = path.join(dir, "_fields.yml");
    const existing = fs.readFileSync(fieldsFile, "utf8");
    fs.writeFileSync(
      fieldsFile,
      existing + "  blocks:\n    type: structure\n    label: Blocks\n",
    );

    // Decision 0063: the update door requires the version pair the writer
    // loaded. The claim is read AFTER the blueprint change above, so the
    // declared set it is computed over includes the new `blocks` field — the
    // same order the panel follows (load record, then save).
    const loaded = await api.get(`/api/pages/show.php?slug=${SLUG}`);
    expect(loaded.status, JSON.stringify(loaded.body).slice(0, 200)).toBe(200);
    const claim = {
      version: loaded.body.data?.version ?? loaded.body.version,
      field_versions: loaded.body.data?.field_versions ?? loaded.body.field_versions,
    };
    expect(typeof claim.version).toBe("string");
    expect(claim.field_versions).toBeTruthy();

    // A JSON body: Playwright serialises an object as JSON, which is how an API
    // client (not the panel) delivers a structure field — as a real array.
    const blocks = [
      { id: "hero", heading: "First" },
      { id: "cta", heading: "Second" },
    ];
    const saved = await api.post("/api/pages/update.php", {
      _slug: SLUG,
      title: "Structure storage",
      template: "default",
      blocks,
      ...claim,
    });
    expect(saved.status, JSON.stringify(saved.body).slice(0, 300)).toBe(200);

    // The claim, at the layer the bug lived in: bytes on disk.
    const bytes = fs.readFileSync(path.join(dir, "index.md"), "utf8");
    expect(
      bytes,
      "the structure field must not be written as `Array`",
    ).not.toMatch(/^=== blocks\nArray/m);
    expect(bytes).toContain("hero");
    expect(bytes).toContain("cta");

    // And it round-trips through the same endpoint: the blocks come back as
    // blocks, which is what the panel's structure widget reads.
    const show = await api.get(`/api/pages/show.php?slug=${SLUG}`);
    expect(show.status, JSON.stringify(show.body).slice(0, 200)).toBe(200);
    const stored = show.body.data?.content?.blocks;
    expect(
      typeof stored === "string" ? JSON.parse(stored) : stored,
      "the saved structure must read back as the two blocks that were sent",
    ).toEqual(blocks);
  });
});
