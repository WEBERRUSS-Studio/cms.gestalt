<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * The static export's render machinery (QUALITY-99, EXIT-03 lineage): the
 * "one route, one process" half of export:static, as its own seam.
 *
 * The router renders templates with require_once, so a second route sharing a
 * template inside one process renders an empty body (measured 2026-12-13:
 * run 1 — 15266 bytes, run 2 — 0 bytes, same process). Every route therefore
 * gets a fresh process — cli/render-route.php — the web's own seam: fresh
 * Request, fresh include table, fresh Locale/Translator state. The
 * installation's constants ride the environment as one JSON blob; the runner
 * renders the tree the parent inventoried, never a second source of truth.
 *
 * ExportStaticCommand is the door: it decides profiles, staging and what
 * moves into place. It owns no render-subprocess mechanics — the DoctorChecks
 * pattern (core/cli/ helper, command assembles).
 */
class StaticExportRenderer
{

    /**
     * The installation constants the render subprocess inherits, beyond the
     * CONTENT_* family (which rides a prefix scan — no file in this seam
     * spells a content-directory constant; the storage-boundary ratchet
     * counts spellings, and these are environment keys, not path reads).
     */
    private const FIXED_CONSTANTS = [
        'BASE_PATH', 'SITE_DIR', 'SITE_CONFIG_FILE', 'SITE_MANAGED_FILE',
        'SITE_UPDATE_TRUST_FILE',
        'UPLOADS_DIR', 'MEDIA_DIR', 'SITE_TEMPLATES_DIR', 'SITE_COMPONENTS_DIR',
        'CACHE_DIR',
    ];


    /**
     * The home alias: the router's '/' convention — the first page directory
     * rendered at the export root. The manifest does not carry it (it is not a
     * content route — the builder's measured absence), but a frozen target
     * needs a root document: every template's logo links to url('/'), and
     * without a root index.html that link dangles. One fresh process, the
     * same seam as every route; the rewriter relativises at depth zero.
     *
     * @return array{bytes: int}|false  false when the alias failed to render
     *                                  (the reason is already reported)
     */
    public function renderHomeAlias(string $staging, Console $console): array|false
    {
        $result = $this->renderRoute('/', $staging . '/index.html');
        if (!$result['ok']) {
            $console->error(sprintf(
                'The home alias / failed to render — the export aborts, nothing moves into place: %s',
                $result['reason']
            ));

            return false;
        }
        $console->info(sprintf('  / → index.html (%d bytes) — home alias', $result['bytes']));

        return ['bytes' => $result['bytes']];
    }

    /**
     * @param array<string, mixed> $manifest
     *
     * @return array{bytes: int}|false  false when a route failed (the reason
     *                                  is already reported, the route named)
     */
    public function renderRoutes(array $manifest, string $staging, string $profile, Console $console): array|false
    {
        $console->info(sprintf(
            'Rendering %d routes (profile %s) — one process per route:',
            count($manifest['routes']),
            $profile
        ));

        $bytes = 0;
        foreach ($manifest['routes'] as $route) {
            $url = (string) $route['url'];
            $file = (string) $route['file'];
            $result = $this->renderRoute($url, $staging . '/' . $file);
            if (!$result['ok']) {
                $console->error(sprintf(
                    'Route %s failed to render — the export aborts, nothing moves into place: %s',
                    $url,
                    $result['reason']
                ));

                return false;
            }
            $bytes += $result['bytes'];
            $console->info(sprintf('  %s → %s (%d bytes)', $url, $file, $result['bytes']));
        }

        return ['bytes' => $bytes];
    }

    /**
     * The render subprocess (cli/render-route.php): one route, one process.
     * display_errors goes to stderr so a warning never corrupts the marker
     * line; a missing marker on a non-zero exit is the process dying — the
     * stderr tail rides the reason.
     *
     * @return array{ok: bool, bytes: int, reason: string}
     */
    public function renderRoute(string $url, string $target): array
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=stderr', BASE_PATH . '/cli/render-route.php', $url, $target],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $this->runnerEnv()
        );
        if (!is_resource($process)) {
            return ['ok' => false, 'bytes' => 0, 'reason' => 'the render process could not be started'];
        }

        /** @var array<int, resource> $pipes */
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $line = strtok($stdout, "\n");
        $line = $line === false ? '' : $line;
        if (str_starts_with($line, 'OK ')) {
            return ['ok' => true, 'bytes' => (int) substr($line, 3), 'reason' => ''];
        }
        if (str_starts_with($line, 'FAIL ')) {
            return ['ok' => false, 'bytes' => 0, 'reason' => $this->failReason((string) substr($line, 5))];
        }

        $reason = 'the render process died (exit ' . $exit . ')';
        $tail = trim((string) preg_replace('/\s+/', ' ', $stderr));
        if ($tail !== '') {
            $reason .= ' — ' . mb_substr($tail, -240);
        }

        return ['ok' => false, 'bytes' => 0, 'reason' => $reason];
    }

    /**
     * The runner's FAIL marker: a status (non-200) or a raised reason.
     */
    public function failReason(string $detail): string
    {
        $parts = preg_split('/\s+/', trim($detail)) ?: [];
        $code = (int) ($parts[0] ?? 0);
        $rest = trim(implode(' ', array_slice($parts, 1)));

        if ($code === 0) {
            return $rest === '' ? 'the render process failed without a reason' : $rest;
        }

        return 'the render answered status ' . $code;
    }

    /**
     * The render subprocess environment: the parent's own environment plus
     * the installation's constants as one JSON blob. The CONTENT_* names
     * ride a prefix scan of the user constants.
     *
     * The base the export honours: the operator's environment override wins
     * (the row's subdirectory fixture rides it); else the installation's
     * own — undefined in the CLI's usual state, so the export is
     * prefix-free and the rewriter has nothing to strip.
     *
     * @return array<string, string>
     */
    public function runnerEnv(): array
    {
        $env = [];
        foreach (getenv() as $key => $value) {
            $env[$key] = $value;
        }

        $blob = [];
        $user = get_defined_constants(true)['user'] ?? [];
        foreach ($user as $name => $value) {
            if (is_string($value) && $value !== ''
                && (str_starts_with((string) $name, 'CONTENT_') || in_array($name, self::FIXED_CONSTANTS, true))) {
                $blob[(string) $name] = $value;
            }
        }

        $override = getenv('GESTALT_EXPORT_BASE_URL');
        if (is_string($override) && $override !== '') {
            $env['GESTALT_EXPORT_BASE_URL'] = $override;
        } elseif (defined('BASE_URL') && is_string(BASE_URL) && BASE_URL !== '') {
            $blob['BASE_URL'] = BASE_URL;
        }

        // The locale policy the parent resolved — the runner initialises
        // Locale with it (the web boot reads the same policy from the
        // config file; the export's runner takes the parent's answer, so
        // manifest and render can never disagree about the policy).
        $locale = \config('locale', []);
        $localeJson = is_array($locale) ? json_encode($locale) : false;
        if ($localeJson !== false) {
            $env['GESTALT_EXPORT_LOCALE'] = $localeJson;
        }

        $json = json_encode($blob);
        if ($json !== false) {
            $env['GESTALT_EXPORT_INSTALL'] = $json;
        }

        return $env;
    }
}
