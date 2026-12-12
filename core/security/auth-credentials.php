<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - authentication, the login-miss credentials cost
 *
 * GODFILE-12 split: attempt() and the timing-pad machinery behind it —
 * verifyAgainstTimingHash, timingPadHash/timingPadFile/tightenPadMode and
 * the TIMING_PAD_PLAINTEXT constant. Reason: these change when the
 * enumeration-cost policy changes (the 2026-11-28 measured pad); the
 * session lifecycle, the gates and the password lifecycle do not.
 *
 * The trait is the seam that moves code with zero substitution: self::
 * calls (startSession(), the static caches) resolve against the composing
 * Auth, and the public surface never moves. Bodies verbatim — the miss path
 * must pay the timing verification (AuthTest pins the source shape, and
 * the pin follows the code to this file).
 */
trait AuthCredentials
{
    /**
     * Plaintext behind the login-miss cost pad — see verifyAgainstTimingHash().
     * It is not a credential: no user record holds it, and knowing it unlocks
     * nothing. It is shipped as text rather than as a hash literal because a
     * filled credential must not exist in the codebase (ReleaseArtifactTest::
     * testNoShippedConfigCarriesAFilledSecret refuses exactly that look), and
     * because generating it once keeps its parameters equal to whatever this
     * installation issues, which is what makes the cost match.
     */
    private const TIMING_PAD_PLAINTEXT = 'gestalt-login-cost-pad-not-a-credential';

    /**
     * Authenticate a user
     */
    public static function attempt(string $username, string $password): bool
    {
        self::startSession();
        
        // Get stored credentials
        $configFile = self::configFile();
        
        if (!file_exists($configFile)) {
            return false;
        }
        
        $config = include $configFile;
        $users = $config['users'] ?? [];
        
        $usernameMatched = false;

        foreach ($users as $storedUser) {
            if ($storedUser['username'] === $username) {
                $usernameMatched = true;
                if (password_verify($password, $storedUser['password'])) {
                    // Migrate BCRYPT → ARGON2ID if needed (transparent, after verify)
                    self::migratePasswordToArgon2id($username, $password);

                    // Regenerate session ID to prevent session fixation
                    session_regenerate_id(true);
                    
                    $sessionData = [
                        'username' => $username,
                        'role' => $storedUser['role'] ?? 'admin',
                        'logged_in_at' => time(),
                        'last_activity' => time(),
                        'password_changed_at' => $storedUser['password_changed_at'] ?? null,
                    ];
                    
                    $_SESSION['auth_user'] = $sessionData;
                    
                    // Force password change if user hasn't changed password since creation
                    if (!isset($storedUser['password_changed_at'])) {
                        $_SESSION['force_password_change'] = true;
                        Log::info('Password change forced for user: ' . $username . ' (default password)');
                    }
                    
                    return true;
                } else {
                    Log::warning('Wrong password for user: ' . substr($username, 0, 1) . '***');
                }
            }
        }
        
        if (!$usernameMatched) {
            // Cost parity: a username that is not stored must still pay for one
            // password verification. Measured live at production Argon2 parameters
            // before this existed: unknown username 5.8 ms / 5.1 ms against wrong
            // password 190.3 ms / 179.1 ms — ratio 0.03, so the response time
            // announced whether the username exists. After the pad, warm: 136.2 ms
            // / 138.3 ms against 136.8 ms / 134.3 ms — ratio 0.99. Pinned by
            // AuthTest::testTheLoginMissPathPaysATimingVerification (always runs)
            // and ...CostsTheSameForAnUnknownUser... (self-skips at the suite's
            // cheap parameters, where logging swamps the difference).
            // The RateLimiter throttles how often that can be asked; it does not
            // hide the answer.
            self::verifyAgainstTimingHash($password);
        }

        Log::warning('Failed login attempt for username: ' . substr($username, 0, 1) . '***');
        return false;
    }

    /**
     * Pay one verification on the login-miss path — a no-op for the outcome, the
     * cost is the point. Skipped only where ARGON2ID is unavailable, because then
     * no stored hash could be ARGON2ID either.
     */
    private static function verifyAgainstTimingHash(string $password): void
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            return;
        }

        password_verify($password, self::timingPadHash());
    }

    /**
     * The pad hash, kept in the cache dir so it is made once per installation
     * instead of once per request.
     *
     * That distinction is the whole finding. The first version held the pad in a
     * static and commented "once per process" — but PHP userland statics live per
     * REQUEST, not per process, so every miss paid hash + verify. Measured on a
     * live route at production parameters (4 attempts, api/login.php):
     *
     *   wrong password    151.9 ms, 161.4 ms
     *   unknown username  294.7 ms, 292.0 ms      ratio 1.87
     *
     * i.e. the pad made the enumeration signal *larger* than the bug it was
     * closing — still readable, only mirrored. A cost pad must be cheaper to
     * obtain than the verification it buys.
     *
     * Regenerated when the stored pad does not meet this installation's
     * parameters (Auth::needsRehash), so a foreign or weaker file cannot sit here
     * and make the miss path cheap again. Writing is best effort: if the cache dir
     * is not writable, this request pays the generation too, and the next one
     * after it — a probe is never failed over cache posture.
     */
    private static function timingPadHash(): string
    {
        $file = self::timingPadFile();

        if (is_file($file) && is_readable($file)) {
            $hash = trim((string) @file_get_contents($file));
            if ($hash !== '' && !self::needsRehash($hash)) {
                self::tightenPadMode($file);

                return $hash;
            }
        }

        $hash = self::hash(self::TIMING_PAD_PLAINTEXT);

        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (@file_put_contents($file, $hash) !== false) {
            @chmod($file, 0600);
        }

        return $hash;
    }

    private static function timingPadFile(): string
    {
        $dir = defined('CACHE_DIR') ? CACHE_DIR : BASE_PATH . '/.cache';

        return $dir . '/login-timing.hash';
    }

    /** Same posture as the preview key: mode set on write, and pulled in on read. */
    private static function tightenPadMode(string $file): void
    {
        clearstatcache(true, $file);
        $mode = @fileperms($file);
        if ($mode !== false && ($mode & 0777) !== 0600) {
            @chmod($file, 0600);
        }
    }
}
