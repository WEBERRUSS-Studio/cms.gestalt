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
                $raw = $config['log']['level'] ?? self::INFO;
                // OPR-07: the knob is written as a name ('info') in the
                // config — the property is ?int, and a string assignment used
                // to TypeError the whole request (the e2e measured it the day
                // config.example.php documented the knob). One resolver.
                self::$minLevel = is_int($raw) || is_string($raw)
                    ? self::levelConstant($raw)
                    : self::INFO;
            } else {
                self::$minLevel = self::INFO;
            }
        }
        return self::$minLevel;
    }

    /**
     * The one level-name door (OPR-07): names normalize to their constants,
     * ints pass through, anything else is INFO. Both callers (the config read
     * and the per-call check) resolve through it — a second mapping would
     * drift (QUALITY-37's class).
     */
    private static function levelConstant(int|string $level): int
    {
        if (!is_string($level)) {
            return $level;
        }

        $constants = [
            'DEBUG' => self::DEBUG,
            'INFO' => self::INFO,
            'WARNING' => self::WARNING,
            'ERROR' => self::ERROR,
            'CRITICAL' => self::CRITICAL,
        ];

        return $constants[strtoupper($level)] ?? self::INFO;
    }

    /**
     * Check if a log level is enabled.
     *
     * @param int|string $level The level to check.
     * @return bool True if the level is enabled.
     */
    protected static function isLevelEnabled(int|string $level): bool
    {
        // Normalize through the one door (OPR-07)
        return self::levelConstant($level) >= self::getMinLevel();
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

        $contextString = !empty($context) ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : '';
        // The strip (SEC-14): the ordinary path learns the channel's escape.
        // A CR/LF in the message could forge a line in the monthly log, and
        // the measured callers interpolate request-controlled data — the
        // failed-login message carries the submitted identity's first
        // character, one break is enough. The string-level door passes
        // strtoupper() through raw, so the level name rides the strip too.
        // Context needs none: json_encode escapes control characters (pinned
        // in LogWriteStripTest). The escape keeps content visible, kills the
        // break.
        self::appendToMonthlyLog(
            sprintf('[%s] [%s] %s%s' . PHP_EOL, date('Y-m-d H:i:s'), self::stripLineBreaks($levelName), self::stripLineBreaks($message), $contextString)
        );
    }

    /**
     * The forgery strip — one helper for both worlds (SEC-14 extends
     * OPR-07's review finding from the channel to the ordinary path):
     * CR/LF become their literal escapes, the content stays visible and
     * the break dies.
     */
    private static function stripLineBreaks(string $s): string
    {
        return str_replace(["\r", "\n"], ['\\r', '\\n'], $s);
    }

    /**
     * The alarm channel (OPR-07): the fatal-path companion of error_log().
     *
     * The two-worlds problem (assessment N13): uncaught throwables, PHP
     * warnings, listener failures and the rate-limit alarm went through
     * error_log() into the SERVER log only — after a 500, the product's own
     * log directory held nothing. The decision, named in the row: the fatal
     * paths write THIS too; the server log keeps its raw copy.
     *
     * Two disciplines ride with it:
     *  - ALWAYS ON: log.level does not silence an alarm (0068's discipline —
     *    an alarm silenced by configuration is no alarm). The knob stays a
     *    knob for ordinary calls; the channel is not an ordinary call.
     *  - BOUNDED: the message is truncated (CHANNEL_MAX_MESSAGE), context is
     *    never carried, bodies never enter — the channel is an alarm, not a
     *    data sink.
     *
     * Never throws: a logging failure must not compound the failure it was
     * logging (the write path falls back to error_log itself).
     */
    public const CHANNEL_MAX_MESSAGE = 400;

    public static function channel(string $tag, string $message): void
    {
        $bounded = strlen($message) > self::CHANNEL_MAX_MESSAGE
            ? substr($message, 0, self::CHANNEL_MAX_MESSAGE) . '...[truncated]'
            : $message;

        // The strip (review finding on the row): an alarm, not a data sink —
        // a CR/LF in the tag or the message could forge a line in the monthly
        // log, a fake date prefix and level reading as a second alarm. The
        // escape keeps the content visible and kills the break. SEC-14 gave
        // it a name: the same helper now serves the ordinary path too.
        self::appendToMonthlyLog(
            sprintf('[%s] [ERROR] [%s] %s' . PHP_EOL, date('Y-m-d H:i:s'), self::stripLineBreaks($tag), self::stripLineBreaks($bounded))
        );
    }

    /**
     * The one append path for both worlds (write() and channel()): monthly
     * file, directory created at runtime, @-suppressed by intent (an
     * unwritable log file must not emit a PHP warning — the API error handler
     * converts warnings into HTTP 500 and used to brick every logging
     * request, panel incident 2026-09-20), with the failure named in the
     * server log rather than silent.
     */
    private static function appendToMonthlyLog(string $entry): void
    {
        try {
            $dir = self::getLogDir();
            $logFile = $dir . '/' . date('Y-m') . '.log';

            if (!is_dir(dirname($logFile))) {
                @mkdir(dirname($logFile), 0750, true);
            }

            $result = @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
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
