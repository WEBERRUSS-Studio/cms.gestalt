<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Logger
 *
 * file-based logging system with severity levels.
 * Logs are organized by month in the .logs directory.
 */
class Log
{
    /**
     * log severity levels.
     */
    const DEBUG = 0;
    const INFO = 1;
    const WARNING = 2;
    const ERROR = 3;
    const CRITICAL = 4;

    /**
     * Human-readable level names.
     *
     * @var array<int, string>
     */
    protected static array $levels = [
        self::DEBUG => 'DEBUG',
        self::INFO => 'INFO',
        self::WARNING => 'WARNING',
        self::ERROR => 'ERROR',
        self::CRITICAL => 'CRITICAL',
    ];

    /**
     * Minimum log level threshold.
     *
     * @var int|null
     */
    protected static ?int $minLevel = null;

    /**
     * Logs directory path.
     *
     * @var string|null
     */
    protected static ?string $logDir = null;

    /**
     * Get the logs directory, creating it if necessary.
     *
     * @return string Absolute path to the logs directory.
     */
    protected static function getLogDir(): string
    {
        if (self::$logDir === null) {
            self::$logDir = defined('BASE_PATH') ? BASE_PATH . '/.logs' : __DIR__ . '/../../.logs';
        }
        if (!is_dir(self::$logDir)) {
            // @-suppressed by intent: a failing mkdir must never surface as a
            // PHP warning — API endpoints turn warnings into HTTP 500.
            @mkdir(self::$logDir, 0750, true);
        }
        return self::$logDir;
    }

    /**
     * Get the minimum log level from configuration.
     *
     * @return int The minimum severity level to log.
     */
    protected static function getMinLevel(): int
    {
        if (self::$minLevel === null) {
            $configFile = site_config_file();
            if (file_exists($configFile)) {
                $config = include $configFile;
                self::$minLevel = $config['log']['level'] ?? self::INFO;
            } else {
                self::$minLevel = self::INFO;
            }
        }
        return self::$minLevel;
    }

    /**
     * Check if a log level is enabled.
     *
     * @param int|string $level The level to check.
     * @return bool True if the level is enabled.
     */
    protected static function isLevelEnabled(int|string $level): bool
    {
        // Normalize string levels to their numeric equivalent
        if (is_string($level)) {
            $constants = [
                'DEBUG' => self::DEBUG,
                'INFO' => self::INFO,
                'WARNING' => self::WARNING,
                'ERROR' => self::ERROR,
                'CRITICAL' => self::CRITICAL,
            ];
            $level = $constants[strtoupper($level)] ?? self::INFO;
        }
        return $level >= self::getMinLevel();
    }

    /**
     * Write a log entry at the specified severity level.
     *
     * @param int|string $level One of Log::DEBUG, Log::INFO, Log::WARNING, Log::ERROR, Log::CRITICAL, or their string names.
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    protected static function write(int|string $level, string $message, array $context = []): void
    {
        if (!self::isLevelEnabled($level)) {
            return;
        }

        // Normalize level to string name for output
        $levelName = is_string($level) ? strtoupper($level) : (self::$levels[$level] ?? 'UNKNOWN');

        try {
            $dir = self::getLogDir();
            $date = date('Y-m');
            $logFile = $dir . "/{$date}.log";
            $directory = dirname($logFile);

            if (!is_dir($directory)) {
                @mkdir($directory, 0750, true);
            }

            $contextString = !empty($context) ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : '';
            $logEntry = sprintf('[%s] [%s] %s%s' . PHP_EOL, date('Y-m-d H:i:s'), $levelName, $message, $contextString);

            // @-suppressed by intent: an unwritable log file (DAC/SELinux on
            // hardened hosts) must not emit a PHP warning — the API error
            // handler converts warnings into HTTP 500 and used to brick every
            // logging request (panel incident 2026-09-20). $result === false
            // below remains the failure signal.
            $result = @file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
            if ($result === false) {
                // Silent fallback — log failure without exposing internal paths
                error_log('[gestalt] Failed to write to log file.');
            }
        } catch (\Throwable $e) {
            error_log('[gestalt] log error: ' . $e->getMessage());
        }
    }

    /**
     * log a debug message.
     *
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    /**
     * The logs directory by door (OPR-08): the heartbeat pattern of
     * bin/backup.sh places its status file under the install's logs dir, and
     * the scheduled-publishing heartbeat follows it. A public door beats a
     * second derivation of BASE_PATH/.logs — two sources drift (QUALITY-37's
     * class), one door cannot.
     */
    public static function dir(): string
    {
        return self::getLogDir();
    }

    public static function debug(string $message, array $context = []): void
    {
        self::write(self::DEBUG, $message, $context);
    }

    /**
     * log an informational message.
     *
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    public static function info(string $message, array $context = []): void
    {
        self::write(self::INFO, $message, $context);
    }

    /**
     * log a warning message.
     *
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    public static function warning(string $message, array $context = []): void
    {
        self::write(self::WARNING, $message, $context);
    }

    /**
     * log an error message.
     *
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    public static function error(string $message, array $context = []): void
    {
        self::write(self::ERROR, $message, $context);
    }

    /**
     * log a critical message.
     *
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    public static function critical(string $message, array $context = []): void    {
        self::write(self::CRITICAL, $message, $context);
    }
}
