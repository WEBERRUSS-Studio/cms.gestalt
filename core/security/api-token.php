<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - API Token
 *
 * Value object for a stateless API credential. Tokens authenticate
 * headless/CI clients against the API without a session cookie.
 *
 * Security: the stored `token` field holds an ARGON2ID hash, never
 * the plaintext. The plaintext exists only at creation/rotation time
 * and is shown to the user exactly once.
 */
class ApiToken
{
    private string $id;
    private string $name;
    private string $token;
    private string $userId;
    private array $permissions;
    private int $expiresAt;
    private int $lastUsedAt;
    private int $createdAt;
    private int $updatedAt;

    /**
     * @param array $data Token data (snake_case keys, as stored).
     */
    public function __construct(array $data = [])
    {
        $this->id = (string) ($data['id'] ?? uniqid('tok_', true));
        $this->name = (string) ($data['name'] ?? '');
        $this->token = (string) ($data['token'] ?? '');
        $this->userId = (string) ($data['user_id'] ?? '');
        $this->permissions = array_values(array_map('strval', (array) ($data['permissions'] ?? ['*'])));
        $this->expiresAt = (int) ($data['expires_at'] ?? 0);
        $this->lastUsedAt = (int) ($data['last_used_at'] ?? 0);
        $this->createdAt = (int) ($data['created_at'] ?? time());
        $this->updatedAt = (int) ($data['updated_at'] ?? time());
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The stored token hash (ARGON2ID). Never the plaintext.
     */
    public function getToken(): string
    {
        return $this->token;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    /**
     * @return string[] Permission names, or ['*'] for unrestricted.
     */
    public function getPermissions(): array
    {
        return $this->permissions;
    }

    /**
     * @return int Unix timestamp, 0 = never expires.
     */
    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    /**
     * @return int Unix timestamp, 0 = never used.
     */
    public function getLastUsedAt(): int
    {
        return $this->lastUsedAt;
    }

    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): int
    {
        return $this->updatedAt;
    }

    /**
     * @return bool True if the token has an expiry in the past.
     */
    public function isExpired(): bool
    {
        if ($this->expiresAt === 0) {
            return false; // Never expires
        }
        return time() > $this->expiresAt;
    }

    /**
     * Check if this token grants a specific permission.
     *
     * ['*'] grants everything; an explicit list grants exactly its
     * members. Note: even a full-privilege token only exercises the
     * role permissions of its bound user (see Auth::hasPermission).
     */
    public function hasPermission(string $permission): bool
    {
        if (in_array('*', $this->permissions, true)) {
            return true;
        }
        return in_array($permission, $this->permissions, true);
    }

    /**
     * Mark the token as used (refreshes last_used_at / updated_at).
     */
    public function touch(): void
    {
        $this->lastUsedAt = time();
        $this->updatedAt = time();
    }

    /**
     * Public representation — NEVER includes the token hash.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'user_id' => $this->userId,
            'permissions' => $this->permissions,
            'expires_at' => $this->expiresAt,
            'last_used_at' => $this->lastUsedAt,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
