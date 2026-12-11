# 0052 — One API response path: the `jsonApi*` helpers emit; the other idioms retire under a ratchet

**Date:** 2026-12-11
**Status:** accepted
**Deciders:** user (the directive: work the open board rows carefully and autonomously;
QUALITY-41 is the row that carries this decision) | agent (the measurement, the candidate
comparison, the mapping table, the ratchet design)
**Related:** Decision [0031](0031-name-the-layers-core-modules-extensions.md) (the three
pillars — `api/` is the transport surface, PILLAR-07: the domain lives behind the endpoint,
the endpoint keeps its wire shape verbatim), Decision
[0047](0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md) (the API seam is
read, not mirrored — the scanner reads source, same reading), QUALITY-41 (the row this
decision travels with), QUALITY-37 (the drift class a second list would re-open)

## Context

The measured state on `main` @ `44e5b388` (2026-12-11), across the 83 PHP files under
`api/` (82 endpoints + `bootstrap.php`):

| Idiom | Files | Hits | Character |
| --- | --- | --- | --- |
| manual `echo json_encode(` | 71 | 332 | raw emission, usually beside a raw `http_response_code(`; **no call site in `api/` passes any `JSON_*` flag** — every manual body is plain-encoded |
| `JsonResponse::` | 28 | 45 | enum-based class, `: void` (callers must remember `exit;` — 28 of the 45 hits are `methodNotAllowed()`), no cache headers, `JSON_UNESCAPED_SLASHES` |
| `http_response_code(` raw | 66 | 282 | status set outside any helper |
| `Response::json` | 7 | — | **a fourth idiom the row's evidence base missed** — and four of the seven files (the index endpoints) carry ETag/conditional-GET machinery (`withEtag`, the 304 branch) the other paths do not emit |
| `jsonApi*` helpers | 12 | 71 | `jsonApiResponse`/`jsonApiSuccess`/`jsonApiError` — `: never`, cache headers, `JSON_THROW_ON_ERROR`; already the newest endpoints' path |

The same file sometimes uses two idioms. `AGENTS.md` § API Endpoints teaches the split
("Return JSON: `Response::json([...])` **or** manual `echo json_encode(...)`"). The
consequence the audit named: inconsistent status/error shapes, a duplicated preamble, and a
second style for every new endpoint to choose from.

The boundary the row does not cross (PILLAR-07): endpoints keep their URL, their
auth/CSRF gates and their **wire shape verbatim**. This decision changes how an answer is
emitted inside `api/`, never what goes over the wire.

## Decision

**The one response path is the `jsonApi*` helpers** (`jsonApiResponse`, `jsonApiSuccess`,
`jsonApiError` in `core/helpers.php`). The `JsonResponse` class retires as an emission
idiom; manual `echo json_encode` retires; `Response::json` retires except where a named
exception below holds.

Why the helpers over `JsonResponse`:

- **`: never`** — PHPStan knows the flow ends at the call. ARCH-12 deleted 57 redundant
  `exit;` statements on exactly this property; `JsonResponse`'s `: void` re-opens that gap
  (every call site must remember the `exit;`, and forgetting one is a silent fall-through).
- **One family, explicit status** — the status is a parameter; `JsonResponse` carries a
  second status vocabulary (`ResponseType` enum) for the same numbers.
- **Proper emission** — cache headers (`no-store`) on every answer, and
  `JSON_THROW_ON_ERROR`: an unencodable value fails loud at the emission instead of
  echoing `false` as an empty body (the Iron Loop direction).
- **It is already the path** — the newest endpoints use it; the conversion meets the code
  where it is moving, not where it was.

### The wire stays — the mapping is mechanical, the proof is a curl diff

The encoding stays exactly the helpers' (`JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR`):
the 12 already-converted files' bodies are untouched, and no wave may change the helper.
Conversions therefore map call shapes to byte-identical payloads:

| Legacy shape | Single path | Why byte-identical |
| --- | --- | --- |
| `http_response_code($N); echo json_encode($X); exit;` | `jsonApiResponse($X, $N);` | same payload, same status; ASCII bodies encode identically |
| `echo json_encode($X); exit;` (status 200 default) | `jsonApiResponse($X);` | ditto |
| `JsonResponse::methodNotAllowed($m)` | `jsonApiResponse(['success' => false, 'message' => $m], 405);` | the envelope is the data — `jsonApiError` would add an `errors: []` key the legacy shape never carried |
| `JsonResponse::notFound($m)` / `::conflict($m)` / `::tooManyRequests($m)` | `jsonApiResponse(['success' => false, 'message' => $m], 404/409/429);` | ditto |
| `JsonResponse::validationFailure($errors)` | `jsonApiError('Validation failed.', 422, $errors);` | envelopes match (both carry `errors`); `VALIDATION_ERROR` = 422 |
| `JsonResponse::error($m, $errors, $N)` with errors | `jsonApiError($m, $N, $errors);` | envelopes match |
| `JsonResponse::error($m, null, $N)` without errors | `jsonApiResponse(['success' => false, 'message' => $m], $N);` | the legacy shape omits `errors` when null — the raw helper keeps it omitted |
| `JsonResponse::success(...)` | — | zero callers in `api/` (measured); nothing to convert |

The wave's exit proof is a **sampled `curl` diff** per folder: bodies and statuses
byte-identical before/after. Two classes of body cannot survive any idiom change, and both
are **allow-listed exceptions with a named reason** (the ratchet's DoD allows exactly
this), decided by the diff, not by prediction:

1. **Bodyless statuses** — `http_response_code(304); exit;` (4 sites, all in the ETag
   index endpoints): HTTP 304 carries no body; the single path always emits one. These
   sites stay.
2. **The ETag machinery** — `Response::json` + `withEtag` in the four index endpoints
   (`collections/`, `components/`, `entries/`, `pages/`): the `Response` object carries
   ETag headers the helpers do not emit, and removing it would drop the 304 contract —
   a wire change in the other direction. The four files keep `Response::json` for the
   ETag branch; their other emissions convert.

A payload carrying non-ASCII characters encodes differently under the helpers'
`JSON_UNESCAPED_UNICODE` than under a manual plain `json_encode` (`ü` vs `\u00fc`) — same
string to every JSON client, different bytes. The curl diff is the judge: an endpoint whose
body bytes move is allow-listed with that named reason, not force-converted.

### The preamble question — decided, not drifted

Measured: 82 endpoints, 79 carry an auth gate, 40 a rate-limit call; the auth/CSRF/
rate-limit preamble is duplicated per file. The decision: **keep the per-file block.**
The file is the unit `ApiGateCoverageTest` parses — it sees every gate per file and pins
the public/CSRF-exempt classification per file. A bootstrap helper would centralise gate
placement that is per-endpoint policy (PILLAR-07) and blind the gate unless the gate test
is widened to see through the helper in the same PR — a gate blinded by a helper is a
regression this row is not allowed to create. The duplication is the honest reading under
the no-rewrite rule: every URL maps to a file, and the file carries its gates.

## Consequences

- `AGENTS.md` § API Endpoints names one path; the teaching sentence no longer offers two.
- The ratchet gate (`ApiEmissionIdiomRatchetTest` + `tests/baselines/api-emission-idioms.txt`,
  the `FileCohesionRuleTest` shape) makes the split bounded and shrinking: a new occurrence
  in any file fails; a stale baseline line fails; baseline edits are visible diffs.
- Conversion travels in per-folder waves, one PR per folder, each proven by its curl diff;
  `ApiGateCoverageTest` stays green on every wave head; PHPStan's baseline stays at zero.
- `JsonResponse` stays on disk until the last wave deletes its last caller (the class is
  Core mechanics; deleting it early would break the unconverted files).