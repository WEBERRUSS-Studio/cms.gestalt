<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * One policy for "is this locale available", and no endpoint writes a second one.
 *
 * QUALITY-39, measured 2026-12-10. Eleven endpoints decided it by hand —
 * `$availableLocales = config('locale.available_locales', ['en']); if
 * (!in_array($locale, $availableLocales))` — in three different response spellings
 * (`JsonResponse::error`, `jsonApiError`, and seven hand-rolled
 * `http_response_code(400); echo json_encode(…)`). The policy already had a home,
 * `Locale::isAvailable()`, and the endpoints could not use it: `Locale::init()` runs on
 * the frontend only, so on an API request the policy answered `['en']` against a site
 * configured for `['en','de']` (pinned by `LocalePolicySourceTest`, which is red without
 * that row's fix to `Locale::available()`).
 *
 * All eleven now ask the policy, and this gate keeps it that way:
 *
 *  1. **No membership test against the locale configuration in `api/`.** Reading the
 *     list is legitimate — the translate endpoints iterate it, the collection endpoints
 *     invalidate a cache per locale, the locales API builds a matrix — but deciding
 *     *availability* is the policy's, and a hand-written `in_array` is a second policy
 *     that can disagree with the first. Zero are allowed; the failure names each site.
 *  2. **The fifteen migrated endpoints still ask the policy.** A floor, measured on the
 *     day the wave landed: dropping below it means a check disappeared somewhere, which
 *     is either a good riddance (then lower the number in the same commit, with the
 *     reason) or a locale that is no longer validated at all.
 *
 * The scan is textual over every PHP file under `api/`, the level `ApiGateCoverageTest` works at and
 * the level a rename cannot sneak past: comments and strings are not exempted here,
 * because a commented-out membership test is still the shape this gate forbids.
 */
final class ApiLocalePolicyGateTest extends TestCase
{
    /**
     * Files that ask the policy after the wave landed, measured 2026-12-10. Fifteen,
     * not the eleven the hand-written check first counted: the gate found four more
     * on its first run (three translate endpoints validating a *target* locale and
     * the translations matrix deciding whether a filename suffix is a locale), which
     * is the measurement this gate exists for.
     */
    private const MIGRATED = [
        'api/collections/index.php',
        'api/collections/show.php',
        'api/entries/create.php',
        'api/entries/index.php',
        'api/entries/show.php',
        'api/entries/translate.php',
        'api/entries/update.php',
        'api/locales/translations.php',
        'api/locales/ui.php',
        'api/pages/bulk-translate.php',
        'api/pages/delete.php',
        'api/pages/index.php',
        'api/pages/show.php',
        'api/pages/translate.php',
        'api/pages/update.php',
    ];

    /**
     * @return list<string> endpoint files under api/
     */
    private function endpoints(): array
    {
        $nodes = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(BASE_PATH . '/api', \FilesystemIterator::SKIP_DOTS)
        );
        $files = [];
        foreach ($nodes as $node) {
            if ($node->isFile() && $node->getExtension() === 'php') {
                $files[] = $node->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    public function testNoEndpointDecidesLocaleAvailabilityByHand(): void
    {
        $offenders = [];
        foreach ($this->endpoints() as $file) {
            $relative = substr($file, strlen(BASE_PATH) + 1);
            $source = (string) file_get_contents($file);
            foreach (explode("\n", $source) as $n => $line) {
                if (!preg_match('/\bin_array\s*\(/', $line)) {
                    continue;
                }
                $window = implode("\n", array_slice(explode("\n", $source), $n, 3));
                if (preg_match('/availableLocales|available_locales|Locale::available/', $window) === 1) {
                    $offenders[] = sprintf('%s:%d  %s', $relative, $n + 1, trim($line));
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "a membership test against the locale configuration is a second locale policy.\n"
                . "Ask the one that has a home: Locale::isAvailable(\$locale) — it reads the same\n"
                . "configuration and answers the same question (Decision: QUALITY-39). Reading the\n"
                . "list to iterate it is fine; testing availability by hand is not.\n"
                . implode("\n", $offenders)
        );
    }

    public function testTheEndpointsThatCheckedAvailabilityStillAskThePolicy(): void
    {
        $missing = [];
        foreach (self::MIGRATED as $relative) {
            $file = BASE_PATH . '/' . $relative;
            $this->assertFileExists($file, "{$relative} is in the migrated list but no longer exists");
            if (str_contains((string) file_get_contents($file), 'Locale::isAvailable(')) {
                continue;
            }
            $missing[] = $relative;
        }

        $this->assertSame(
            [],
            $missing,
            "these endpoints validated a request locale through the policy when QUALITY-39 landed\n"
                . "(11 files, measured 2026-12-10). One of them no longer asks: either the check is\n"
                . "gone — then say why and lower the list in the same commit — or it moved, and the\n"
                . "list has to follow it.\n"
                . implode("\n", $missing)
        );
    }
}
