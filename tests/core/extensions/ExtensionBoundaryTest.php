<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The layer contract of decision 0031 §2/§7 as executable boundaries —
 * PILLAR-03's exit artefact ("each direction is backed by a passing test").
 *
 *   1. Core names no extension — not even as a default. The one measured
 *      exception (the BUNDLED_VERIFIED constant) moved to the config list
 *      (site/config.example.php, decision 0021 pattern) in the same change
 *      that added this test.
 *   2. A extension subscribes through hooks only — its bootstrap is
 *      procedural, every global function it defines is namespaced {slug}_*,
 *      and Core never calls those functions: the only path in is the generic
 *      lifecycle dispatch (function_exists on the derived hook name) and the
 *      event bus.
 *
 * PILLAR-05 generalises this into CoreBoundaryTest; the two directions live
 * here until then.
 */
final class ExtensionBoundaryTest extends TestCase
{
    /**
     * Slugs of every package in extensions/ — discovered, so a new package is
     * covered the day it lands, with no test edit.
     *
     * @return list<string>
     */
    private function shippedSlugs(): array
    {
        $dirs = glob(dirname(__DIR__, 3) . '/extensions/*', GLOB_ONLYDIR) ?: [];
        $slugs = array_map('basename', $dirs);
        sort($slugs);

        return $slugs;
    }

    /**
     * Every core source plus the front controller: index.php is the layer's
     * other consumer — the password gate answers 401 through it without core
     * naming it (PILLAR-03 subtask 3).
     *
     * @return array<string, string> path => source
     */
    private function coreSources(): array
    {
        $root = dirname(__DIR__, 3);
        $sources = [];

        $walker = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root . '/core', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($walker as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $sources[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }
        $sources[$root . '/index.php'] = (string) file_get_contents($root . '/index.php');

        return $sources;
    }

    /**
     * The package's PHP function declarations. <script> blocks carry
     * JavaScript functions (password/panel.php ships show() and post() in
     * inline JS) — they are not part of the PHP namespace contract and are
     * stripped before scanning.
     *
     * @return list<string>
     */
    private function phpFunctionsOf(string $file): array
    {
        $source = (string) file_get_contents($file);
        $source = (string) preg_replace('#<script\b[^>]*>.*?</script>#s', '', $source);

        preg_match_all('/^\s*function\s+&?\s*([A-Za-z0-9_]+)\s*\(/m', $source, $matches);

        return $matches[1];
    }

    public function testCoreNamesNoExtension(): void
    {
        $violations = [];

        foreach ($this->shippedSlugs() as $slug) {
            $quoted = "/['\"]" . preg_quote($slug, '/') . "['\"]/";

            foreach ($this->coreSources() as $path => $source) {
                foreach (explode("\n", $source) as $lineNo => $line) {
                    if (!preg_match($quoted, $line)) {
                        continue;
                    }

                    // Measured false-positive shape: core/security/auth.php
                    // reads the user password FIELD as $user['password'] —
                    // every hit there is array-key access, none an extension
                    // reference. The shape is asserted, not the file skipped,
                    // so a real naming ("$ext->slug() === 'password'") still
                    // fails. The shape class, not one file: reading
                    // ($user['password']), writing a key ('password' => ...),
                    // and passing a field/flag NAME as a trailing argument
                    // (flag($flags, 'password')) are the same field access
                    // wherever they appear — core/cli/create-admin-command.php
                    // hit the last two in 2026-12-11. A comparison, a case
                    // label, or a slug list stays a violation.
                    // Removable when the panel-user domain moves to
                    // modules/users (decision 0031 §3: later, not first wave).
                    if ($slug === 'password'
                        && preg_match("/(\\$\\w+\\s*\\[\\s*'password'\\s*\\]|\\]\\s*\\[\\s*'password'\\s*\\]|'password'\\s*=>|,\\s*'password'\\s*\\))/", $line)) {
                        continue;
                    }

                    $violations[] = basename($path) . ':' . ($lineNo + 1) . " names '{$slug}'";
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            'core names an extension slug (decision 0031 §2): ' . implode(', ', $violations)
        );
    }

    public function testExtensionBootstrapFunctionsAreNamespaced(): void
    {
        $violations = [];

        foreach ($this->shippedSlugs() as $slug) {
            $prefix = str_replace('-', '_', $slug) . '_';
            $dir = dirname(__DIR__, 3) . '/extensions/' . $slug;
            $files = array_merge(glob($dir . '/*.php') ?: [], glob($dir . '/lib/*.php') ?: []);

            foreach ($files as $file) {
                $source = (string) file_get_contents($file);
                $name = $slug . '/' . basename($file);

                // The bootstrap layer is procedural (the shipped shape): a
                // class at package level would be a second IoC mechanism
                // beside the hook functions. lib/ may carry namespaced
                // internals (Muster: PasswordGate\Gate) — no class rule there.
                if (!str_contains($file, '/lib/')
                    && preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+[A-Z]/m', $source)) {
                    $violations[] = "{$name} declares a class (package level is procedural)";
                }

                foreach ($this->phpFunctionsOf($file) as $function) {
                    if (!str_starts_with($function, $prefix)) {
                        $violations[] = "{$name}: {$function}() is not namespaced {$prefix}*";
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            'a extension breaks the {slug}_ hook namespace (decision 0031 §2): ' . implode(', ', $violations)
        );
    }

    public function testNoExtensionFunctionIsNamedInCore(): void
    {
        // One haystack for substring search: core may not call into an
        // extension directly — the only path in is the generic dispatch
        // (function_exists on the derived hook name) and the event bus.
        $haystack = implode("\n", $this->coreSources());
        $violations = [];

        foreach ($this->shippedSlugs() as $slug) {
            $dir = dirname(__DIR__, 3) . '/extensions/' . $slug;
            $files = array_merge(glob($dir . '/*.php') ?: [], glob($dir . '/lib/*.php') ?: []);

            foreach ($files as $file) {
                foreach ($this->phpFunctionsOf($file) as $function) {
                    if (str_contains($haystack, $function . '(')) {
                        $violations[] = "{$slug}: core names {$function}()";
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            'a core path special-cases an extension function (decision 0031 §2): ' . implode(', ', $violations)
        );
    }
}
