# Default Design

The product's own starter design, shipped as a design extension (DES-06,
Decision 0067 D1: `site/` is an overlay, not a fork).

- Resolution is the R1 chain: a deliberate `site/templates|components`
  override wins, otherwise this package answers; deactivating it falls back
  to Core's "no template" boundary — the design is the presentation.
- `default_activated: true` is an ASK: it fires only while the slug sits on
  the installation's `extensions.verified` list (decision 0031 §2) — an
  installed package never activates itself.
- Its templates and components are web-denied by the shipped host rules
  (DES-04); its `css/` is servable and rides the static export (DES-05).
