<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Config;
use PHPUnit\Framework\TestCase;

/**
 * Config-Tests.
 *
 * Testet die Existenz und korrekten Werte aller Konstanten.
 */
class ConfigTest extends TestCase
{
    // ========================
    // Rate Limiting
    // ========================

    public function testRateLimitDefault(): void
    {
        $this->assertSame(100, Config::RATE_LIMIT_DEFAULT);
    }

    public function testRateLimitWindow(): void
    {
        $this->assertSame(900, Config::RATE_LIMIT_WINDOW);
    }

    public function testRateLimitLogin(): void
    {
        $this->assertSame(10, Config::RATE_LIMIT_LOGIN);
    }

    public function testRateLimitLoginWindow(): void
    {
        $this->assertSame(300, Config::RATE_LIMIT_LOGIN_WINDOW);
    }

    public function testRateLimitApi(): void
    {
        $this->assertSame(200, Config::RATE_LIMIT_API);
    }

    public function testRateLimitRetryAfter(): void
    {
        $this->assertSame(60, Config::RATE_LIMIT_RETRY_AFTER);
    }

    // ========================
    // Cache
    // ========================

    public function testCacheTtlDefault(): void
    {
        $this->assertSame(3600, Config::CACHE_TTL_DEFAULT);
    }

    public function testCacheTtlShort(): void
    {
        $this->assertSame(300, Config::CACHE_TTL_SHORT);
    }

    public function testCacheTtlLong(): void
    {
        $this->assertSame(86400, Config::CACHE_TTL_LONG);
    }

    public function testCacheCleanupInterval(): void
    {
        $this->assertSame(3600, Config::CACHE_CLEANUP_INTERVAL);
    }

    // ========================
    // File Uploads
    // ========================

    public function testMaxUploadSize(): void
    {
        $this->assertSame(10485760, Config::MAX_UPLOAD_SIZE);
    }

    public function testMaxImageUploadSize(): void
    {
        $this->assertSame(20971520, Config::MAX_IMAGE_UPLOAD_SIZE);
    }

    public function testMaxSingleFileSize(): void
    {
        $this->assertSame(52428800, Config::MAX_SINGLE_FILE_SIZE);
    }

    public function testAllowedImageTypes(): void
    {
        $this->assertIsArray(Config::ALLOWED_IMAGE_TYPES);
        $this->assertArrayHasKey('image/jpeg', Config::ALLOWED_IMAGE_TYPES);
        $this->assertArrayHasKey('image/png', Config::ALLOWED_IMAGE_TYPES);
        $this->assertArrayHasKey('image/gif', Config::ALLOWED_IMAGE_TYPES);
        $this->assertArrayHasKey('image/webp', Config::ALLOWED_IMAGE_TYPES);
        $this->assertArrayHasKey('image/svg+xml', Config::ALLOWED_IMAGE_TYPES);
    }

    public function testAllowedDocumentTypes(): void
    {
        $this->assertIsArray(Config::ALLOWED_DOCUMENT_TYPES);
        $this->assertArrayHasKey('application/pdf', Config::ALLOWED_DOCUMENT_TYPES);
        $this->assertArrayHasKey('text/plain', Config::ALLOWED_DOCUMENT_TYPES);
    }

    // ========================
    // Session
    // ========================

    public function testSessionLifetime(): void
    {
        $this->assertSame(86400, Config::SESSION_LIFETIME);
    }

    public function testSessionGcMaxLifetime(): void
    {
        $this->assertSame(86400, Config::SESSION_GC_MAX_LIFETIME);
    }

    // ========================
    // Authentication
    // ========================

    public function testPasswordMinLength(): void
    {
        $this->assertSame(8, Config::PASSWORD_MIN_LENGTH);
    }

    public function testPasswordMaxLength(): void
    {
        $this->assertSame(128, Config::PASSWORD_MAX_LENGTH);
    }

    public function testSessionTimeout(): void
    {
        $this->assertSame(1800, Config::SESSION_TIMEOUT);
    }

    public function testMaxFailedLogins(): void
    {
        $this->assertSame(5, Config::MAX_FAILED_LOGINS);
    }

    public function testLoginLockoutDuration(): void
    {
        $this->assertSame(900, Config::LOGIN_LOCKOUT_DURATION);
    }

    // ========================
    // Pagination
    // ========================

    public function testPaginationDefault(): void
    {
        $this->assertSame(20, Config::PAGINATION_DEFAULT);
    }

    public function testPaginationMax(): void
    {
        $this->assertSame(100, Config::PAGINATION_MAX);
    }

    public function testPaginationMin(): void
    {
        $this->assertSame(1, Config::PAGINATION_MIN);
    }

    // ========================
    // Logging
    // ========================

    public function testLogMaxSize(): void
    {
        $this->assertSame(10485760, Config::LOG_MAX_SIZE);
    }

    public function testLogRotationCount(): void
    {
        $this->assertSame(5, Config::LOG_ROTATION_COUNT);
    }

    // ========================
    // Backup
    // ========================

    public function testBackupMaxFiles(): void
    {
        $this->assertSame(10, Config::BACKUP_MAX_FILES);
    }

    public function testBackupMaxAgeDays(): void
    {
        $this->assertSame(30, Config::BACKUP_MAX_AGE_DAYS);
    }

    // ========================
    // Security
    // ========================

    public function testCsrfTokenLifetime(): void
    {
        $this->assertSame(86400, Config::CSRF_TOKEN_LIFETIME);
    }

    public function testTokenMinEntropyBits(): void
    {
        $this->assertSame(128, Config::TOKEN_MIN_ENTROPY_BITS);
    }

    // ========================
    // System
    // ========================

    public function testDefaultTimezone(): void
    {
        $this->assertSame('UTC', Config::DEFAULT_TIMEZONE);
    }

    public function testDefaultLocale(): void
    {
        $this->assertSame('en', Config::DEFAULT_LOCALE);
    }

    public function testMaxInputLength(): void
    {
        $this->assertSame(10000, Config::MAX_INPUT_LENGTH);
    }

    public function testMaxArrayDepth(): void
    {
        $this->assertSame(10, Config::MAX_ARRAY_DEPTH);
    }

    public function testMaxRedirectDepth(): void
    {
        $this->assertSame(5, Config::MAX_REDIRECT_DEPTH);
    }

    public function testJsonFlags(): void
    {
        $this->assertSame(
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            Config::JSON_FLAGS
        );
    }

    public function testJsonFlagsDebug(): void
    {
        $this->assertSame(
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
            Config::JSON_FLAGS_DEBUG
        );
    }

    // ========================
    // All constants exist
    // ========================

    public function testAllExpectedConstantsExist(): void
    {
        $reflection = new \ReflectionClass(Config::class);
        $constants = $reflection->getConstants();

        $expected = [
            'RATE_LIMIT_DEFAULT',
            'RATE_LIMIT_WINDOW',
            'RATE_LIMIT_LOGIN',
            'RATE_LIMIT_LOGIN_WINDOW',
            'RATE_LIMIT_API',
            'RATE_LIMIT_API_WINDOW',
            'RATE_LIMIT_RETRY_AFTER',
            'CACHE_TTL_DEFAULT',
            'CACHE_TTL_SHORT',
            'CACHE_TTL_LONG',
            'CACHE_CLEANUP_INTERVAL',
            'MAX_UPLOAD_SIZE',
            'MAX_IMAGE_UPLOAD_SIZE',
            'MAX_SINGLE_FILE_SIZE',
            'ALLOWED_IMAGE_TYPES',
            'ALLOWED_DOCUMENT_TYPES',
            'SESSION_LIFETIME',
            'SESSION_GC_probability',
            'SESSION_GC_MAX_LIFETIME',
            'PASSWORD_MIN_LENGTH',
            'PASSWORD_MAX_LENGTH',
            'SESSION_TIMEOUT',
            'MAX_FAILED_LOGINS',
            'LOGIN_LOCKOUT_DURATION',
            'PAGINATION_DEFAULT',
            'PAGINATION_MAX',
            'PAGINATION_MIN',
            'LOG_MAX_SIZE',
            'LOG_ROTATION_COUNT',
            'BACKUP_MAX_FILES',
            'BACKUP_MAX_AGE_DAYS',
            'DB_QUERY_CACHE_TTL',
            'DB_MAX_QUERY_TIME_MS',
            'CSRF_TOKEN_LIFETIME',
            'TOKEN_MIN_ENTROPY_BITS',
            'SECURITY_HEADER_MAX_AGE',
            'DEFAULT_TIMEZONE',
            'DEFAULT_LOCALE',
            'MAX_INPUT_LENGTH',
            'MAX_ARRAY_DEPTH',
            'MAX_REDIRECT_DEPTH',
            'JSON_FLAGS',
            'JSON_FLAGS_DEBUG',
        ];

        foreach ($expected as $constant) {
            $this->assertArrayHasKey(
                $constant,
                $constants,
                "Constant {$constant} does not exist."
            );
        }
    }
}
