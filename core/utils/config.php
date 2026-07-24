<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Configuration Constants
 *
 * Centralized constants for magic numbers used throughout gestalt CMS.
 * Replaces hardcoded values with named constants for maintainability.
 */
class Config
{
    // ========================
    // Rate Limiting
    // ========================

    /**
     * Default rate limit: requests per window.
     */
    public const RATE_LIMIT_DEFAULT = 100;

    /**
     * Rate limit window in seconds (15 minutes).
     */
    public const RATE_LIMIT_WINDOW = 900;

    /**
     * Login rate limit: failed attempts per window.
     */
    public const RATE_LIMIT_LOGIN = 10;

    /**
     * Login rate limit window in seconds (5 minutes).
     */
    public const RATE_LIMIT_LOGIN_WINDOW = 300;

    /**
     * API rate limit: requests per window.
     */
    public const RATE_LIMIT_API = 200;

    /**
     * API rate limit window in seconds (15 minutes).
     */
    public const RATE_LIMIT_API_WINDOW = 900;

    /**
     * Too Many Requests retry-after seconds.
     */
    public const RATE_LIMIT_RETRY_AFTER = 60;

    // ========================
    // Cache
    // ========================

    /**
     * Default cache TTL in seconds (1 hour).
     */
    public const CACHE_TTL_DEFAULT = 3600;

    /**
     * Short cache TTL in seconds (5 minutes).
     */
    public const CACHE_TTL_SHORT = 300;

    /**
     * Long cache TTL in seconds (24 hours).
     */
    public const CACHE_TTL_LONG = 86400;

    /**
     * Cache cleanup interval in seconds (1 hour).
     */
    public const CACHE_CLEANUP_INTERVAL = 3600;

    // ========================
    // File Uploads
    // ========================

    /**
     * Maximum file upload size in bytes (10 MB).
     */
    public const MAX_UPLOAD_SIZE = 10485760;

    /**
     * Maximum image upload size in bytes (20 MB).
     */
    public const MAX_IMAGE_UPLOAD_SIZE = 20971520;

    /**
     * Maximum single file size in bytes (50 MB).
     */
    public const MAX_SINGLE_FILE_SIZE = 52428800;

    /**
     * Allowed image MIME types.
     */
    public const ALLOWED_IMAGE_TYPES = [
        'image/jpeg' => '.jpg',
        'image/png' => '.png',
        'image/gif' => '.gif',
        'image/webp' => '.webp',
        'image/svg+xml' => '.svg',
    ];

    /**
     * Allowed document MIME types.
     */
    public const ALLOWED_DOCUMENT_TYPES = [
        'application/pdf' => '.pdf',
        'application/msword' => '.doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => '.docx',
        'text/plain' => '.txt',
        'text/csv' => '.csv',
    ];

    // ========================
    // Session
    // ========================

    /**
     * Session lifetime in seconds (24 hours).
     */
    public const SESSION_LIFETIME = 86400;

    /**
     * Session GC probability (1%).
     */
    public const SESSION_GC_probability = 1;

    /**
     * Session GC max lifetime in seconds (24 hours).
     */
    public const SESSION_GC_MAX_LIFETIME = 86400;

    // ========================
    // Authentication
    // ========================

    /**
     * Password minimum length.
     */
    public const PASSWORD_MIN_LENGTH = 8;

    /**
     * Password maximum length.
     */
    public const PASSWORD_MAX_LENGTH = 128;

    /**
     * Session timeout in seconds of inactivity (30 minutes).
     */
    public const SESSION_TIMEOUT = 1800;

    /**
     * Maximum failed login attempts before lockout.
     */
    public const MAX_FAILED_LOGINS = 5;

    /**
     * Login lockout duration in seconds (15 minutes).
     */
    public const LOGIN_LOCKOUT_DURATION = 900;

    // ========================
    // Pagination
    // ========================

    /**
     * Default items per page.
     */
    public const PAGINATION_DEFAULT = 20;

    /**
     * Maximum items per page.
     */
    public const PAGINATION_MAX = 100;

    /**
     * Minimum items per page.
     */
    public const PAGINATION_MIN = 1;

    // ========================
    // Logging
    // ========================

    /**
     * Maximum log file size in bytes (10 MB).
     */
    public const LOG_MAX_SIZE = 10485760;

    /**
     * Number of rotated log files to keep.
     */
    public const LOG_ROTATION_COUNT = 5;

    // ========================
    // Backup
    // ========================

    /**
     * Maximum number of backup files to keep.
     */
    public const BACKUP_MAX_FILES = 10;

    /**
     * Maximum backup age in days.
     */
    public const BACKUP_MAX_AGE_DAYS = 30;

    // ========================
    // Database
    // ========================

    /**
     * Default query cache TTL in seconds.
     */
    public const DB_QUERY_CACHE_TTL = 300;

    /**
     * Maximum query time in milliseconds before warning.
     */
    public const DB_MAX_QUERY_TIME_MS = 1000;

    // ========================
    // Security
    // ========================

    /**
     * CSRF token lifetime in seconds (24 hours).
     */
    public const CSRF_TOKEN_LIFETIME = 86400;

    /**
     * Minimum entropy for secure tokens in bits.
     */
    public const TOKEN_MIN_ENTROPY_BITS = 128;

    /**
     * Default security header max-age (1 day).
     */
    public const SECURITY_HEADER_MAX_AGE = 86400;

    // ========================
    // System
    // ========================

    /**
     * Default timezone.
     */
    public const DEFAULT_TIMEZONE = 'UTC';

    /**
     * Default locale.
     */
    public const DEFAULT_LOCALE = 'en';

    /**
     * Maximum string length for user input.
     */
    public const MAX_INPUT_LENGTH = 10000;

    /**
     * Maximum array depth for nested data.
     */
    public const MAX_ARRAY_DEPTH = 10;

    /**
     * Maximum redirect depth.
     */
    public const MAX_REDIRECT_DEPTH = 5;

    /**
     * Default JSON encode flags.
     */
    public const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * Default JSON encode flags for debug mode.
     */
    public const JSON_FLAGS_DEBUG = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
}
