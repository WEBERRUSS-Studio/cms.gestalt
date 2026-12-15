<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The fail-open alarm of the rate limiter (Decision 0068).
 *
 * When the counter store fails, the limiter allows the request — availability
 * first, the panel's other gates still stand — but never silently. This is
 * the loud half: the first incident in a window logs at once; later incidents
 * are counted and the next window's alarm carries the count, so a broken
 * store is loud per window and never floods the very log it complains about.
 *
 * The line names the reason and the store path (the file name is a digest) —
 * never the bucket key, which can name a client address (the audit's log
 * posture: actor/outcome, never bodies).
 */
class RateLimitAlarm
{
    /** Seconds between two written alarms. */
    private const WINDOW = 60;

    /** @var int Store failures suppressed since the last written alarm. */
    private static int $suppressed = 0;

    /** @var int When the last alarm was written (0: none yet this process). */
    private static int $lastAlarm = 0;

    /**
     * Report one store failure (Decision 0068: mandatory, bounded, silent
     * about clients). Returns nothing — the caller's fail-open stands.
     */
    public static function raise(string $reason, string $file): void
    {
        $now = time();
        if (self::$lastAlarm !== 0 && $now - self::$lastAlarm < self::WINDOW) {
            self::$suppressed++;
            return;
        }

        $carried = self::$suppressed > 0
            ? ' (' . self::$suppressed . ' more incidents suppressed since the last alarm)'
            : '';
        self::$suppressed = 0;
        self::$lastAlarm = $now;
        $msg = 'fail-open — ' . $reason . ': ' . $file . $carried . ' — allowing request';
        error_log('[RATE-LIMIT] ' . $msg);
        // OPR-07 companion: Decision 0068's own signal used to reach the
        // server log only. raise() is already windowed, so the channel ride
        // is bounded by the same window.
        Log::channel('[RATE-LIMIT]', $msg);
    }

    /** Drop the alarm window state — process state, like the limiter stats. */
    public static function reset(): void
    {
        self::$suppressed = 0;
        self::$lastAlarm = 0;
    }
}
