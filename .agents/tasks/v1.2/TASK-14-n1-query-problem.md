# TASK-14: N+1 Query-Problem in Templates lösen

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 2 Tage | **Impact:** Performance — bei vielen Entries wird die Site langsam

---

## Hintergrund

In Templates werden Entries **individuell** geladen, was zu N+1-Datei-Leseoperationen führt:

```php
// site/templates/default.php
<?php foreach ($pages as $page): ?>
    <div class="page">
        <h2><?= htmlspecialchars($page->getTitle()) ?></h2>
        <?= Str::markdown($page->getContent()) ?>
    </div>
<?php endforeach; ?>
```

**Problem:** Jede `$page->getContent()`-Operation liest eine separate YAML-Datei vom Dateisystem. Bei 50 Pages → 50 Datei-Leseoperationen.

---

## Aktuelle Code-Analyse

### 14.1 Wo tritt N+1 auf?

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `site/templates/default.php:15–25` | Page-Loop | `$page->getContent()` pro Page |
| `site/templates/entry.php:10–30` | Entry-Loop | `$entry->getContent()` pro Entry |
| `site/snippets/blocks.php:15–80` | Block-Loop | JSON-Decode pro Block |

### 14.2 Caching-Status

| Komponente | Gecached? | Cache-TTL |
|------------|-----------|-----------|
| `Entry::getContent()` | Teilweise | Bis Dateimtime ändert |
| `Page::getContent()` | Teilweise | Bis Dateimtime ändert |
| `Collection::getList()` | Nein | — |
| `Blocks` | Nein | — |

---

## Anforderungen

### 14.1 Template-Caching aktivieren

```php
// core/utils/cache.php
class Cache
{
    private static array $cache = [];
    
    public static function get(string $key): mixed
    {
        if (!cache_enabled()) return null;
        
        $file = self::getCacheFile($key);
        if (!is_file($file)) return null;
        
        $data = unserialize(file_get_contents($file));
        if ($data === false) return null;
        
        // TTL prüfen
        if (isset($data['expires']) && $data['expires'] < time()) {
            unlink($file);
            return null;
        }
        
        return $data['data'];
    }
    
    public static function put(string $key, mixed $data, int $ttl = 3600): void
    {
        if (!cache_enabled()) return;
        
        $file = self::getCacheFile($key);
        $content = serialize([
            'data' => $data,
            'expires' => time() + $ttl,
        ]);
        
        file_put_contents($file, $content);
    }
    
    public static function invalidate(string $key): void
    {
        $file = self::getCacheFile($key);
        if (is_file($file)) {
            unlink($file);
        }
    }
    
    private static function getCacheFile(string $key): string
    {
        return CACHE_DIR . '/' . md5($key) . '.cache';
    }
}
```

### 14.2 Entry-Liste batchweise laden

```php
// modules/content/src/entries/entry-list.php
class EntryList
{
    private array $entries = [];
    private bool $loaded = false;
    
    public function load(): void
    {
        if ($this->loaded) return;
        
        // Batch-Load: alle Entries auf einmal lesen
        $files = glob(CONTENT_DIR . '/collections/' . $this->collection . '/*.yml');
        
        foreach ($files as $file) {
            $content = file_get_contents($file);
            $data = yaml_parse($content);
            if ($data) {
                $this->entries[] = new Entry($data, basename($file, '.yml'));
            }
        }
        
        $this->loaded = true;
    }
    
    public function getEntries(): array
    {
        $this->load();
        return $this->entries;
    }
}
```

### 14.3 Template-Rendering cachen

```php
// site/templates/default.php
<?php
$cacheKey = 'template_default_' . md5(json_encode($pages));
$cached = Cache::get($cacheKey);

if ($cached) {
    echo $cached;
} else {
    ob_start();
    foreach ($pages as $page): ?>
        <div class="page">
            <h2><?= htmlspecialchars($page->getTitle()) ?></h2>
            <?= Str::markdown($page->getContent()) ?>
        </div>
    <?php endforeach;
    $html = ob_get_clean();
    
    Cache::put($cacheKey, $html, 3600);
    echo $html;
}
?>
```

### 14.4 Cache-Invalidation bei Content-Änderung

```php
// modules/content/src/entries/entry.php
class Entry
{
    public function save(): bool
    {
        // ... Save logic
        
        // Cache invalidieren
        Cache::invalidate('template_default');
        Cache::invalidate('template_entry_' . $this->collection);
        
        return true;
    }
}
```

---

## Acceptance Criteria

- [ ] Template-Caching aktiviert
- [ ] Entry-Liste batchweise geladen
- [ ] Cache wird bei Content-Änderung invalidiert
- [ ] Performance-Verbesserung nachweisbar (< 100ms für 50 Entries)
- [ ] Cache-Verwaltung im Dashboard
- [ ] Tests: Cache wird korrekt geschrieben und gelesen
- [ ] Tests: Cache wird bei Änderung invalidiert

---

## Definition of Done

- [ ] Template-Caching implementiert
- [ ] Entry-Liste batchweise geladen
- [ ] Cache-Invalidation bei Content-Änderung
- [ ] Performance gemessen und dokumentiert

---

## Nächste Schritte nach Done

- TASK-15: Input-Validierung entryId (unabhängig)
- v1.2 UX-Tasks (unabhängig)
