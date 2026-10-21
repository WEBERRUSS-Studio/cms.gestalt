# TASK-10: Rate-Limiter Logging bei Lock-Failure

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 0.5 Tage | **Impact:** Observability — silent fail-open wird dokumentiert und geloggt

---

## Hintergrund

Der Rate-Limiter verwendet `flock()` für file-basiertes Locking. Wenn der Lock nicht erlangt werden kann (z.B. bei Dateisystem-Problemen), wird **stillschweigend erlaubt** (`return true`).

**Aktueller Code:**
```php
// core/security/ratelimiter.php:170–210
$resource = @fopen($file, 'c+');
if ($resource === false) {
    return true; // Cannot open file — allow and fail silently
}
if (!flock($resource, LOCK_EX)) {
    fclose($resource);
    return true; // Cannot lock — allow and fail silently
}
```

**Problem:** Bei einem echten Race-Condition-Szenario (hohe Last) oder Dateisystem-Problemen wird das Rate-Limiting **umgangen**, ohne dass dies protokolliert wird.

---

## Aktuelle Code-Analyse

### 10.1 Rate-Limiter-Architektur

| Komponente | Datei | Beschreibung |
|------------|-------|--------------|
| `RateLimiter::check()` | `core/security/ratelimiter.php:145–220` | Prüft ob Request erlaubt ist |
| `RateLimiter::applyHeaders()` | `core/security/ratelimiter.php:220–240` | Setzt X-RateLimit-Header |
| `RateLimiter::handleExceeded()` | `core/security/ratelimiter.php:240–260` | Sendet 429-Response |
| `RateLimiter::cleanup()` | `core/security/ratelimiter.php:260–280` | Entfernt alte Rate-Limit-Files |

### 10.2 Silent Fail-Open-Szenarien

| Szenario | Auswirkung | Häufigkeit |
|----------|------------|------------|
| Dateisystem voll | Rate-Limiting umgangen | Selten |
| Dateisystem read-only | Rate-Limiting umgangen | Sehr selten |
| Hohe Parallelität (>100 req/s) | Race-Condition, Lock-Failure | Bei Spikes möglich |
| NFS/Network-FileSystem | Lock-Failure durch Netzwerk-Latenz | Bei Deployment auf NFS |

---

## Anforderungen

### 10.1 Logging bei Lock-Failure

```php
// core/security/ratelimiter.php
class RateLimiter
{
    public static function check(string $key, bool $isWrite = false): array
    {
        $file = self::getRateLimitFile($key);
        
        $resource = @fopen($file, 'c+');
        if ($resource === false) {
            // Log fail-open und erlauben
            error_log("[RATE-LIMIT] Failed to open rate limit file: {$file} — allowing request");
            return ['allowed' => true, 'limit' => null, 'remaining' => null];
        }
        
        if (!flock($resource, LOCK_EX)) {
            fclose($resource);
            // Log fail-open und erlauben
            error_log("[RATE-LIMIT] Failed to acquire lock for: {$file} — allowing request");
            return ['allowed' => true, 'limit' => null, 'remaining' => null];
        }
        
        // ... rest of logic
        
        flock($resource, LOCK_UN);
        fclose($resource);
        
        return ['allowed' => true, 'limit' => $limit, 'remaining' => $remaining];
    }
}
```

### 10.2 Rate-Limiter-Statistiken

Zusätzlich zum Logging sollten Rate-Limiter-Statistiken gesammelt werden:

```php
// core/security/ratelimiter.php
class RateLimiter
{
    private static array $stats = [
        'total_requests' => 0,
        'allowed' => 0,
        'blocked' => 0,
        'fail_open' => 0,
    ];
    
    public static function check(string $key, bool $isWrite = false): array
    {
        self::$stats['total_requests']++;
        
        // ...
        
        if (!flock($resource, LOCK_EX)) {
            self::$stats['fail_open']++;
            error_log("[RATE-LIMIT] Failed to acquire lock for: {$file} — allowing request");
            return ['allowed' => true, 'limit' => null, 'remaining' => null];
        }
        
        // ...
        
        if (!$allowed) {
            self::$stats['blocked']++;
        } else {
            self::$stats['allowed']++;
        }
        
        return ['allowed' => $allowed, 'limit' => $limit, 'remaining' => $remaining];
    }
    
    public static function getStats(): array
    {
        return self::$stats;
    }
    
    public static function resetStats(): void
    {
        self::$stats = [
            'total_requests' => 0,
            'allowed' => 0,
            'blocked' => 0,
            'fail_open' => 0,
        ];
    }
}
```

### 10.3 Rate-Limiter-Endpoint für Dashboard

```php
// api/rate-limit-stats.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireRole('admin');

$stats = RateLimiter::getStats();

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'stats' => $stats,
]);
```

### 10.4 Rate-Limiter im Dashboard anzeigen

Im Admin-Panel sollte ein Rate-Limiter-Status angezeigt werden:
- Total Requests (heute)
- Blocked Requests
- Fail-Open Events
- Current Rate Limit Settings

---

## Acceptance Criteria

- [ ] `RateLimiter::check()` loggt bei Lock-Failure
- [ ] `RateLimiter::check()` loggt bei File-Open-Failure
- [ ] Rate-Limiter-Statistiken werden gesammelt
- [ ] `RateLimiter::getStats()` gibt Statistiken zurück
- [ ] `api/rate-limit-stats.php` Endpoint erstellt
- [ ] Dashboard zeigt Rate-Limiter-Status
- [ ] Logs sind in `error_log` und/oder Custom-Log-Datei
- [ ] Tests: Lock-Failure wird geloggt

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Logging bei hoher Last verlangsamt | Mittel | Logging nur bei Fail-Open, nicht bei jedem Request |
| Stats gehen bei Server-Neustart verloren | Niedrig | Stats in Datei oder Cache persistieren |
| Dashboard-Endpoint zu viele Informationen | Niedrig | Auf Admin-Rolle beschränken |

---

## Definition of Done

- [ ] Lock-Failure wird geloggt
- [ ] Rate-Limiter-Statistiken gesammelt
- [ ] Dashboard zeigt Rate-Limiter-Status
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-11: HTMLPurifier (unabhängig)
- TASK-12: Content-Type JSON (unabhängig)
