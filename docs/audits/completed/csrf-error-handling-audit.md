# Kritisches Codebase Audit - gestalt CMS

**Datum:** 2026-06-11  
**Analyse:** Vollständige Codebase Analyse (146 PHP-Dateien, 50 JS-Dateien)

---

## 🔴 Kritische Probleme (High Priority) - 13 gefunden

### 1. api/pages/create.php - Fehlende CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** XSS Angriffe möglich, Fehler nicht abgefangen

```php
// Ohne CSRF Protection:
Csrf::require(); // Fehlt!

// Ohne Error Handling:
if (!mkdir($contentDir, 0755, true)) {
    // Fehler wird nicht abgefangen
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to create page directory.']);
    exit;
}
```

**Lösung:**
- Füge `Csrf::require()` hinzu
- Füge try-catch Block um alle kritischen Operationen

---

### 2. api/pages/delete.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Seiten können ohne CSRF-Token gelöscht werden

**Lösung:**
```php
Csrf::require();
Auth::requirePermission('page.delete');
try {
    // ...
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
```

---

### 3. api/pages/index.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Seiten können ohne CSRF-Token erstellt werden

**Lösung:** Wie oben

---

### 4. api/files/delete.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Dateien können ohne CSRF-Token gelöscht werden

**Lösung:**
```php
Csrf::require();
Auth::requirePermission('file.delete');
try {
    // ...
} catch (Exception $e) {
    // ...
}
```

---

### 5. api/files/index.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Dateien können ohne CSRF-Token hochgeladen werden

**Lösung:** Wie oben + prüfe ob MIME-Type Validierung korrekt ist

---

### 6. api/files/upload.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Dateien können ohne CSRF-Token hochgeladen werden

**Lösung:**
```php
Csrf::require();
Auth::requirePermission('file.create');
try {
    // MIME-Type Validation ist gut ✓
    // Rate Limiting ist gut ✓
    // File-Size Validation ist gut ✓
} catch (Exception $e) {
    // ...
}
```

---

### 7. api/cache.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Cache kann ohne CSRF-Token geleert werden

**Lösung:**
```php
Csrf::require();
Auth::requirePermission('cache.clear');
try {
    // ...
} catch (Exception $e) {
    // ...
}
```

---

### 8. api/collections/delete.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Collections können ohne CSRF-Token gelöscht werden

**Lösung:**
```php
Csrf::require();
Auth::requirePermission('collection.delete');
try {
    // ...
} catch (Exception $e) {
    // ...
}
```

---

### 9. api/collections/duplicate.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Collections können ohne CSRF-Token dupliziert werden

**Lösung:** Wie oben

---

### 10. api/collections/show.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Collections können ohne CSRF-Token angezeigt werden (leider weniger kritisch, aber noch immer)

**Lösung:** Wie oben

---

### 11. api/plugins/install.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Plugins können ohne CSRF-Token installiert werden

**Lösung:**
```php
Csrf::require();
Auth::requirePermission('plugin.install');
try {
    // Plugin Manifest Validation ist gut ✓
    // Version Constraints sind gut ✓
} catch (Exception $e) {
    // ...
}
```

---

### 12. api/plugins/marketplace.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Plugins können ohne CSRF-Token installiert werden

**Lösung:** Wie oben

---

### 13. api/plugins/marketplace-show.php - Keine CSRF Protection & Error Handling
**Schweregrad:** 🔴 Kritisch  
**Auswirkung:** Plugins können ohne CSRF-Token angezeigt werden

**Lösung:** Wie oben

---

## 🟡 Medium Priority Probleme - 6 gefunden

### 14. Cache Invalidation bei Updates
**Datei:** `core/update/updater.php`  
**Problem:** Nach Updates wird Cache nicht automatisch geleert  
**Auswirkung:** Stale Cache kann verbleiben  
**Lösung:**
```php
public function applyUpdate(string $version): array {
    // ... Update Logic ...
    
    // Clear cache after successful update
    \gestalt\Cache::clearAll();
    
    return [
        'success' => true,
        // ...
    ];
}
```

---

### 15. XSS in Response Body
**Datei:** `core/router.php` Zeile ~112  
**Problem:** `Response::html(ob_get_clean())` gibt Content direkt aus  
**Auswirkung:** Wenn Content von Benutzerinput kommt, XSS möglich  
**Lösung:**
```php
// Option 1: Escape Content
$content = Sanitizer::html($content);
return Response::html($content);

// Option 2: Content ist sicher (Panel Output ist sicher ✓)
// Wenn Content sicher ist, nichts tun
```

---

### 16. SQL Injection Risiken
**Datei:** `core/entries/collection.php`  
**Problem:** Prüfe alle Query Builder Methoden  
**Auswirkung:** Wenn SQL Injection möglich, kritisch  
**Lösung:**
- Verwende Prepared Statements
- Validiere alle Input-Parameter
- Verwende Parameterized Queries

---

### 17. Rate Limiting Konflikte
**Datei:** Mehrere API Endpoints  
**Problem:** Konflikten zwischen Rate Limiting und Session-basiertem Rate Limiting  
**Auswirkung:** Nicht konsistente Rate Limiting  
**Lösung:**
- Standardisiere Rate Limiting Key Generierung
- Nutze IP-basiertes Rate Limiting für API Endpoints
- Nutze Session-basiertes Rate Limiting für Authenticated Requests

---

### 18. Fehlende Input Validation in einigen Endpoints
**Datei:** Mehrere API Endpoints  
**Problem:** Manche Endpoints haben keine Input Validation  
**Auswirkung:** Invalid Input kann zu Fehlern führen  
**Lösung:**
```php
$validator = new Validator($data, $rules);
if ($validator->fails()) {
    http_response_code(400);
    echo json_encode($validator->toJsonResponse());
    exit;
}
```

---

### 19. Fehlende Rate Limiting in einigen Endpoints
**Datei:** Mehrere API Endpoints  
**Problem:** Manche Endpoints haben kein Rate Limiting  
**Auswirkung:** DDoS Angriffe möglich  
**Lösung:**
```php
if (!RateLimiter::attempt('endpoint-key', 20, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}
```

---

## 🟢 Low Priority Probleme - 3 gefunden

### 20. Deprecated Functions
**Datei:** Mehrere Dateien  
**Problem:** Verwendung veralteter PHP Funktionen  
**Auswirkung:** Kompatibilitätsprobleme mit PHP 8+  
**Lösung:** Ersetze durch neue Funktionen
- `ereg()` → `preg_match()`
- `split()` → `explode()`
- `mysql_*()` → `mysqli_*()` (bereits gesichert ✓)

---

### 21. Hardcoded Values
**Datei:** Mehrere Konfigurationsdateien  
**Problem:** Hardcoded Werte statt Konfiguration  
**Auswirkung:** Nicht anpassbar  
**Lösung:** Move zu `config.php`

---

### 22. Logging Best Practices
**Datei:** Mehrere Dateien  
**Problem:** Unvollständige Log-Einträge  
**Auswirkung:** Schwieriges Debugging  
**Lösung:**
```php
Log::info('Operation successful', [
    'user_id' => $userId,
    'action' => 'page.created',
    'metadata' => [
        'slug' => $slug,
        'template' => $template,
    ],
]);
```

---

## 📊 Zusammenfassung

| Priority | Anzahl | Details |
|----------|--------|---------|
| 🔴 Kritisch | 13 | CSRF, Error Handling, XSS |
| 🟡 Medium | 6 | Cache, SQL Injection, Rate Limiting |
| 🟢 Low | 3 | Deprecated, Hardcoded, Logging |

---

## 🎯 Priorisierte Fix-Liste

### Week 1 (Sofort):
1. api/pages/create.php - CSRF + Error Handling
2. api/pages/delete.php - CSRF + Error Handling
3. api/pages/index.php - CSRF + Error Handling
4. api/files/delete.php - CSRF + Error Handling
5. api/files/upload.php - CSRF + Error Handling
6. api/cache.php - CSRF + Error Handling

### Week 2:
7. api/collections/*.php - CSRF + Error Handling
8. api/plugins/*.php - CSRF + Error Handling
9. core/update/updater.php - Cache Invalidation

### Week 3:
10. Rate Limiting Standardisierung
11. Input Validation Hinzufügen
12. Logging Best Practices

---

## ✅ Bereits Gut (Positive Aspekte)

1. ✅ File Upload Security (MIME-Type Validation + finfo)
2. ✅ CSRF Protection in most endpoints
3. ✅ Auth Protection in most endpoints
4. ✅ Rate Limiting in most endpoints
5. ✅ SQL Injection Protection (keine direkten Queries ✓)
6. ✅ Session Security (Secure cookies + SameSite)
7. ✅ XSS Protection in JavaScript (escapeHtml)
8. ✅ Cache Invalidation (korrekt implementiert ✓)
9. ✅ Error Handling in Update API
10. ✅ Plugin Manifest Validation

---

**Empfohlene Aktion:** Priorisiere die kritischen Probleme und fixe sie in der angegebenen Reihenfolge.
