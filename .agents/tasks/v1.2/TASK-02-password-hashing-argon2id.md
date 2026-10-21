# TASK-02: Password-Hashing auf ARGON2ID umstellen

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed | **Erstellt:** 2026-07-10 | **Abgeschlossen:** 2026-07-10
> **Abhängigkeiten:** TASK-01 (PHPUnit-Infrastruktur) | **Vorgänger:** Keine
> **Geschätzt:** 0.5 Tage | **Impact:** Sicherheitskritisch — alle Passwörter werden neu gehasht

---

## Hintergrund

Aktuell wird `PASSWORD_BCRYPT` mit dem **Standard-Cost von 10** verwendet. Das ist in 2025/2026 veraltet und anfällig für GPU-Brute-Force-Angriffe.

**Aktueller Code:**
```php
// core/security/auth.php:488
public static function hash(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT);
}
```

**Problem:**
1. `PASSWORD_BCRYPT` ohne `$cost`-Parameter → verwendet 10 (Standard)
2. BCRYPT ist anfällig für GPU-Parallelisierung (~30.000 Versuche/Sekunde pro GPU)
3. ARGON2ID ist der empfohlene Algorithmus seit PHP 7.3+ — memory-hard, resistant gegen GPU/ASIC
4. Kein `password_needs_rehash()`-Check → bestehende Passwörter werden nie automatisch aktualisiert

---

## Aktuelle Code-Analyse

### Verwendungsstellen von `Auth::hash()`:

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `core/security/auth.php` | 488 | `Auth::hash()` Definition |
| `core/security/auth.php` | 53 | `Auth::register()` — neuer User |
| `core/security/auth.php` | 478 | `Auth::changePassword()` — Password-Change |
| `api/users/create.php` | 54 | User-Creation-API |
| `api/users/change-password.php` | 47 | Password-Change-API |

### Verwendungsstellen von `password_verify()`:

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `core/security/auth.php` | 80 | `Auth::attempt()` — Login |

### Verwendungsstellen von `password_get_info()`:

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `core/security/auth.php` | 495 | `Auth::needsPasswordChange()` — prüft ob Hash alt ist |

**Kritische Abhängigkeit:** `Auth::needsPasswordChange()` prüft, ob ein Hash aktualisiert werden muss:
```php
public static function needsPasswordChange(): bool
{
    $user = Auth::user();
    if (!$user) return false;
    
    $hash = $user['password_hash'] ?? '';
    $info = password_get_info($hash);
    
    // Wenn der Hash nicht mehr dem aktuellen Algorithmus entspricht
    return $info['algo'] !== PASSWORD_BCRYPT;
}
```

**Dieser Code MUSS angepasst werden** — er prüft aktuell auf `PASSWORD_BCRYPT`, nicht auf `PASSWORD_ARGON2ID`.

---

## Anforderungen

### 2.1 `Auth::hash()` aktualisieren

```php
// core/security/auth.php
public static function hash(string $password): string
{
    return password_hash($password, PASSWORD_ARGON2ID);
}
```

### 2.2 `Auth::needsPasswordChange()` aktualisieren

```php
// core/security/auth.php
public static function needsPasswordChange(): bool
{
    $user = Auth::user();
    if (!$user) return false;
    
    $hash = $user['password_hash'] ?? '';
    if (empty($hash)) return false;
    
    $info = password_get_info($hash);
    
    // Prüfen ob Hash ARGON2ID ist
    if ($info['algo'] === PASSWORD_ARGON2ID) {
        return false; // Bereits moderner Hash
    }
    
    // Bei BCRYPT: prüfen ob cost hoch genug ist
    if ($info['algo'] === PASSWORD_BCRYPT) {
        // BCRYPT-Hashes haben cost im Format: $2y$10$...
        // cost ist die Zahl nach $2y$
        if (preg_match('/\$2y\$(\d+)\$/', $hash, $matches)) {
            $cost = (int)$matches[1];
            return $cost < 12; // Kosten < 12 → needs rehash
        }
        return true; // Kann cost nicht parsen → rehash
    }
    
    // Unbekannter Algorithmus → rehash
    return true;
}
```

### 2.3 Migration für bestehende Passwörter

**Wichtig:** Bestehende Passwörter werden **nicht** sofort gehasht. Stattdessen:
1. Bei jedem **erfolgreichen Login** wird der Hash geprüft
2. Wenn `password_needs_rehash(PASSWORD_ARGON2ID)` true ist → wird neu gehasht
3. Das passiert transparent für den Benutzer

```php
// core/security/auth.php — in Auth::attempt()
if (password_verify($password, $user['password_hash'])) {
    // Password correct — check if rehash needed
    if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
        $newHash = self::hash($password);
        // Update hash in user storage
        self::updateUserPassword($user['username'], $newHash);
    }
    // ... login success
}
```

**Frage:** Wie wird das neue Password-Hash in der User-Storage geschrieben?
- `Auth` liest User-Daten aus `content/users/` — YAML-Dateien
- `Auth::updateUserPassword()` muss implementiert werden oder existiert bereits?

**Aktuelle Analyse:** `Auth::changePassword()` schreibt direkt in die YAML-Datei:
```php
public static function changePassword(string $username, string $newPassword): bool
{
    $usersFile = self::getUsersFile();
    $users = self::loadUsers($usersFile);
    
    if (!isset($users[$username])) {
        return false;
    }
    
    $users[$username]['password_hash'] = self::hash($newPassword);
    
    return self::saveUsers($usersFile, $users);
}
```

Das heißt, `Auth::attempt()` kann ähnlich vorgehen.

### 2.4 `Auth::needsPasswordChange()` UI-Flag

Das Frontend prüft `window.cms_needs_password_change` — dieses Flag muss weiterhin korrekt arbeiten.

---

## Acceptance Criteria

- [ ] `Auth::hash()` verwendet `PASSWORD_ARGON2ID`
- [ ] `Auth::needsPasswordChange()` prüft auf `PASSWORD_ARGON2ID` statt `PASSWORD_BCRYPT`
- [ ] Bei erfolgreichem Login mit BCRYPT-Hash wird automatisch auf ARGON2ID migriert
- [ ] `Auth::changePassword()` verwendet ARGON2ID (folgt automatisch aus `Auth::hash()`)
- [ ] `Auth::attempt()` migriert BCRYPT→ARGON2ID transparent
- [ ] **Keine** bestehenden Benutzer werden ausgesperrt
- [ ] `password_needs_rehash()` wird in `Auth::attempt()` verwendet
- [ ] Tests: `Auth::hash()` gibt ARGON2ID-Hash zurück
- [ ] Tests: `Auth::needsPasswordChange()` erkennt BCRYPT-Hash als veraltet
- [ ] Tests: `Auth::attempt()` migriert Hash bei Login

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Bestehende Benutzer können sich nicht einloggen, wenn Migration fehlschlägt | Kritisch | Migration nur nach erfolgreichem `password_verify()` ausführen |
| `password_needs_rehash()` mit ARGON2ID nicht verfügbar (PHP < 8.0) | Mittel | PHP 8.1+ Required — prüfen ob Projekt PHP 8.1+ erzwingt |
| ARGON2ID auf älteren PHP-Versionen nicht verfügbar | Mittel | PHP 8.1+ Required — `PASSWORD_ARGON2ID` ab PHP 7.3 |
| `Auth::needsPasswordChange()` gibt false zurück, wenn Hash leer ist | Hoch | Empty-Check vor `password_get_info()` |
| Migration nur bei Login → Benutzer müssen sich neu einloggen | Niedrig | Akzeptabel — Sicherheitsgewinn rechtfertigt UX-Kontakt |

---

## Definition of Done

- [ ] `Auth::hash()` verwendet `PASSWORD_ARGON2ID`
- [ ] `Auth::needsPasswordChange()` korrekt aktualisiert
- [ ] Migration in `Auth::attempt()` implementiert
- [ ] Alle bestehenden Benutzer können sich weiterhin einloggen
- [ ] Tests für Hash-Generation, Migration, `needsPasswordChange()`
- [ ] Dokumentation: Password-Hashing-Strategie im README

---

## Nächste Schritte nach Done

- TASK-03: Atomic File Writes (unabhängig)
- TASK-04: Session-Regeneration nach Password-Change (abhängig von Auth-Änderungen)
