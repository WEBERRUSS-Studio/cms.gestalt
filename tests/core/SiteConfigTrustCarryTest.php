<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The scratch config carries the fresh-install trust shape into every class
 * (QUALITY-69, mechanism 1 — measured on the DES-07 full run).
 *
 * tests/bootstrap.php rebuilds the run's scratch SITE_CONFIG_FILE and injects
 * the example's `extensions.verified` trust list, so the starter design
 * resolves as activated the way a fresh install does. A test class that
 * rewrites the scratch file (Auth/MCP-token/CLI fixtures) replaces the whole
 * file — the trust list goes with it — and every class or child process that
 * runs afterwards in this process sees a design that never activates: an
 * active-looking settings store whose template door stays dead, purely
 * because of execution order.
 *
 * The SiteConfigHygiene trait is the discipline that keeps this true; this
 * test is the standing pin. Run it after any config-writing class (the
 * order-reproduction XML in the QUALITY-69 record forces exactly that) —
 * red here means a class wrote the scratch config without handing the bytes
 * back.
 */
final class SiteConfigTrustCarryTest extends TestCase
{
    public function testTheScratchConfigCarriesTheTrustListIntoEveryClass(): void
    {
        $cfg = is_file(SITE_CONFIG_FILE) ? (array) require SITE_CONFIG_FILE : [];

        self::assertNotEmpty(
            $cfg['extensions']['verified'] ?? null,
            'SITE_CONFIG_FILE lost extensions.verified — a class clobbered the scratch config '
                . 'without restoring it (use the SiteConfigHygiene trait); every later design '
                . 'door in this process now sees an untrusted starter design (QUALITY-69).'
        );
    }

    public function testTheScratchConfigIsAFileTheSuiteOwns(): void
    {
        // The scratch is the run's copy, never the real site config: a class
       // writing SITE_DIR/config.php directly is the real-config-clobber bug this
        // whole scratch arrangement exists to prevent.
        $scratch = realpath(SITE_CONFIG_FILE);
        $real = realpath(SITE_DIR . '/config.php');

        self::assertNotFalse($scratch, 'SITE_CONFIG_FILE names no file');
        if ($real !== false) {
            self::assertNotSame(
                $real,
                $scratch,
                'SITE_CONFIG_FILE points at the real site config — the scratch arrangement is broken'
            );
        }
    }
}
