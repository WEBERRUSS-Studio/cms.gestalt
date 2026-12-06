# TASK-02: Events/Hooks Formalisierung

> **Priorität:** 🔴 Kritisch | **Status:** 🟡 In Progress | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 4 Tage | **Impact:** Foundation — Plugins können in Core-Events eingreifen

---

## Hintergrund

Aktuell gibt es **keine formale Hook-Struktur**. Plugins können nicht in Core-Operationen eingreifen (z.B. before/after entry.save).

**Aktueller Code:**
```php
// modules/content/src/entries/entry.php
class Entry
{
    public function save(): bool
    {
        // ... Save logic
        
        // Keine Hooks!
        // Plugin-Entwickler müssen Entry-Klasse erweitern — nicht möglich
        
        return true;
    }
}
```

**Problem:**
1. Keine Extension-Points für Plugins
2. Plugins können nicht in Core-Operationen eingreifen
3. Keine before/after/filter Hooks

---

## Anforderungen

### 2.1 HookManager-Klasse

```php
// core/events/hook-manager.php
namespace gestalt;

class HookManager
{
    private static array $hooks = [];
    private static array $listeners = [];
    
    /**
     * Registriert einen Hook.
     */
    public static function register(string $name, string $type = 'action'): void
    {
        if (!in_array($type, ['action', 'filter', 'action_priority', 'filter_priority'])) {
            throw new \InvalidArgumentException("Invalid hook type: {$type}");
        }
        
        self::$hooks[$name] = [
            'type' => $type,
            'priority' => 10, // Default priority
        ];
    }
    
    /**
     * Registriert einen Listener für einen Hook.
     */
    public static function listen(string $hook, callable $callback, int $priority = 10): void
    {
        if (!isset(self::$hooks[$hook])) {
            throw new \InvalidArgumentException("Hook not registered: {$hook}");
        }
        
        if (!isset(self::$listeners[$hook])) {
            self::$listeners[$hook] = [];
        }
        
        self::$listeners[$hook][$priority][] = $callback;
        
        // Sort listeners by priority
        ksort(self::$listeners[$hook], SORT_NUMERIC);
    }
    
    /**
     * Feuert einen Action-Hook.
     */
    public static function action(string $hook, mixed ...$args): void
    {
        self::fire($hook, $args);
    }
    
    /**
     * Feuert einen Filter-Hook.
     */
    public static function filter(string $hook, mixed $value, mixed ...$args): mixed
    {
        return self::fire($hook, [$value, ...$args], true);
    }
    
    /**
     * Feuert einen Hook.
     */
    private static function fire(string $hook, array $args, bool $isFilter = false): mixed
    {
        if (!isset(self::$listeners[$hook])) {
            return $isFilter ? ($args[0] ?? null) : null;
        }
        
        $value = $args[0] ?? null;
        
        foreach (self::$listeners[$hook] as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                try {
                    if ($isFilter) {
                        $value = call_user_func($callback, $value, ...array_slice($args, 1));
                    } else {
                        call_user_func($callback, ...$args);
                    }
                } catch (\Throwable $e) {
                    error_log("[HOOK] Error in hook {$hook}: " . $e->getMessage());
                    // Continue executing other listeners
                }
            }
        }
        
        return $isFilter ? $value : null;
    }
    
    /**
     * Entfernt einen Listener.
     */
    public static function remove(string $hook, callable $callback, int $priority = 10): void
    {
        if (!isset(self::$listeners[$hook][$priority])) {
            return;
        }
        
        foreach (self::$listeners[$hook][$priority] as $key => $registeredCallback) {
            if ($registeredCallback === $callback) {
                unset(self::$listeners[$hook][$priority][$key]);
                break;
            }
        }
    }
    
    /**
     * Gibt alle registrierten Hooks zurück.
     */
    public static function getHooks(): array
    {
        return self::$hooks;
    }
    
    /**
     * Gibt alle Listener für einen Hook zurück.
     */
    public static function getListeners(string $hook): array
    {
        return self::$listeners[$hook] ?? [];
    }
    
    /**
     * Löscht alle Hooks und Listener (für Tests).
     */
    public static function clear(): void
    {
        self::$hooks = [];
        self::$listeners = [];
    }
}
```

### 2.2 HookNames-Konstanten

```php
// core/events/hook-names.php
namespace gestalt;

class HookNames
{
    // Entry Hooks
    const ENTRY_BEFORE_SAVE = 'entry.before_save';
    const ENTRY_AFTER_SAVE = 'entry.after_save';
    const ENTRY_BEFORE_DELETE = 'entry.before_delete';
    const ENTRY_AFTER_DELETE = 'entry.after_delete';
    const ENTRY_BEFORE_CREATE = 'entry.before_create';
    const ENTRY_AFTER_CREATE = 'entry.after_create';
    const ENTRY_BEFORE_TRASH = 'entry.before_trash';
    const ENTRY_AFTER_TRASH = 'entry.after_trash';
    const ENTRY_BEFORE_RESTORE = 'entry.before_restore';
    const ENTRY_AFTER_RESTORE = 'entry.after_restore';
    
    // Collection Hooks
    const COLLECTION_BEFORE_SAVE = 'collection.before_save';
    const COLLECTION_AFTER_SAVE = 'collection.after_save';
    const COLLECTION_BEFORE_DELETE = 'collection.before_delete';
    const COLLECTION_AFTER_DELETE = 'collection.after_delete';
    
    // Page Hooks
    const PAGE_BEFORE_SAVE = 'page.before_save';
    const PAGE_AFTER_SAVE = 'page.after_save';
    const PAGE_BEFORE_DELETE = 'page.before_delete';
    const PAGE_AFTER_DELETE = 'page.after_delete';
    
    // User Hooks
    const USER_BEFORE_REGISTER = 'user.before_register';
    const USER_AFTER_REGISTER = 'user.after_register';
    const USER_BEFORE_LOGIN = 'user.before_login';
    const USER_AFTER_LOGIN = 'user.after_login';
    const USER_BEFORE_LOGOUT = 'user.before_logout';
    const USER_AFTER_LOGOUT = 'user.after_logout';
    const USER_BEFORE_CHANGE_PASSWORD = 'user.before_change_password';
    const USER_AFTER_CHANGE_PASSWORD = 'user.after_change_password';
    
    // File Hooks
    const FILE_BEFORE_UPLOAD = 'file.before_upload';
    const FILE_AFTER_UPLOAD = 'file.after_upload';
    const FILE_BEFORE_DELETE = 'file.before_delete';
    const FILE_AFTER_DELETE = 'file.after_delete';
    
    // Plugin Hooks
    const PLUGIN_BEFORE_ACTIVATE = 'plugin.before_activate';
    const PLUGIN_AFTER_ACTIVATE = 'plugin.after_activate';
    const PLUGIN_BEFORE_DEACTIVATE = 'plugin.before_deactivate';
    const PLUGIN_AFTER_DEACTIVATE = 'plugin.after_deactivate';
    
    // Core Hooks
    const CORE_BOOTSTRAP = 'core.bootstrap';
    const CORE_SHUTDOWN = 'core.shutdown';
    const CORE_ERROR = 'core.error';
    
    // Filter Hooks (return modified value)
    const ENTRY_SAVE_DATA = 'entry.save_data';
    const ENTRY_DELETE_DATA = 'entry.delete_data';
    const COLLECTION_SAVE_DATA = 'collection.save_data';
    const PAGE_SAVE_DATA = 'page.save_data';
    const USER_REGISTER_DATA = 'user.register_data';
    const USER_LOGIN_DATA = 'user.login_data';
}
```

### 2.3 Hooks in Core-Operationen einfügen

```php
// modules/content/src/entries/entry.php
class Entry
{
    public function save(): bool
    {
        // before_save hook
        HookManager::action(HookNames::ENTRY_BEFORE_SAVE, $this);
        
        // Filter save data
        $data = HookManager::filter(HookNames::ENTRY_SAVE_DATA, [
            'fields' => $this->fields,
            'entry' => $this,
        ]);
        
        // ... Save logic
        
        // after_save hook
        HookManager::action(HookNames::ENTRY_AFTER_SAVE, $this);
        
        return true;
    }
    
    public function delete(): bool
    {
        // before_delete hook
        HookManager::action(HookNames::ENTRY_BEFORE_DELETE, $this);
        
        // ... Delete logic
        
        // after_delete hook
        HookManager::action(HookNames::ENTRY_AFTER_DELETE, $this);
        
        return true;
    }
}
```

### 2.4 Plugin-Integration

```php
// plugins/example-plugin/index.php
namespace gestalt\plugins\example;

class Plugin
{
    public function register(): void
    {
        // Listen to entry save hook
        HookManager::listen(HookNames::ENTRY_AFTER_SAVE, function($entry) {
            // Log entry save
            Log::info("Entry saved: {$entry->getSlug()}");
        });
        
        // Filter entry data before save
        HookManager::listen(HookNames::ENTRY_SAVE_DATA, function($data) {
            // Add timestamp
            $data['fields']['updated_at'] = time();
            return $data;
        });
    }
}
```

---

## Acceptance Criteria

- [ ] `HookManager`-Klasse erstellt
- [ ] `HookNames`-Konstanten definiert
- [ ] Hooks in Core-Operationen eingefügt (Entry, Collection, Page, User, File, Plugin)
- [ ] Plugins können Hooks registrieren
- [ ] Priority-Sorting funktioniert
- [ ] Error-Handling: Hook-Fehler brechen nicht den Core-Flow ab
- [ ] Tests: Hook-Registrierung funktioniert
- [ ] Tests: Hooks werden korrekt gefeuert
- [ ] Tests: Priority-Sorting funktioniert
- [ ] Tests: Error-Handling funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Hook-Fehler brechen Core-Flow ab | Hoch | Error-Handling: Fehler loggen, aber weitermachen |
| Performance: Zu viele Hooks | Mittel | Hooks nur bei Bedarf aktivieren |
| Breaking Change für bestehende Plugins | Hoch | Backward-Compatibility-Schicht einbauen |

---

## Definition of Done

- [ ] HookManager implementiert
- [ ] HookNames-Konstanten definiert
- [ ] Hooks in Core-Operationen eingefügt
- [ ] Plugin-Integration funktioniert
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-03: CLI Tool (unabhängig)
- TASK-04: API-Tokens (abhängig von HOOKS-02)
- TASK-07: Webhooks (abhängig von HOOKS-02)
- TASK-11: Plugin Generator (abhängig von HOOKS-02)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `core/events/events.php` (on/dispatch/**before/after/filter/filterApply**, Priority, try/catch pro Listener); `core/events/hook-names.php` (24 Konstanten + all()); `event()`-Helper; Plugin-Hooks; Tests: EventsTest/HookNamesTest/PluginHooksTest.

**Offen:** HookNames werden im Core **nicht** gefeuert (Entry/Page-Lifezyklen nutzen andere String-Namen); keine before_-Events bei save/delete; `filterApply()` nirgends auf den Datenfluss angewendet.
