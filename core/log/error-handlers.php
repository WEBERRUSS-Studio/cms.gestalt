<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The one error-handler set, shared by both entry points (ARCH-08).
 *
 * Before this class, api/bootstrap.php carried the full set (error, shutdown,
 * uncaught \Throwable) while the frontend index.php only wrapped dispatch in
 * `catch (\Exception $e)`. A TypeError during template render escaped the
 * frontend: the answer was a half-sent page and a fatal, with status 200
 * (audit 2026-12-08, F6 / recommendation 6). The plan's rule for this pair:
 * extract to share, extract, never copy — so the three handlers are defined
 * once here, registered by `ErrorHandlers::register()`, and pinned by
 * `FrontendThrowableParityTest` plus `UncaughtThrowableLogsTest` (C41).
 *
 * Policies this class owns, each with its history:
 *  - only user-level/recoverable errors abort the request; warnings, notices
 *    and deprecations are logged and swallowed (2026-09-20: an unwritable
 *    .logs turned its E_WARNING into a 500 on every request that logged);
 *  - every failure logs BEFORE it answers, in both header states (C41);
 *  - a failure that still owns unwritten headers discards any half-rendered
 *    output buffer before answering, so the body is exactly one envelope —
 *    a request that has already flushed cannot be repaired, and does not
 *    get a JSON envelope appended to its HTML.
 */
final class ErrorHandlers
{
    /** Fatal types the shutdown handler answers for (the old API set, verbatim). */
    private const FATAL_TYPES = [E_ERROR, E_PARSE, E_CORE_ERROR, E_CORE_WARNING, E_COMPILE_ERROR, E_COMPILE_WARNING];

    /**
     * Install the set on the current entry point. Both call it once, early.
     */
    public static function register(): void
    {
        set_error_handler([self::class, 'handleError']);
        register_shutdown_function([self::class, 'handleShutdown']);
        set_exception_handler([self::class, 'handleThrowable']);
    }

    /**
     * Frontend try/catch path: the dispatch threw and the catch is still in
     * control. Logs, then answers the envelope the frontend `\Exception` path
     * always answered — same keys, DEBUG-gated detail (pinned shape).
     */
    public static function respond(\Throwable $e): void
    {
        $msg = $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine();
        error_log('[HANDLED THROWABLE] ' . $msg);
        // OPR-07: the fatal-path companion — the product log is ONE named
        // place for operator-visible errors; the server log keeps the raw copy.
        Log::channel('[HANDLED THROWABLE]', $msg);

        if (headers_sent()) {
            return; // bytes already out — appending an envelope would be the half-sent defect
        }

        self::discardBuffers();
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');

        $debug = defined('DEBUG') && DEBUG;
        echo json_encode([
            'success' => false,
            'message' => $debug ? $e->getMessage() : 'Internal server error.',
            'error' => $debug ? $e->getMessage() : null,
            'file' => $debug ? $e->getFile() : null,
            'line' => $debug ? $e->getLine() : null,
        ], JSON_PRETTY_PRINT);
    }

    /**
     * PHP errors: logged always; only E_USER_ERROR/E_RECOVERABLE_ERROR abort
     * the request with a 500 (the severity policy from api/bootstrap.php).
     */
    public static function handleError(int $errno, string $errstr, string $errfile = '', int $errline = 0): bool
    {
        // Ignore suppressed errors (@) — PHP 8+ no longer sets error_reporting() to 0
        if (!(error_reporting() & $errno)) {
            return false;
        }

        $levelName = match (true) {
            $errno === E_WARNING => 'Warning',
            $errno === E_NOTICE => 'Notice',
            $errno === E_DEPRECATED => 'Deprecated',
            default => 'Error',
        };

        error_log("[$levelName] $errstr in $errfile on line $errline");
        Log::channel(strtoupper($levelName), "$errstr in $errfile on line $errline"); // OPR-07 companion

        if ($errno !== E_USER_ERROR && $errno !== E_RECOVERABLE_ERROR) {
            return true; // logged and swallowed — an incidental warning never replaces a healthy response
        }

        if (!headers_sent()) {
            self::discardBuffers();
            header('Content-Type: application/json; charset=utf-8', true, 500);
            echo json_encode([
                'success' => false,
                'message' => 'A server error occurred.',
                'error' => defined('DEBUG') && DEBUG ? "$errstr in $errfile on line $errline" : null,
            ]);
            exit;
        }

        return true; // Prevent default error handler
    }

    /**
     * Fatal errors (E_ERROR, E_PARSE, …) surface only at shutdown — the same
     * handler api/bootstrap.php has always carried, now with the buffer rule.
     */
    public static function handleShutdown(): void
    {
        $error = error_get_last();
        if ($error === null || !in_array($error['type'], self::FATAL_TYPES, true)) {
            return;
        }

        $msg = "{$error['message']} in {$error['file']} on line {$error['line']}";
        error_log("[FATAL] $msg");
        Log::channel('[FATAL]', $msg); // OPR-07 companion

        if (!headers_sent()) {
            self::discardBuffers();
            header('Content-Type: application/json; charset=utf-8', true, 500);
            echo json_encode([
                'success' => false,
                'message' => 'A fatal server error occurred.',
                'error' => defined('DEBUG') && DEBUG ? "{$error['message']} in {$error['file']} on line {$error['line']}" : null,
            ]);
        }
    }

    /**
     * Uncaught throwables: logged before answering (C41 — the headers-not-sent
     * branch is the normal one and used to be the silent one).
     */
    public static function handleThrowable(\Throwable $e): void
    {
        $debug = defined('DEBUG') && DEBUG;

        $msg = "{$e->getMessage()} in {$e->getFile()} on line {$e->getLine()}";
        error_log("[UNCAUGHT EXCEPTION] $msg");
        Log::channel('[UNCAUGHT EXCEPTION]', $msg); // OPR-07 companion

        if (!headers_sent()) {
            self::discardBuffers();
            header('Content-Type: application/json; charset=utf-8', true, 500);
            echo json_encode([
                'success' => false,
                'message' => $debug ? $e->getMessage() : 'An internal error occurred.',
                'error' => $debug ? $e->getMessage() : null,
            ]);
        }
    }

    /**
     * Drop every half-open output buffer before answering, so a failure body
     * is the whole body and not a tail behind partial HTML.
     */
    private static function discardBuffers(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }
}
