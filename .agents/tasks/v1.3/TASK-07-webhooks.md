# TASK-07: Webhooks

> **Priorität:** 🟠 Mittel | **Status:** Open | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-02 (Events/Hooks) | **Vorgänger:** TASK-02
> **Geschätzt:** 3 Tage | **Impact:** Integrationen mit externen Services

---

## Hintergrund

Aktuell gibt es **keine Webhooks**. Externe Services können nicht auf Events reagieren (z.B. entry.save, entry.delete).

**Problem:**
1. Keine Webhook-Registrierung
2. Keine Event-Feeds
3. Keine Integrationen mit externen Services

---

## Anforderungen

### 7.1 Webhook-Model

```php
// core/webhooks/webhook.php
namespace gestalt;

class Webhook
{
    private string $id;
    private string $url;
    private string $event;
    private string $secret;
    private array $headers;
    private int $maxRetries;
    private int $timeout;
    private int $lastTriggeredAt;
    private int $createdAt;
    private int $updatedAt;
    
    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? uniqid('whk_');
        $this->url = $data['url'] ?? '';
        $this->event = $data['event'] ?? '';
        $this->secret = $data['secret'] ?? bin2hex(random_bytes(32));
        $this->headers = $data['headers'] ?? [];
        $this->maxRetries = $data['max_retries'] ?? 3;
        $this->timeout = $data['timeout'] ?? 30;
        $this->lastTriggeredAt = $data['last_triggered_at'] ?? 0;
        $this->createdAt = $data['created_at'] ?? time();
        $this->updatedAt = $data['updated_at'] ?? time();
    }
    
    public function getId(): string { return $this->id; }
    public function getUrl(): string { return $this->url; }
    public function getEvent(): string { return $this->event; }
    public function getSecret(): string { return $this->secret; }
    public function getHeaders(): array { return $this->headers; }
    public function getMaxRetries(): int { return $this->maxRetries; }
    public function getTimeout(): int { return $this->timeout; }
    public function getLastTriggeredAt(): int { return $this->lastTriggeredAt; }
    public function getCreatedAt(): int { return $this->createdAt; }
    public function getUpdatedAt(): int { return $this->updatedAt; }
    
    public function touch(): void
    {
        $this->lastTriggeredAt = time();
        $this->updatedAt = time();
    }
    
    /**
     * Signiert die Payload mit HMAC-SHA256.
     */
    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret);
    }
}
```

### 7.2 WebhookManager

```php
// core/webhooks/webhook-manager.php
namespace gestalt;

class WebhookManager
{
    private static string $webhooksFile = CONTENT_DIR . '/webhooks.yml';
    
    /**
     * Erstellt einen neuen Webhook.
     */
    public static function create(string $url, string $event, array $config = []): Webhook
    {
        // Validate URL
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException("Invalid URL: {$url}");
        }
        
        // Validate event
        if (!self::isValidEvent($event)) {
            throw new \InvalidArgumentException("Invalid event: {$event}");
        }
        
        $webhookData = [
            'id' => uniqid('whk_'),
            'url' => $url,
            'event' => $event,
            'secret' => bin2hex(random_bytes(32)),
            'headers' => $config['headers'] ?? [],
            'max_retries' => $config['max_retries'] ?? 3,
            'timeout' => $config['timeout'] ?? 30,
            'last_triggered_at' => 0,
            'created_at' => time(),
            'updated_at' => time(),
        ];
        
        $webhooks = self::loadWebhooks();
        $webhooks[$webhookData['id']] = $webhookData;
        self::saveWebhooks($webhooks);
        
        return new Webhook($webhookData);
    }
    
    /**
     * Gibt alle Webhooks zurück.
     */
    public static function getAll(): array
    {
        $webhooks = self::loadWebhooks();
        $result = [];
        
        foreach ($webhooks as $data) {
            $webhook = new Webhook($data);
            // Don't expose secret
            $result[] = [
                'id' => $webhook->getId(),
                'url' => $webhook->getUrl(),
                'event' => $webhook->getEvent(),
                'max_retries' => $webhook->getMaxRetries(),
                'timeout' => $webhook->getTimeout(),
                'last_triggered_at' => $webhook->getLastTriggeredAt(),
                'created_at' => $webhook->getCreatedAt(),
            ];
        }
        
        return $result;
    }
    
    /**
     * Revoked einen Webhook.
     */
    public static function revoke(string $webhookId): bool
    {
        $webhooks = self::loadWebhooks();
        
        if (!isset($webhooks[$webhookId])) {
            return false;
        }
        
        unset($webhooks[$webhookId]);
        self::saveWebhooks($webhooks);
        
        return true;
    }
    
    /**
     * Feuert einen Webhook.
     */
    public static function fire(string $event, array $payload): void
    {
        $webhooks = self::loadWebhooks();
        
        foreach ($webhooks as $webhookData) {
            if ($webhookData['event'] !== $event) {
                continue;
            }
            
            $webhook = new Webhook($webhookData);
            self::deliver($webhook, $payload);
        }
    }
    
    /**
     * Liefert einen Webhook aus.
     */
    public static function get(string $webhookId): ?Webhook
    {
        $webhooks = self::loadWebhooks();
        
        if (!isset($webhooks[$webhookId])) {
            return null;
        }
        
        return new Webhook($webhooks[$webhookId]);
    }
    
    private static function deliver(Webhook $webhook, array $payload): void
    {
        $payload['event'] = $webhook->getEvent();
        $payload['timestamp'] = time();
        
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $signature = $webhook->sign($jsonPayload);
        
        $headers = [
            'Content-Type: application/json',
            'X-Webhook-Signature: ' . $signature,
            'X-Webhook-Event: ' . $webhook->getEvent(),
            'X-Webhook-ID: ' . $webhook->getId(),
        ];
        
        // Add custom headers
        foreach ($webhook->getHeaders() as $name => $value) {
            $headers[] = "{$name}: {$value}";
        }
        
        $ch = curl_init($webhook->getUrl());
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $webhook->getTimeout(),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error || $httpCode >= 400) {
            // Retry logic
            self::retry($webhook, $payload, $error ?: "HTTP {$httpCode}");
            return;
        }
        
        // Success
        $webhook->touch();
        $webhooks = self::loadWebhooks();
        $webhooks[$webhook->getId()] = [
            'last_triggered_at' => $webhook->getLastTriggeredAt(),
            'updated_at' => time(),
        ] + $webhooks[$webhook->getId()];
        self::saveWebhooks($webhooks);
    }
    
    private static function retry(Webhook $webhook, array $payload, string $error): void
    {
        // Log retry
        error_log("[WEBHOOK] Retry for {$webhook->getId()}: {$error}");
        
        // In production: implement retry queue
    }
    
    private static function isValidEvent(string $event): bool
    {
        $validEvents = [
            'entry.created',
            'entry.saved',
            'entry.deleted',
            'entry.trashed',
            'entry.restored',
            'collection.created',
            'collection.saved',
            'collection.deleted',
            'page.created',
            'page.saved',
            'page.deleted',
            'user.registered',
            'user.logged_in',
            'user.logged_out',
            'file.uploaded',
            'file.deleted',
        ];
        
        return in_array($event, $validEvents);
    }
    
    private static function loadWebhooks(): array
    {
        if (!is_file(self::$webhooksFile)) {
            return [];
        }
        
        return yaml_parse_file(self::$webhooksFile) ?: [];
    }
    
    private static function saveWebhooks(array $webhooks): void
    {
        $content = "---\n" . yaml_emit($webhooks, YAML_UTF8_OUTPUT);
        atomicFilePutContents(self::$webhooksFile, $content);
    }
}
```

### 7.3 Hooks in Core-Operationen einfügen

```php
// modules/content/src/entries/entry.php
class Entry
{
    public function save(): bool
    {
        // ... Save logic
        
        // Fire webhook
        WebhookManager::fire('entry.saved', [
            'entry' => [
                'id' => $this->id,
                'slug' => $this->slug,
                'collection' => $this->collection,
            ],
        ]);
        
        return true;
    }
    
    public function delete(): bool
    {
        // ... Delete logic
        
        // Fire webhook
        WebhookManager::fire('entry.deleted', [
            'entry' => [
                'id' => $this->id,
                'slug' => $this->slug,
                'collection' => $this->collection,
            ],
        ]);
        
        return true;
    }
}
```

### 7.4 API-Endpoints für Webhooks

```php
// api/webhooks/index.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireRole('admin');

$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        $webhooks = WebhookManager::getAll();
        echo json_encode(['success' => true, 'data' => $webhooks]);
        break;
    
    case 'create':
        $url = $_POST['url'] ?? '';
        $event = $_POST['event'] ?? '';
        
        if (empty($url) || empty($event)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'URL and event required.']);
            exit;
        }
        
        $webhook = WebhookManager::create($url, $event);
        echo json_encode(['success' => true, 'data' => $webhook]);
        break;
    
    case 'revoke':
        $webhookId = $_POST['webhook_id'] ?? '';
        
        if (empty($webhookId)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Webhook ID required.']);
            exit;
        }
        
        WebhookManager::revoke($webhookId);
        echo json_encode(['success' => true]);
        break;
    
    default:
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
        break;
}
```

---

## Acceptance Criteria

- [ ] `Webhook`-Model erstellt
- [ ] `WebhookManager` erstellt
- [ ] Webhooks in Core-Operationen eingefügt
- [ ] API-Endpoints für Webhook-Management
- [ ] HMAC-SHA256-Signierung
- [ ] Retry-Logic
- [ ] Panel-UI für Webhook-Verwaltung
- [ ] Tests: Webhook-Erstellung funktioniert
- [ ] Tests: Webhook-Delivery funktioniert
- [ ] Tests: HMAC-Signierung funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Webhook-Delivery blockiert Request | Hoch | Async-Delivery in Hintergrund-Queue |
| SSRF-Angriffe über Webhook-URL | Hoch | URL-Validierung + Allowlist |
| Rate-Limiting für Webhook-Delivery | Mittel | Delay zwischen Deliveries |

---

## Definition of Done

- [ ] Webhook-Model implementiert
- [ ] WebhookManager implementiert
- [ ] Hooks in Core-Operationen eingefügt
- [ ] API-Endpoints erstellt
- [ ] Panel-UI für Webhook-Verwaltung
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-08: Unified Locale Detection (unabhängig)
- TASK-09: Translation Status API (abhängig von LOCALE-08)
