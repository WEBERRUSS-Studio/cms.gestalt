# TASK-04: API-Tokens

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed | **Erstellt:** 2026-07-10 | **Abgeschlossen:** 2026-09-11
> **Abhängigkeiten:** TASK-02 (Events/Hooks) | **Vorgänger:** Keine
> **Geschätzt:** 3 Tage | **Impact:** API-Auth — Stateless API-Keys neben Session-Auth

---

## Hintergrund

Aktuell gibt es **nur Session-basierte Authentication**. Für CI/CD, externe Tools und Headless-Usage werden API-Tokens benötigt.

**Problem:**

1. Keine stateless API-Authentication
2. Keine API-Token-Verwaltung im Panel
3. Keine Token-Rotation
4. Keine Token-Permissions

---

## Anforderungen

### 4.1 API-Token-Model

```php
// core/auth/api-token.php
namespace gestalt;

class ApiToken
{
    private string $id;
    private string $name;
    private string $token; // Hashed
    private string $userId;
    private array $permissions;
    private int $expiresAt;
    private int $lastUsedAt;
    private int $createdAt;
    private int $updatedAt;
    
    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? uniqid('tok_');
        $this->name = $data['name'] ?? '';
        $this->token = $data['token'] ?? '';
        $this->userId = $data['user_id'] ?? '';
        $this->permissions = $data['permissions'] ?? ['*'];
        $this->expiresAt = $data['expires_at'] ?? 0;
        $this->lastUsedAt = $data['last_used_at'] ?? 0;
        $this->createdAt = $data['created_at'] ?? time();
        $this->updatedAt = $data['updated_at'] ?? time();
    }
    
    public function getId(): string { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getToken(): string { return $this->token; }
    public function getUserId(): string { return $this->userId; }
    public function getPermissions(): array { return $this->permissions; }
    public function getExpiresAt(): int { return $this->expiresAt; }
    public function getLastUsedAt(): int { return $this->lastUsedAt; }
    public function getCreatedAt(): int { return $this->createdAt; }
    public function getUpdatedAt(): int { return $this->updatedAt; }
    
    public function isExpired(): bool
    {
        if ($this->expiresAt === 0) return false; // Never expires
        return time() > $this->expiresAt;
    }
    
    public function hasPermission(string $permission): bool
    {
        if (in_array('*', $this->permissions)) return true;
        return in_array($permission, $this->permissions);
    }
    
    public function touch(): void
    {
        $this->lastUsedAt = time();
        $this->updatedAt = time();
    }
}
```

### 4.2 ApiTokenManager

```php
// core/auth/api-token-manager.php
namespace gestalt;

class ApiTokenManager
{
    private static string $tokensFile = CONTENT_DIR . '/api_tokens.yml';
    
    /**
     * Erstellt ein neues API-Token.
     */
    public static function create(string $name, array $permissions = ['*'], ?int $expiresInDays = null): ApiToken
    {
        $token = bin2hex(random_bytes(32));
        $hashedToken = password_hash($token, PASSWORD_ARGON2ID);
        
        $tokenData = [
            'id' => uniqid('tok_'),
            'name' => $name,
            'token' => $hashedToken,
            'user_id' => Auth::user()['username'] ?? '',
            'permissions' => $permissions,
            'expires_at' => $expiresInDays ? time() + ($expiresInDays * 86400) : 0,
            'last_used_at' => 0,
            'created_at' => time(),
            'updated_at' => time(),
        ];
        
        $tokens = self::loadTokens();
        $tokens[$tokenData['id']] = $tokenData;
        self::saveTokens($tokens);
        
        // Return token only once — show to user
        $tokenData['token'] = $token;
        
        HookManager::action(HookNames::API_TOKEN_CREATED, new ApiToken($tokenData));
        
        return new ApiToken($tokenData);
    }
    
    /**
     * Validiert ein API-Token.
     */
    public static function validate(string $token): ?ApiToken
    {
        $tokens = self::loadTokens();
        
        foreach ($tokens as $data) {
            if (password_verify($token, $data['token'])) {
                $apiToken = new ApiToken($data);
                
                if ($apiToken->isExpired()) {
                    return null;
                }
                
                $apiToken->touch();
                $tokens[$apiToken->getId()] = [
                    'last_used_at' => $apiToken->getLastUsedAt(),
                    'updated_at' => time(),
                ] + $data;
                self::saveTokens($tokens);
                
                return $apiToken;
            }
        }
        
        return null;
    }
    
    /**
     * Revoked ein API-Token.
     */
    public static function revoke(string $tokenId): bool
    {
        $tokens = self::loadTokens();
        
        if (!isset($tokens[$tokenId])) {
            return false;
        }
        
        unset($tokens[$tokenId]);
        self::saveTokens($tokens);
        
        HookManager::action(HookNames::API_TOKEN_REVOKED, $tokenId);
        
        return true;
    }
    
    /**
     * Gibt alle Tokens eines Benutzers zurück.
     */
    public static function getUserTokens(string $userId): array
    {
        $tokens = self::loadTokens();
        $userTokens = [];
        
        foreach ($tokens as $data) {
            if ($data['user_id'] === $userId) {
                $apiToken = new ApiToken($data);
                // Don't expose token hash
                $userTokens[] = [
                    'id' => $apiToken->getId(),
                    'name' => $apiToken->getName(),
                    'permissions' => $apiToken->getPermissions(),
                    'expires_at' => $apiToken->getExpiresAt(),
                    'last_used_at' => $apiToken->getLastUsedAt(),
                    'created_at' => $apiToken->getCreatedAt(),
                ];
            }
        }
        
        return $userTokens;
    }
    
    private static function loadTokens(): array
    {
        if (!is_file(self::$tokensFile)) {
            return [];
        }
        
        return yaml_parse_file(self::$tokensFile) ?: [];
    }
    
    private static function saveTokens(array $tokens): void
    {
        $content = "---\n" . yaml_emit($tokens, YAML_UTF8_OUTPUT);
        atomicFilePutContents(self::$tokensFile, $content);
    }
}
```

### 4.3 API-Token-Authentication in Request

```php
// core/request.php
class Request
{
    private ?ApiToken $apiToken = null;
    
    public function __construct()
    {
        // Check for API-Token header
        $token = $this->getHeader('X-API-Token') ?? $_SERVER['HTTP_X_API_TOKEN'] ?? null;
        
        if ($token) {
            $this->apiToken = ApiTokenManager::validate($token);
        }
    }
    
    public function getApiToken(): ?ApiToken
    {
        return $this->apiToken;
    }
    
    public function isApiTokenAuthenticated(): bool
    {
        return $this->apiToken !== null;
    }
    
    public function requireApiToken(): void
    {
        if (!$this->isApiTokenAuthenticated()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'API token required.']);
            exit;
        }
    }
}
```

### 4.4 API-Endpoint für Token-Management

```php
// api/tokens/index.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireAuth();

$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        $tokens = ApiTokenManager::getUserTokens(Auth::user()['username']);
        echo json_encode(['success' => true, 'data' => $tokens]);
        break;
    
    case 'create':
        $name = $_POST['name'] ?? '';
        $permissions = $_POST['permissions'] ?? ['*'];
        $expiresInDays = (int)($_POST['expires_in_days'] ?? 0);
        
        if (empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Token name required.']);
            exit;
        }
        
        $token = ApiTokenManager::create($name, $permissions, $expiresInDays);
        echo json_encode(['success' => true, 'data' => $token]);
        break;
    
    case 'revoke':
        $tokenId = $_POST['token_id'] ?? '';
        
        if (empty($tokenId)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Token ID required.']);
            exit;
        }
        
        ApiTokenManager::revoke($tokenId);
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

- [x] `ApiToken`-Model erstellt
- [x] `ApiTokenManager` erstellt
- [x] API-Token-Authentication in Request
- [x] API-Endpoints für Token-Management
- [x] Panel-UI für Token-Verwaltung
- [x] Token-Permissions funktionieren
- [x] Token-Rotation funktioniert
- [x] Tests: Token-Erstellung funktioniert
- [x] Tests: Token-Validierung funktioniert
- [x] Tests: Token-Revocation funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Token im Klartext speichern | Hoch | Nur Hash speichern, Token nur bei Creation anzeigen |
| Token-Leak durch Logs | Mittel | Token nicht loggen |
| Breaking Change für bestehende API | Niedrig | Session-Auth bleibt erhalten |

---

## Definition of Done

- [x] ApiToken-Model implementiert
- [x] ApiTokenManager implementiert
- [x] API-Endpoints erstellt
- [x] Panel-UI für Token-Verwaltung
- [x] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-05: Global Field Group Registry (unabhängig)
- TASK-07: Webhooks (abhängig von HOOKS-02)

---

## Verifikation (2026-12-11, board-recheck — Tabelle richtiggestellt: die Datei sagte längst ✅, die Tabelle 🔵)

**Urteil: DONE, mit dokumentierter Abweichung vom Skizzen-Design.** Modell
`core/security/api-token.php:17`, Manager `core/security/api-token-manager.php:20`
(Store `content/api_tokens.json` `:61`, gehärtet durch
`core/migrations/10200_to_10201-harden-api-tokens.php`). Die **§4.3-Skizze
wollte die Token-Auflösung in `Request`** — real sitzt sie in **`Auth`**:
`apiToken():430`, `isApiTokenAuth():452`, `tokenHeaderValue():467`
(X-API-Token, `Authorization: Bearer`), `userForToken():495+` mit
`'auth' => 'api-token'`; Token vor Session in `Auth::user():400-415`.
Das ist die bessere Stelle — der Nutzer- Kontext inkl. Role-Resolving bleibt
an einem Ort, und `Request` bleibt Transport. Endpunkte
`api/tokens/{index,create,revoke,rotate}.php` (Gate `user.manage`,
`Csrf::require()`, `RateLimiter::attempt('token-create',10,60)`);
Panel `#/api-tokens` (`panel/index.php:161`, `app.js:3871-3898`).
Gepinnt: `ApiTokenTest`, `ApiTokenManagerTest`, `AuthApiTokenTest`, e2e
`60-users-tokens.spec.js:219-370`, `panelTokenNameAttributeEscaping.test.js:134`.
