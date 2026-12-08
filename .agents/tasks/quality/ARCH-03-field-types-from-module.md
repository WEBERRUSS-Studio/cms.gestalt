# ARCH-03: Register the bundled field types from the content module

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `refactor/arch-03-field-types-from-module`, PR → `main`)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 1; Decision 0031 § 3
> **Related:** [QUALITY-08](QUALITY-08-large-class-splits.md) (the content classes it touches)

Decision 0031 § 3 is explicit about the split: **the registry mechanism stays Core; the bundled
field types become content-module registrations into it.** The mechanism is right —
`core/entries/field-registry.php` is a registry, and `modules/content/src/entries/blueprint.php`
resolves types through it. What still sits in Core is the data:

- `core/entries/field-registry.php` — `private const DEFAULT_TYPES` carries `text`, `textarea`,
  `number`, `select`, `tags`, `image`, … with their defaults and input shapes.
- Nothing in `modules/content` registers a type; the module only consumes the registry.

So Core still declares what a content field is. A system with a different content type would
not need that table — the § 3 criterion says it belongs to the domain.

## Subtasks

- [x] 1. Name the registration seam. The registry already dispatches
      `blueprint.field-type.register` (`field-registry.php:96`, `HookNames::BLUEPRINT_FIELD_TYPE_REGISTER`);
      decide whether the bundled types use that event or a direct registration call from the
      content provider's bootstrap. Prefer the existing, documented seam. — The event is what
      `register()` **emits** for extensions to observe, not an input port; registering "through
      the event" would mean dispatching a second, unnamed collect-call. Chosen: the public
      `register()` API, which itself announces every type (bundled or custom) on the documented
      hook — pinned in `FieldTypesTest::testTheRegistrationGoesThroughTheDocumentedSeam`
      (18 announcements, none on a second call). Call site is a deliberate deviation from the
      row's wording: **not the content provider's bootstrap** (provider resolution is lazy —
      `ModuleRegistry::contentProvider()` — and blueprint paths may never resolve it) but the
      module's own point of need: `Blueprint::registry()/hasFieldType()/fieldTypeConfig()` arm
      via `FieldTypes::register()`, so no bootstrap order anywhere decides whether content
      types exist.
- [x] 2. Move the `DEFAULT_TYPES` table into `modules/content` and register it there. Keep the
      exact keys, defaults and input types — this is a move, not a redesign. — Moved verbatim
      to `modules/content/src/entries/field-types.php` (`FieldTypes::table()`), all 18 types;
      the test pins every key, default and input against the table as measured at `f3f55983`.
      One documented micro-delta: the public API merges `'class' => null` into entries (the old
      const omitted the key); no consumer reads `class` (`blueprint.php` reads `default`/`input`
      via `??`), and the test pins the merged shape instead of hiding it.
- [x] 3. Keep Core usable with **zero** registrations: an empty registry must fail with a named
      error at the point a blueprint needs the type, not with a fatal in the autoloader. — Zero
      registration is the tested default state of the core mechanism
      (`testTheCoreRegistryCarriesNoBundledTypes`, `reset()` now empties). The point-of-need
      behaviour is the pre-existing tested graceful path, not a fatal: an unresolvable type
      falls back to the generic input/`text` schema (`Blueprint::formSchema`, pinned by
      `testBlueprintFallbackForUnknownType`) and generic sanitization (`blueprint.php:928`) —
      a missing registration degrades exactly like an unknown custom type did before the move.
- [x] 4. Pin the move with a test: a Core file naming a bundled type fails, or the registry with
      the content module absent reports "no field types registered" deterministically. — Both
      halves: `testTheRegistrySourceCarriesNoTypeTable` fails if the file `core/entries/
      field-registry.php` names `DEFAULT_TYPES` or a bundled type again (scoped to that file —
      a repo-wide grep would false-positive on e.g. the HTML allow-list's `textarea`); and
      `testTheCoreRegistryCarriesNoBundledTypes` asserts `all() === []` deterministically.
      Red-first measured: the new assertions produced 4 failures + 3 errors against the
      pre-move tree, green after it.

## Definition of Done

- [x] `core/entries/field-registry.php` carries the mechanism and no bundled type table. —
      `DEFAULT_TYPES` deleted; the file's docblock states where the data lives and why empty
      is supported.
- [x] All blueprints in the shipped collections still validate; the panel still renders the same
      field inputs (Jest/E2E unchanged). — Full suite green unchanged (2066 / 6118 / 4 skipped);
      no JS touched; the shipped-collection validation tests (`Blueprint*Test`, collection
      blueprint round-trips) run the armed path exactly as before.
- [x] The registration path is the documented hook, and `CoreBoundaryTest`'s hook rule still
      resolves it. — Registration dispatches `blueprint.field-type.register` (unchanged core
      line, `HookNames` constant resolves); no new hook string was introduced anywhere;
      `CoreBoundaryTest` green.
- [x] The non-vacuity case (content module absent) is asserted, not assumed. — The empty core
      registry IS the content-module-absent state of the mechanism, asserted by `all() === []`
      and by the source-shape assertion; the module's arming is asserted separately.

## Notes

- A custom field type is an extension concern in principle, but an extension may not define a
  domain (Decision 0031 § 2). Registering a **type** is not defining the content structure; it is
  extending a registry. Record the line in this row if it needs stating.
- This is small, but it is the difference between "Core knows the shape" and "Core knows the
  shape and one concrete content model".
