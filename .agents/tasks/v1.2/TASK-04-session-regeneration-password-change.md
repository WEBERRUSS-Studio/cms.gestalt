# TASK-04: Session-Regeneration nach Password-Change

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed | **Erstellt:** 2026-07-10 | **Abgeschlossen:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 0.5 Tage | **Impact:** Session-Hijacking-Schutz — verhindert dass gestohlene Sessions nach Password-Change weiterverwendet werden

---

## Hintergrund

Aktuell wird die Session-ID **nur bei Login** regeneriert (`session_regenerate_id(true)` in `Auth::attempt()`). Bei einem **Password-Change** bleibt die Session-ID unverändert.

**Szenario:**
1. Angreifer ergreift Session (Session-Hijacking, z.B. via XSS oder Netzwerk-Mitlesen)
2. Angreifer ändert Passwort über die Session → hat jetzt vollen Zugriff
3. Original-Benutzer kann sich nicht mehr einloggen (falsches Passwort)
4. Angreifer bleibt eingeloggt — **Session-ID wurde nicht regeneriert**

**Lösung:** Bei jedem Password-Change muss die Session-ID regeneriert werden.

---

## Aktuelle Code-Analyse

### 4.1 Wo wird `session_regenerate_id()` aufgerufen?

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `core/security/auth.php` | 83 | `Auth::attempt()` — **Login** (korrekt) |
| `api/login.php` | 55 | `Auth::attempt()` → indirekt über `Auth::attempt()` |

### 4.2 Wo wird Password geändert?

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `core/security/auth.php` | 470 | `Auth::changePassword()` — **kein** `session_regenerate_id()` |
| `api/users/change-password.php` | 47 | Ruft `Auth::changePassword()` auf — **kein** `session_regenerate_id()` |
| `api/users/create.php` | 54 | User-Creation — neuer User, keine bestehende Session |

### 4.3 `Auth::changePassword()` — aktueller Code

```php
// core/security/auth.php:470–490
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

**Problem:** Keine Session-Regeneration. Nach Password-Change bleibt die Session-ID gleich.

### 4.4 `Auth::attempt()` — wo Session-Regeneration passiert

```php
// core/security/auth.php:75–90
public static function attempt(string $username, string $password): bool
{
    self::startSession();
    
    $usersFile = self::getUsersFile();
    $users = self::loadUsers($usersFile);
    
    if (!isset($users[$username])) {
        return false;
    }
    
    $user = $users[$username];
    
    if (!password_verify($password, $user['password_hash'])) {
        return false;
    }
    
    // Session-Regeneration bei Login
    session_regenerate_id(true);  // ← Hier
    
    $_SESSION['auth'] = [
        'user_id' => $user['username'],
        'username' => $user['username'],
        'role' => $user['role'] ?? 'user',
        'logged_in' => true,
        'login_time' => time(),
    ];
    
    return true;
}
```

---

## Anforderungen

### 4.1 `Auth::changePassword()` — Session-Regeneration hinzufügen

```php
// core/security/auth.php
public static function changePassword(string $username, string $newPassword): bool
{
    self::startSession();  // Sicherstellen dass Session läuft
    
    $usersFile = self::getUsersFile();
    $users = self::loadUsers($usersFile);
    
    if (!isset($users[$username])) {
        return false;
    }
    
    $users[$username]['password_hash'] = self::hash($newPassword);
    
    if (!self::saveUsers($usersFile, $users)) {
        return false;
    }
    
    // Session-Regeneration nach Password-Change
    // Alte Session-Daten löschen und neue Session-ID generieren
    $oldSessionId = session_id();
    session_regenerate_id(true);
    $newSessionId = session_id();
    
    // Session-Daten beibehalten (Benutzer ist eingeloggt)
    // session_regenerate_id(true) löscht alte Session, aber neue Session
    // hat keine Daten — wir müssen $_SESSION neu setzen
    // 
    // ABER: session_regenerate_id(true) erstellt eine NEUE Session ohne Daten.
    // Besser: Session-Daten speichern, regenerieren, wiederherstellen.
    
    return true;
}
```

**Kritische Nuance:** `session_regenerate_id(true)` erstellt eine **neue leere Session**. Das bedeutet `$_SESSION` ist nach dem Aufruf leer. Wir müssen die Session-Daten **vor** der Regeneration speichern und **danach** wiederherstellen.

### 4.2 Korrekte Implementierung mit Session-Daten-Erhaltung

```php
// core/security/auth.php
public static function changePassword(string $username, string $newPassword): bool
{
    self::startSession();
    
    $usersFile = self::getUsersFile();
    $users = self::loadUsers($usersFile);
    
    if (!isset($users[$username])) {
        return false;
    }
    
    $users[$username]['password_hash'] = self::hash($newPassword);
    
    if (!self::saveUsers($usersFile, $users)) {
        return false;
    }
    
    // Session-Regeneration nach Password-Change
    // Session-Daten vor Regeneration speichern
    $sessionData = $_SESSION ?? [];
    
    // Alte Session komplett löschen und neue erstellen
    session_regenerate_id(true);
    
    // Session-Daten wiederherstellen
    $_SESSION = $sessionData;
    
    // Sicherstellen dass auth-Flag gesetzt ist
    if (!isset($_SESSION['auth']) || !isset($_SESSION['auth']['logged_in']) || !$_SESSION['auth']['logged_in']) {
        // Benutzer ist eingeloggt — Session-Daten wiederherstellen
        $_SESSION['auth'] = [
            'user_id' => $username,
            'username' => $username,
            'role' => $users[$username]['role'] ?? 'user',
            'logged_in' => true,
            'login_time' => $_SESSION['auth']['login_time'] ?? time(),
        ];
    }
    
    return true;
}
```

**Alternativ (sauberer):** Session-Regeneration nur durchführen, wenn Benutzer aktuell eingeloggt ist:

```php
public static function changePassword(string $username, string $newPassword): bool
{
    self::startSession();
    
    $usersFile = self::getUsersFile();
    $users = self::loadUsers($usersFile);
    
    if (!isset($users[$username])) {
        return false;
    }
    
    $users[$username]['password_hash'] = self::hash($newPassword);
    
    if (!self::saveUsers($usersFile, $users)) {
        return false;
    }
    
    // Nur Session-Regeneration wenn aktueller Benutzer sich selbst ändert
    // und eingeloggt ist
    if (self::check() && self::user()['username'] === $username) {
        self::regenerateSession();
    }
    
    return true;
}

private static function regenerateSession(): void
{
    $authData = $_SESSION['auth'] ?? [];
    session_regenerate_id(true);
    $_SESSION['auth'] = $authData;
}
```

### 4.3 `api/users/change-password.php` — keine Änderung nötig

Da `Auth::changePassword()` die Session-Regeneration durchführt, ist keine Änderung im API-Endpoint nötig.

### 4.4 Logout aller anderen Sessions

**Erweiterung (optional, aber empfohlen):** Wenn ein Benutzer sein Passwort ändert, sollten **alle anderen Sessions** dieses Benutzers ungültig gemacht werden.

```php
// Neue Methode in Auth-Klasse
public static function invalidateOtherSessions(string $username): void
{
    // Session-Speicherung muss erweitert werden um Session-Tracking pro User
    // z.B. $_SESSION['user_sessions'][$username][] = session_id()
    // Bei Password-Change: alle anderen Session-IDs löschen
}
```

**Bewertung:** Dies ist ein **v1.3-Feature** — zu komplex für v1.2. Nur Single-Session-Regeneration in v1.2.

---

## Acceptance Criteria

- [ ] `Auth::changePassword()` regeneriert Session-ID nach Password-Change
- [ ] Session-Daten (auth-Flag, username, role) bleiben nach Regeneration erhalten
- [ ] Nur der **eingeloggte Benutzer** der das Passwort ändert, erhält neue Session-ID
- [ ] Andere Benutzer-Sessions werden **nicht** beeinträchtigt
- [ ] `api/users/change-password.php` funktioniert weiterhin korrekt
- [ ] Tests: Password-Change regeneriert Session-ID
- [ ] Tests: Session-Daten bleiben nach Regeneration erhalten
- [ ] Tests: Nicht-eingeloggter Benutzer kann kein Password-Change auslösen (berechtigt durch Auth-Middleware)

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| `session_regenerate_id(true)` löscht $_SESSION — Datenverlust | Hoch | Session-Daten vor Regeneration speichern und wiederherstellen |
| Multi-Tab-Nutzung — jeder Tab hat eigene Session | Niedrig | `session_regenerate_id()` ist pro Session, nicht pro Tab |
| Session-Cookie wird nicht aktualisiert (alte Cookie bleibt) | Mittel | `session_regenerate_id()` aktualisiert das Cookie automatisch |
| Password-Change durch Admin für anderen Benutzer → keine Session-Regeneration | Niedrig | Korrekt — nur der eigene Password-Change sollte Session regenerieren |

---

## Definition of Done

- [ ] `Auth::changePassword()` regeneriert Session-ID
- [ ] Session-Daten bleiben nach Regeneration erhalten
- [ ] Tests vorhanden für Session-Regeneration
- [ ] Keine Regression in bestehender Login/Logout-Funktionalität

---

## Nächste Schritte nach Done

- TASK-05: XSS-Sicherstellung bei Str::markdown() (unabhängig)
- TASK-06: Core-Tests schreiben (blockiert durch TASK-01)
