<?php

declare(strict_types=1);

namespace gestalt\tests;

/**
 * Scratch-config hygiene — the contract the suite's clobberers must keep
 * (QUALITY-69, mechanism 1).
 *
 * SITE_CONFIG_FILE is the run's scratch copy (tests/bootstrap.php): rebuilt at
 * run start, carrying the fresh-install shape including the `extensions.verified`
 * trust list. A test class that rewrites it (Auth, MCP-token, CLI fixtures)
 * replaces the whole file — the trust list goes with it — and any class or
 * child process that runs afterwards in this process sees a config whose
 * starter design is untrusted: an active-looking settings store with a design
 * that never activates. The PreviewKeyHygiene shape, one shared helper: every
 * class that writes the scratch config hands the bytes back in the state it
 * found them in.
 *
 * protect() belongs in setUp BEFORE the first write, restore() in tearDown
 * AFTER the class's own teardown work — the restore is the last word, so a
 * class that also writes a semantic backup still ends on the exact bytes.
 */
trait SiteConfigHygiene
{
    private ?string $siteConfigBefore = null;

    private function protectSiteConfig(): void
    {
        $file = SITE_CONFIG_FILE;
        $this->siteConfigBefore = is_file($file) ? (string) file_get_contents($file) : null;
    }

    private function restoreSiteConfig(): void
    {
        $file = SITE_CONFIG_FILE;
        if ($this->siteConfigBefore === null) {
            return;
        }
        file_put_contents($file, $this->siteConfigBefore);
        clearstatcache(true, $file);
    }
}
