<?php

declare(strict_types=1);

namespace Webhooks;

use gestalt\Log;

/**
 * webhooks — delivery (event → subscriber HTTP POST).
 *
 * Shape per delivery: POST JSON
 *   {webhook_id, event, timestamp, data}
 * with headers Content-Type, X-Webhook-Event, X-Webhook-ID, X-Webhook-Delivery
 * and X-Webhook-Signature = hex HMAC-SHA256 over the exact body bytes — the
 * receiver recomputes it with its secret and rejects anything else.
 *
 * Honest answers to the row's own risk table:
 *   - "delivery blocks the request" (High): a per-request wall
 *     (delivery_budget_ms) and a per-attempt curl timeout; when the wall
 *     runs out the remaining subscribers are skipped and logged. A queue to
 *     defer to does not exist in a flat-file product, and inventing a cron
 *     worker is out of this package's reach — skipped deliveries are the
 *     documented degradation (README, Known limits), not a hidden retry
 *     queue;
 *   - "SSRF" (High): UrlGuard at create AND dispatch — resolve-then-check
 *     at both doors, fail-closed (SEC-11, Decision 0090); rebinding between
 *     resolution and connect is the named residual;
 *   - Iron Loop: a throwing transport is contained per subscriber — one
 *     dead endpoint never breaks the save that caused it, and never blocks
 *     the healthy subscribers.
 *
 * The transport is a seam (useTransportForTests): curl is the default, the
 * suite never opens a socket.
 */
final class Dispatcher
{
    /** @var callable|null */
    private static $transport = null;

    /** @param callable|null $transport fn(array $webhook, string $body, array $headers): array{status:int,error:string} */
    public static function useTransportForTests(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /** Hex HMAC-SHA256 over the exact transmitted body. */
    public static function sign(string $secret, string $body): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    /** Deliver one core event to every subscriber of that event. */
    public static function fire(string $event, mixed $payload): void
    {
        $records = array_values(array_filter(
            self::rawRecords(),
            static fn(array $record): bool => ($record['event'] ?? '') === $event
        ));
        if ($records === []) {
            return;
        }

        $deadline = microtime(true) + Config::deliveryBudgetMs() / 1000;

        foreach ($records as $record) {
            if (microtime(true) >= $deadline) {
                Log::warning('Webhook delivery budget exhausted, subscribers skipped', [
                    'event' => $event,
                    'skipped' => $record['id'],
                ]);
                continue;
            }
            self::deliver($record, $event, $payload, $deadline);
        }
    }

    /**
     * The event payload for one subscriber.
     */
    public static function buildPayload(string $event, string $webhookId, mixed $argument): array
    {
        return [
            'webhook_id' => $webhookId,
            'event' => $event,
            'timestamp' => time(),
            'data' => self::normalize($argument),
        ];
    }

    /**
     * @param array<string,mixed> $record
     */
    private static function deliver(array $record, string $event, mixed $argument, float $deadline): void
    {
        // SEC-11 / Decision 0090 §2 — resolve-then-check at dispatch: the
        // create-time answer is not trusted at delivery (rebinding, and a
        // record that changed on disk). Fail-closed: an unresolvable or
        // private target refuses the delivery. The log names the decision,
        // never the queued payload (Decision 0090 §5 — the SEC-04 log-privacy
        // posture; the guard's messages are fixed strings, host-free).
        $urlError = UrlGuard::check((string) $record['url'], Config::allowPrivateHosts());
        if ($urlError !== null) {
            Log::warning('Webhook delivery refused at the URL guard', [
                'webhook' => $record['id'],
                'event' => $event,
                'reason' => $urlError,
            ]);

            return;
        }

        $body = json_encode(
            self::buildPayload($event, (string) $record['id'], $argument),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'X-Webhook-Event: ' . $event,
            'X-Webhook-ID: ' . $record['id'],
            'X-Webhook-Delivery: dlv_' . bin2hex(random_bytes(6)),
            'X-Webhook-Signature: ' . self::sign((string) $record['secret'], (string) $body),
        ];

        $attempts = 1 + (int) ($record['max_retries'] ?? 0);
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            try {
                $result = (self::$transport ?? self::curlTransport(...))(
                    $record,
                    (string) $body,
                    $headers,
                    max(1, min((int) ($record['timeout'] ?? 5), (int) ceil(($deadline - microtime(true)))))
                );
            } catch (\Throwable $e) {
                // Iron Loop: one subscriber's failure is that subscriber's problem.
                Log::error('Webhook delivery failed', [
                    'webhook' => $record['id'],
                    'event' => $event,
                    'error' => $e->getMessage(),
                ]);
                return;
            }

            if (($result['error'] ?? '') === '' && (int) ($result['status'] ?? 0) < 400) {
                Store::touch((string) $record['id'], time());
                return;
            }
        }

        Log::warning('Webhook delivery exhausted its attempts', [
            'webhook' => $record['id'],
            'event' => $event,
            'attempts' => $attempts,
        ]);
    }

    /**
     * The production transport. Signature mirrors the test seam; the extra
     * $timeoutSeconds clamps curl to the remaining request budget.
     *
     * @param array<string,mixed> $record
     * @param list<string> $headers
     * @return array{status:int,error:string}
     */
    private static function curlTransport(array $record, string $body, array $headers, int $timeoutSeconds = 5): array
    {
        $ch = curl_init((string) $record['url']);
        if ($ch === false) {
            return ['status' => 0, 'error' => 'curl init failed'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = (string) curl_error($ch);
        curl_close($ch);

        return ['status' => $status, 'error' => $error];
    }

    /** @return array<string, array<string,mixed>> */
    private static function rawRecords(): array
    {
        // Store::all() strips the secret; delivery needs it, so read through
        // get() per listed id — one accessor for the file, no second reader.
        $records = [];
        foreach (Store::all() as $row) {
            $full = Store::get((string) $row['id']);
            if ($full !== null) {
                $records[(string) $row['id']] = $full;
            }
        }
        return $records;
    }

    /**
     * Normalize the dispatch argument to JSON-safe, disclosure-safe data.
     *
     * Duck typing by capability (id+slug+collection → entry, slug+url →
     * page): the package must not hard-compile against module classes, and
     * anonymous test doubles prove the same shape the real Entry/Page offer.
     * Absolute filesystem paths are reduced to their basename — a webhook
     * tells the receiver WHAT happened, never where the install lives.
     *
     * @return array<string,mixed>
     */
    private static function normalize(mixed $argument): array
    {
        if (is_array($argument)) {
            $data = [];
            // File lifecycle payloads carry ['file' => object, 'originalName' => string].
            if (isset($argument['file']) && is_object($argument['file'])) {
                $name = $argument['originalName'] ?? null;
                if (!is_string($name) && method_exists($argument['file'], 'path')) {
                    $name = basename((string) $argument['file']->path());
                }
                $data['file'] = ['name' => is_string($name) ? $name : ''];
                return $data;
            }
            foreach ($argument as $key => $value) {
                $inner = self::normalize($value);
                if ($inner !== []) {
                    $data = array_merge($data, $inner);
                }
            }
            return $data;
        }

        if (is_string($argument)) {
            return ['value' => str_starts_with($argument, '/') ? basename($argument) : $argument];
        }

        if (is_scalar($argument)) {
            return ['value' => $argument];
        }

        if (is_object($argument)) {
            if (method_exists($argument, 'id') && method_exists($argument, 'slug') && method_exists($argument, 'collection')) {
                $collection = $argument->collection();
                return ['entry' => [
                    'id' => (string) $argument->id(),
                    'slug' => (string) $argument->slug(),
                    'collection' => is_object($collection) && method_exists($collection, 'slug') ? (string) $collection->slug() : null,
                    'title' => method_exists($argument, 'get') ? $argument->get('title') : null,
                ]];
            }
            if (method_exists($argument, 'slug') && method_exists($argument, 'url')) {
                return ['page' => [
                    'slug' => (string) $argument->slug(),
                    'url' => (string) $argument->url(),
                    'title' => method_exists($argument, 'get') ? $argument->get('title') : null,
                ]];
            }
        }

        return [];
    }
}
