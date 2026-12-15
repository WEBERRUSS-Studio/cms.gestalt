# Webhooks

Outbound webhooks for content events: subscribe an HTTPS URL to entry and
page lifecycle events or file uploads, delivered as signed JSON
(HMAC-SHA256). Managed in the extensions panel card; inert when deactivated.

## Install

Copy or ZIP-upload `extensions/webhooks/`, then activate it on the
extensions panel page. Activation registers one listener per declared event
(via the manifest `hooks` map, so deactivation detaches exactly those — the
package leaves nothing registered behind).

## Configuration

`config.json` (committed, portable defaults) merged with per-site overrides
in `runtime/config.json` (machine-local, gitignored, never served). Edit
via the file or the package's settings; panel fields never hold secrets.

| Key | Type | Default | What it does | Where |
| --- | --- | --- | --- | --- |
| `allow_private_hosts` | bool | `false` | Development escape: allow loopback/RFC1918/link-local targets. Keep off in production — it is the SSRF gate. | `runtime/config.json` |
| `delivery_timeout` | int | `5` | curl seconds per attempt (1..15). | `config.json` |
| `max_retries` | int | `1` | Extra attempts per webhook per event (0..2). | `config.json` |
| `delivery_budget_ms` | int | `4000` | Whole-request wall for ALL deliveries of one event (100..15000). Beyond it, remaining subscribers are skipped and logged. | `config.json` |

Per-webhook `timeout` and `max_retries` are set at create time and clamped
to these ranges.

## Hooks used

Manifest `hooks`, one file each, all returning the shared closure from
`lib/listener.php`: `entry.created`, `entry.updated`, `entry.deleted`,
`entry.trashed`, `entry.restored`, `page.created`, `page.updated`,
`page.deleted`, `file.afterUpload`, `file.beforeDelete` — the names from
`core/events/hook-names.php` this product actually dispatches. The offered
event list in the panel is exactly this set; a subscription to anything
else is refused at create (and a drift test pins the list against
HookNames).

Every write door dispatches these events through the extension wiring —
the API endpoints, `cli/gestalt publish:scheduled`, and the MCP write
tools alike (Decision 0085): an activated webhook hears an entry saved
through any of them.

## Delivery contract

One POST per subscriber:

```
Content-Type: application/json; charset=utf-8
X-Webhook-Event: entry.updated
X-Webhook-ID: whk_xxxxxxxxxx
X-Webhook-Delivery: dlv_xxxxxxxxxxxx
X-Webhook-Signature: hex HMAC-SHA256 over the exact body bytes, keyed with the webhook secret
```

Body: `{"webhook_id": "...", "event": "...", "timestamp": 1733900000,
"data": {"entry": {"id", "slug", "collection", "title"}}}` — page events
carry `page {slug, url, title}`, file events carry `file {name}`. The data
block is normalized: never a whole PHP object, never an absolute
filesystem path.

The secret is generated at create and answered **once**. The list API and
panel strip it; losing it means re-creating the webhook.

## Endpoints

| File | Method | Gate status |
| --- | --- | --- |
| `extensions/webhooks/api.php` | `GET ?action=list`, `POST action=create\|delete` | Authenticated session + `admin` permission + CSRF on writes + rate limit. Destination wiring is operator work (SEC-11, Decision 0090 §3 — the gate was `file.edit`, wider than the admin plumbing). Not in any `public_paths` — refused during a Password-Gate lockdown, which is correct for managing outbound integrations. |
| `extensions/webhooks/panel.php` | GET | Same permission; standalone page or `?fragment=1` for the extension card. |

## CLI

None. This package has no batch commands.

## Known limits

- Delivery is synchronous inside the request that caused it — bounded by
  `delivery_timeout` and `delivery_budget_ms`. A product without a queue
  cannot defer: subscribers skipped at the budget are **dropped for that
  event**, logged with their id. The receiver's fix is a fast endpoint.
- The SSRF check resolves the host at create AND at dispatch (SEC-11,
  Decision 0090 §2 — resolve-then-check, fail-closed); obfuscated IP
  literals (decimal, octal, hex) are refused at the door. The named
  residual: DNS rebinding between the dispatch-time resolution and the
  connect — bounded by `FOLLOWLOCATION=false`, the HMAC-signed delivery
  and the budget wall. Production: subscribe HTTPS endpoints you own.
- `X-Webhook-Delivery` is a per-attempt id, not a queue guarantee: retries
  (up to `max_retries`) get new delivery ids, receivers should dedupe on
  `(event, data, webhook_id)` if that matters to them.
- Unknown event payload objects are omitted from `data` rather than
  serialized — a webhook reports what happened, not your object graph.
