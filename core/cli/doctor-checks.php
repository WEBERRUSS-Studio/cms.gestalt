<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Migrator;

/**
 * The doctor's checks — the mechanics of the deployment preflight
 * (QUALITY-48). Each check answers with a result shape and every line names
 * the check it is about; the command is the door that assembles them.
 *
 * One policy, several doors: the probe half of the preflight is NOT here.
 * The doctor command runs `bin/check-public-paths.sh` for it (the `backup`
 * command's pattern — the door runs the shipped policy, never a copy of it),
 * so the path list stays single-sourced in the script and pinned by
 * `HtaccessSyntaxTest`. A second list in PHP would be QUALITY-37's drift
 * class waiting to happen.
 *
 * The result shape is the same for every check: `ok` feeds the exit code,
 * `lines` are the named answers. NOTE lines never fail — the gd absence is
 * stated as the consequence it is (thumbnails skipped, original stored and
 * served — core/files/file.php), not judged.
 */
final class DoctorChecks
{
    /** @var list<string> the writable directories, named per directory */
    public const WRITABLE_DIRS = ['content', 'uploads', '.backups', '.cache'];

    /**
     * OPR-07 — the named windows. The .backups find line in the runbook
     * already used +30 days; the product log and the backup report ride the
     * same number so one operator mental model covers all three.
     */
    public const LOG_RETENTION_DAYS = 30;
    /** OPR-17 — the log-volume posture in MiB, config-overridable (doctor.log_warn_mb). */
    public const LOG_WARN_MB_DEFAULT = 100;
    public const BACKUP_STALE_DAYS = 30;

    /**
     * OPR-10 — the directories the runbook promises but the gate never
     * checked, each with the consequence it costs when unwritable. The
     * runbook sentence is corrected to this list at the same commit: the
     * guide and the gate must agree (the guide-is-a-bug rule).
     *
     * @var array<string,string> directory => consequence named in the failure
     */
    public const CONSEQUENCE_DIRS = [
        '.logs' => 'the product log falls back to error_log silently (core/log/log.php) — the operator loses the product log without a complaint',
        'site' => 'site/config.php cannot be written and managed mode cannot write its flag file',
    ];

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public static function phpFloor(string $root): array
    {
        $composer = $root . '/composer.json';
        if (!is_file($composer)) {
            return ['ok' => false, 'lines' => ['FAIL — composer.json is missing: the PHP floor cannot be verified']];
        }

        $data = json_decode((string) file_get_contents($composer), true);
        $constraint = is_array($data) ? (string) ($data['require']['php'] ?? '') : '';
        if (!preg_match('/>=\s*(\d+)\.(\d+)/', $constraint, $m)) {
            return [
                'ok' => false,
                'lines' => ['FAIL — composer.json states no ">=X.Y" PHP floor: "' . $constraint . '" cannot be measured'],
            ];
        }

        $floor = $m[1] . '.' . $m[2];
        $floorId = ((int) $m[1]) * 10000 + ((int) $m[2]) * 100;
        if (PHP_VERSION_ID < $floorId) {
            return [
                'ok' => false,
                'lines' => ['FAIL — PHP floor ' . $floor . ' is unmet: this process runs ' . PHP_VERSION],
            ];
        }

        return ['ok' => true, 'lines' => ['OK — PHP ' . PHP_VERSION . ' meets the floor ' . $floor]];
    }

    /**
     * ext-zip — the signed-channel applier unpacks the package with the ZIP
     * extension. Measured 2026-12-15 (operator walk): this preflight ran
     * green on a host WITHOUT zip and the operator learned the truth only
     * mid-act — `Update failed: ZIP extension is required to apply updates.`
     * (REL-03 finding 5 had named the requirement undocumented and deferred
     * it to the drill series; the drill found it again.) The preflight names
     * it before the act: a NOTE while the door goes unused, a WARN when
     * update.enabled is on. Never a failure — the git-deploy path and every
     * other job work without it.
     *
     * The state is a parameter for the suite: a process cannot unload its
     * own extension, and the host's PHP build either has it or does not.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function zipExtension(?bool $loaded = null, ?bool $updateEnabled = null): array
    {
        $loaded ??= extension_loaded('zip');
        $updateEnabled ??= (bool) config('update.enabled', false);

        if ($loaded) {
            return ['ok' => true, 'lines' => ['OK — zip is present (the signed-channel applier can unpack)']];
        }

        $consequence = 'update:apply cannot unpack a signed-channel package — install the zip extension '
            . 'before applying an update; the git-deploy path is unaffected';

        return [
            'ok' => true,
            'lines' => [$updateEnabled
                ? 'WARN — zip is absent while update.enabled is on: ' . $consequence
                : 'NOTE — zip is absent: ' . $consequence],
        ];
    }

    /**
     * Is the opcode cache here at all — the gate's own resolution of the
     * loaded question (OPR-15, issue #546). Nameable on purpose: the
     * registration-name truth belongs to the host, and the parameter door
     * on opcachePosture() cannot pin it. The standard extension registers
     * as "Zend OPcache"; the bare "opcache" spelling exists across builds
     * and wrappers — both names answer, canonical first. Asking only the
     * bare name inverted the health door on Zend-OPcache hosts (OPS-FS-3).
     */
    public static function opcacheExtensionLoaded(): bool
    {
        return extension_loaded('Zend OPcache') || extension_loaded('opcache');
    }

    /**
    * OPR-09 — the opcache posture gate. The git-deploy act
     * swaps PHP files under `git pull`; with opcache.validate_timestamps=0 —
     * a common production hardening — the old opcode is served until the PHP
     * process pool restarts, and the deploy is invisible. The gate names the
     * posture so the operator knows whether the act needs its restart step;
     * the restart itself is the runbook's discipline, never this gate's act.
     *
     * WARN class, never FAIL: the setting is a posture choice, and a gate
     * that fails hardening punishes the operator for hardening. The absence
     * of the extension answers a NOTE — a build without opcache has no
     * opcode window to close.
     *
     * The boundary, named in every branch's consequence: the doctor runs in
     * the CLI, and the CLI's opcache is a different process from the pool
     * that serves the site — the ini measured here may not be the serving
     * SAPI's. The restart step is what makes the deploy's truth independent
     * of any ini (the developer guide carries the same sentence).
     *
     * The ini values are parameters for the suite (the zip preflight's
     * pattern): a process cannot rewrite its own ini mid-run, and the host's
     * posture is whatever it is.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function opcachePosture(
        ?bool $loaded = null,
        ?bool $enabled = null,
        ?string $validateTimestamps = null,
        ?string $revalidateFreq = null
    ): array {
        $loaded ??= self::opcacheExtensionLoaded();
        $enabled ??= ini_get('opcache.enable') === '1';
        $validateTimestamps ??= (string) ini_get('opcache.validate_timestamps');
        $revalidateFreq ??= (string) ini_get('opcache.revalidate_freq');

        if (!$loaded) {
            return [
                'ok' => true,
                'lines' => [
                    'NOTE — opcache posture: the opcache extension is absent — PHP serves without '
                    . 'an opcode cache; every request compiles from source and a deploy pull lands '
                    . 'immediately (there is no opcode window to close)',
                ],
            ];
        }

        if (!$enabled) {
            return [
                'ok' => true,
                'lines' => [
                    'WARN — opcache posture: opcache.enable=0 — every request compiles from source; '
                    . 'the deploy pull lands immediately, at full compile cost',
                ],
            ];
        }

        $validate = $validateTimestamps === '' ? '1' : $validateTimestamps;
        if ($validate === '0') {
            return [
                'ok' => true,
                'lines' => [
                    'WARN — opcache posture: opcache.validate_timestamps=0 — after a git pull the '
                    . 'old opcode is served until the PHP process pool restarts; the runbook\'s '
                  . 'deploy act names the restart step. A hardening choice, '
                    . 'never a defect: the gate names it, doctor does not fail it',
                ],
            ];
        }

        return [
            'ok' => true,
            'lines' => [
                'OK — opcache posture: enabled, opcache.validate_timestamps=' . $validate
                . ($revalidateFreq !== '' ? ' (revalidate_freq=' . $revalidateFreq . 's)' : '')
                . ' — a pull lands within the revalidation window; the runbook\'s restart step '
                . 'closes the opcode window under any posture',
            ],
        ];
    }

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public static function mbstring(): array
    {
        if (extension_loaded('mbstring')) {
            return ['ok' => true, 'lines' => ['OK — mbstring is present']];
        }

        return [
            'ok' => false,
            'lines' => [
                'FAIL — mbstring is missing: the product requires it '
                    . '(core/security and core/utils call mb_* functions at runtime)',
            ],
        ];
    }

    /**
     * gd is optional by design (core/files/file.php checks every function up
     * front); its absence is stated as the consequence it is, never judged.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function gd(): array
    {
        if (extension_loaded('gd')) {
            return ['ok' => true, 'lines' => ['OK — gd is present: upload thumbnails are generated']];
        }

        return [
            'ok' => true,
            'lines' => [
                'NOTE — gd is absent: upload thumbnails are skipped — the original is '
                    . 'stored and served, and derived variants can be built later via a CLI back-end',
            ],
        ];
    }

    /**
     * EDT-03 (Decision 0077) — the asset-variant posture, stated in the open.
     * Presets live in the ROOT's site config under assets.variants.presets;
     * the generator writes them lazily into uploads/.image-variants/, one of
     * the derived-media names the shipped configs serve. GD is optional:
     * without it the declared presets answer the ORIGINAL, a graceful skip —
     * and that skip is named here. The thumbnail skip is silent in file.php
     * because nobody chose it; declared presets are an operator choice, so
     * their degradation gets a line.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function assetVariants(string $root): array
    {
        $config = is_file($root . '/site/config.php') ? @include $root . '/site/config.php' : [];
        $presets = is_array($config) ? ($config['assets']['variants']['presets'] ?? null) : null;
        if (!is_array($presets) || $presets === []) {
            return [
                'ok' => true,
                'lines' => [
                    'NOTE — no asset variants configured (assets.variants.presets): image fields answer the original',
                ],
            ];
        }

        $names = array_map('strval', array_keys($presets));
        if (extension_loaded('gd')) {
            return [
                'ok' => true,
                'lines' => [
                    'OK — ' . count($names) . ' asset variant preset(s) configured ('
                        . implode(', ', $names) . ') and gd is present: sizes generate lazily under uploads/.image-variants/',
                ],
            ];
        }

        return [
            'ok' => true,
            'lines' => [
                'NOTE — ' . count($names) . ' asset variant preset(s) configured (' . implode(', ', $names) . ') but gd is absent:',
                'NOTE — those presets answer the original image — no variant is generated (core/files/image-variants.php)',
            ],
        ];
    }

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public static function writableDirs(string $root): array
    {
        $lines = [];
        $ok = true;

        foreach (self::WRITABLE_DIRS as $dir) {
            $path = $root . '/' . $dir;
            if (is_dir($path)) {
                if (is_writable($path)) {
                    $lines[] = 'OK — ' . $dir . '/ is writable';
                    continue;
                }
                $lines[] = 'FAIL — ' . $dir . '/ exists but is not writable';
                $ok = false;
                continue;
            }
            if (is_writable($root)) {
                $lines[] = 'NOTE — ' . $dir . '/ is missing; the parent is writable, it is created at runtime';
                continue;
            }
            $lines[] = 'FAIL — ' . $dir . '/ is missing and its parent is not writable';
            $ok = false;
        }

        // OPR-10 — the dirs with a NAMED consequence: the failure says what
        // the unwritable directory costs, not just that it is unwritable.
        foreach (self::CONSEQUENCE_DIRS as $dir => $consequence) {
            $path = $root . '/' . $dir;
            if (is_dir($path)) {
                if (is_writable($path)) {
                    $lines[] = 'OK — ' . $dir . '/ is writable';
                    continue;
                }
                $lines[] = 'FAIL — ' . $dir . '/ exists but is not writable: ' . $consequence;
                $ok = false;
                continue;
            }
            // .logs is created at runtime by Log::dir(); a missing one with a
            // writable parent is the fresh install's shape, a NOTE. site/ is
            // not created at runtime — it is where the config copy lands.
            if ($dir === '.logs' && is_writable($root)) {
                $lines[] = 'NOTE — .logs/ is missing; the parent is writable, Log::dir() creates it at runtime';
                continue;
            }
            $lines[] = 'FAIL — ' . $dir . '/ is missing: ' . $consequence;
            $ok = false;
        }

        return ['ok' => $ok, 'lines' => $lines];
    }

    /**
     * OPR-10 — curl against the webhooks dispatcher, which calls curl_init
     * UNGUARDED (extensions/webhooks/lib/dispatcher.php): a missing curl is a
     * runtime fatal on the FIRST dispatch, not a degraded mode. Posture per
     * the existing level discipline: FAIL when the door that would fatal is
     * active, WARN (green) when it is not — the consequence named, never
     * judged.
     *
     * @param bool  $webhooksActive whether the webhooks extension is activated
     * @param bool|null $curlLoaded test seam: null reads the real process
     * @return array{ok: bool, lines: list<string>}
     */
    public static function curlExtension(bool $webhooksActive, ?bool $curlLoaded = null): array
    {
        $curlLoaded ??= extension_loaded('curl');

        if ($curlLoaded) {
            return ['ok' => true, 'lines' => ['OK — curl is present: the webhooks dispatcher can dispatch']];
        }

        if ($webhooksActive) {
            return [
                'ok' => false,
                'lines' => [
                    'FAIL — curl is missing and the webhooks extension is active: the dispatcher '
                        . 'calls curl_init unguarded — the first dispatch is a runtime fatal '
                        . '(extensions/webhooks/lib/dispatcher.php). Enable the extension or install curl.',
                ],
            ];
        }

        return [
            'ok' => true,
            'lines' => [
                'WARN — curl is missing: nothing dispatches today, but activating the webhooks '
                    . 'extension without curl makes the first dispatch a runtime fatal '
                    . '(extensions/webhooks/lib/dispatcher.php calls curl_init unguarded).',
            ],
        ];
    }

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public static function siteConfig(string $root): array
    {
        if (is_file($root . '/site/config.php')) {
            return ['ok' => true, 'lines' => ['OK — site/config.php exists']];
        }

        return [
            'ok' => false,
            'lines' => [
                'FAIL — site/config.php is missing: copy site/config.example.php to '
                    . 'site/config.php and set the site settings and the admin credentials',
            ],
        ];
    }

    /**
     * The file-level half of the deny-rules check: both shipped configs and
     * the probe script are present. Whether the rules are IN EFFECT is a
     * question only a running server answers — the NOTE line points at the
     * probe door, and the pinned set stays pinned by HtaccessSyntaxTest.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function shippedConfigs(string $root): array
    {
        $lines = [];
        $ok = true;

        foreach (['.htaccess', 'nginx.conf'] as $config) {
            if (is_file($root . '/' . $config)) {
                $lines[] = 'OK — ' . $config . ' is shipped';
                continue;
            }
            $lines[] = 'FAIL — ' . $config . ' is missing: it carries the deny rules';
            $ok = false;
        }

        $script = $root . '/bin/check-public-paths.sh';
        if (is_file($script) && is_executable($script)) {
            $lines[] = 'OK — bin/check-public-paths.sh is shipped and executable';
        } else {
            $lines[] = 'FAIL — bin/check-public-paths.sh is missing or not executable';
            $ok = false;
        }

        $lines[] = 'NOTE — file-level only: the shipped rules are in effect on the server '
            . 'that serves the site. Probe it with: cli/gestalt doctor --url=<base-url> '
            . '(the probe list lives in bin/check-public-paths.sh; '
            . 'tests/core/HtaccessSyntaxTest.php pins it against both configs).';

        return ['ok' => $ok, 'lines' => $lines];
    }

    /**
     * SEC-03 — the proxy posture. The shipped .htaccess documents TLS
     * terminating at a reverse proxy in front of the install; behind one,
     * REMOTE_ADDR is the proxy and `security.trusted_proxies: []` makes the
     * limiter believe nothing — every visitor then shares ONE login bucket
    * (the failure class the trusted-proxies rule exists to prevent, defeated by config
     * silence). A warning, not a failure: behind a direct Apache an empty
     * list is the right answer. What a too-wide value costs — spoofable
     * attribution, every client its own bucket — is the other half of the
     * sentence. Read from the ROOT's config, not the running process's:
     * doctor answers about the installation it is pointed at.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function trustedProxies(string $root): array
    {
        $config = is_file($root . '/site/config.php') ? @include $root . '/site/config.php' : [];
        $raw = is_array($config) ? ($config['security']['trusted_proxies'] ?? []) : [];
        if (is_string($raw)) {
            $raw = explode(',', $raw); // the accepted one-line spelling
        }
        if (!is_array($raw)) {
            $raw = [];
        }
        $entries = array_values(array_filter(array_map(
            static fn($v): string => trim((string) $v),
            $raw
        ), static fn(string $v): bool => $v !== ''));

        if ($entries !== []) {
            return ['ok' => true, 'lines' => [
                'OK — security.trusted_proxies declares ' . count($entries)
                    . ' entry/entries (' . implode(', ', $entries)
                    . '); XFF is believed from those peers only, read right to left',
            ]];
        }

        return ['ok' => true, 'lines' => [
            'WARN — security.trusted_proxies is empty: the X-Forwarded-For header is never believed.',
            'WARN — if this site is served behind a reverse proxy (the shipped .htaccess documents TLS terminating at one), '
                . 'every visitor shares ONE login bucket — declare the proxy addresses in site/config.php under security.trusted_proxies.',
            'WARN — behind a direct Apache an empty list is correct; a too-wide value costs spoofable attribution (any client picks its own bucket).',
        ]];
    }

    /**
     * SEC-05 — the upload allowlist against the shipped MIME map. The content
     * gate compares the finfo sniff against the map entry for the extension;
     * an allowlist entry the map does not know is refused at the gate (the
     * gate cannot verify what has no expectations). The check names those
     * entries so the operator learns it from doctor, not from failed uploads.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function uploadMimeMap(string $root): array
    {
        $config = is_file($root . '/site/config.php') ? @include $root . '/site/config.php' : [];
        $allowed = is_array($config) ? ($config['upload']['allowedExtensions'] ?? null) : null;
        if (!is_array($allowed) || $allowed === []) {
            return ['ok' => true, 'lines' => [
                'OK — upload allowlist uses the shipped default — every entry is mapped',
            ]];
        }

        $mapped = array_keys(\gestalt\FileUpload::UPLOAD_MIME_TYPES);
        $unmapped = array_values(array_diff(
            array_map(static fn($v): string => strtolower(trim((string) $v)), $allowed),
            $mapped
        ));

        if ($unmapped === []) {
            return ['ok' => true, 'lines' => [
                'OK — upload allowlist: ' . count($allowed) . ' extensions, every one mapped',
            ]];
        }

        return ['ok' => true, 'lines' => [
            'WARN — upload.allowedExtensions lists ' . implode(', ', $unmapped)
                . ' with no entry in the shipped MIME map — uploads of those extensions are refused at the content gate.',
            'WARN — widen the map entry in code or drop the extension; an unmapped allowlist entry never widens the gate (SEC-05).',
        ]];
    }

    /**
     * OPR-07 — the retention leg: the house refuses silent growth (the
     * .backups honesty pattern). The monthly product logs are named by age,
     * never deleted here — removal is the operator's review act, and the
     * runbook carries the find line. WARN, never FAIL: an old log is an ops
     * gap, not a broken deployment.
     *
     * OPR-17 grew the leg its size arm (issue #550, OPS-FS-7): age alone
     * was blind to volume — .logs sits outside the publish boundary, so a
     * runaway log grew and the door never spoke. The arm WARNs over a
     * posture total (config `doctor.log_warn_mb`, default 100 MiB — the
     * shipped defaults log per event, so a tree past that is a loop or a
     * flood); the alarm names the total and the LARGEST file with its size
     * (where the waste lives is the diagnosis). Same WARN class, same cure.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function logRetention(string $root, ?int $sizeWarnBytes = null): array
    {
        $dir = $root . '/.logs';
        if (!is_dir($dir)) {
            return ['ok' => true, 'lines' => [
                'NOTE — log retention: .logs/ does not exist yet — no product log has been written '
                    . '(the alarm channel creates it on the first fatal path)',
            ]];
        }

        $logs = array_values(array_filter(glob($dir . '/*.log') ?: [], 'is_file'));
        if ($logs === []) {
            return ['ok' => true, 'lines' => ['NOTE — log retention: .logs/ holds no monthly log file yet']];
        }

        // The size arm (OPR-17): total and largest, measured before the
        // age sort touches the list.
        $totalBytes = 0;
        $largestFile = null;
        $largestBytes = 0;
        foreach ($logs as $file) {
            $size = (int) filesize($file);
            $totalBytes += $size;
            if ($size > $largestBytes) {
                $largestBytes = $size;
                $largestFile = $file;
            }
        }
        $warnBytes = $sizeWarnBytes
            ?? ((int) config('doctor.log_warn_mb', self::LOG_WARN_MB_DEFAULT) * 1048576);

        usort($logs, static fn(string $a, string $b): int => (int) filemtime($a) <=> (int) filemtime($b));
        $oldest = $logs[0];
        $ageDays = (int) floor((time() - (int) filemtime($oldest)) / 86400);
        $name = basename($oldest);

        $lines = [];
        if ($ageDays > self::LOG_RETENTION_DAYS) {
            $lines[] = "WARN — log retention: {$name} is {$ageDays} days old (oldest of " . count($logs)
                . ' monthly files, window ' . self::LOG_RETENTION_DAYS . ' days) — review, then remove; '
                . 'the runbook\'s log section carries the find line';
        } else {
            $lines[] = "OK — log retention: oldest monthly file {$name} is {$ageDays} days old (window "
                . self::LOG_RETENTION_DAYS . ' days)';
        }

        if ($totalBytes > $warnBytes && $largestFile !== null) {
            $lines[] = sprintf(
                'WARN — log retention: .logs/ carries %s across %d monthly files (largest %s, %s) — '
                . 'past the %d MiB posture this is a loop or a flood: review, then remove; '
                . 'the runbook\'s log section carries the find line',
                self::humanBytes($totalBytes),
                count($logs),
                basename($largestFile),
                self::humanBytes($largestBytes),
                (int) ($warnBytes / 1048576)
            );
        }

        return ['ok' => true, 'lines' => $lines];
    }

    /** OPR-17 — the size sentence for the size arm: MiB above the mebibyte, KiB below. */
    private static function humanBytes(int $bytes): string
    {
        return $bytes >= 1048576
            ? sprintf('%.1f MiB', $bytes / 1048576)
            : sprintf('%.1f KiB', $bytes / 1024);
    }

    /**
     * OPR-07 — the health story's backup leg: backup-status.json is the
     * backup door's own last report (bin/backup.sh writes it, fail-guard
     * first). Its age joins doctor's checks — a dead backup cron stays
     * invisible in the other direction. The posture decided in the row: NO
     * new unauthenticated /health endpoint (a new public door whose
     * revelations would need their own review); cron runs `doctor --json`.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function backupStatusAge(string $root): array
    {
        $file = $root . '/.logs/backup-status.json';
        if (!is_file($file)) {
            return ['ok' => true, 'lines' => [
                'NOTE — .logs/backup-status.json has never been written: bin/backup.sh reports here '
                    . '(the runbook\'s Backup section) — if backups are expected, this is the first thing to check',
            ]];
        }

        $record = json_decode((string) file_get_contents($file), true);
        $record = is_array($record) ? $record : []; // unreadable or corrupt: aged as unparseable below
        $finished = (string) ($record['finished_at'] ?? '');
        $ts = $finished !== '' ? strtotime($finished) : false;
        if ($ts === false) {
            return ['ok' => true, 'lines' => [
                'WARN — backup-status.json carries no parseable finished_at: '
                    . 'the backup leg\'s last report cannot be aged',
            ]];
        }

        $ageDays = (int) floor((time() - $ts) / 86400);
        $status = (string) ($record['status'] ?? '?');

        if ($ageDays > self::BACKUP_STALE_DAYS) {
            return ['ok' => true, 'lines' => [
                "WARN — last backup report is {$ageDays} days old (backup-status.json: status {$status}) — "
                    . 'the runbook\'s Backup section names the cron line; a dead backup cron stays invisible',
            ]];
        }

        return ['ok' => true, 'lines' => [
            "OK — last backup report {$ageDays} days old (backup-status.json: status {$status})",
        ]];
    }

    /**
    * UPDATE-03 — the migration door's truth half: an install
     * whose tree carries migrations at-or-below its version code that
     * `content/.migrations.json` never ran is behind the pulled code, and a
     * gate that calls it healthy is the lie this check exists to end.
     *
     * The pending rule is the decision's: no anchor exists after a pull, so
     * the predicate converges the record to the tree — every available
     * migration with `to <= currentCode` and no record runs, oldest target
     * first; idempotence is the convention that makes that safe. Read-only by
     * contract — the act is `migrate:run`, and the line names it.
     *
     * @return array{ok: bool, lines: list<string>, pending: list<string>}
     */
    public static function migrationState(string $root): array
    {
        $currentCode = defined('GESTALT_VERSION_CODE') ? GESTALT_VERSION_CODE : 0;

        $migrator = new Migrator(
            $root . '/core/migrations',
            $root . '/content/.migrations.json',
            $root
        );

        $pending = $migrator->pending(0, $currentCode);

        if ($pending === []) {
            return [
                'ok' => true,
                'lines' => ['OK — migrations: the record matches the tree (installed version code ' . $currentCode . ')'],
                'pending' => [],
            ];
        }

        $names = array_column($pending, 'name');

        return [
            'ok' => false,
            'lines' => [
                'FAIL — migrations: ' . count($names) . ' pending, the record lags the tree: '
                    . implode(', ', $names) . ' — run: php cli/gestalt migrate:run',
            ],
            'pending' => $names,
        ];
    }
}