<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Site;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-97 (issue #526) — the config must not promise a door it does not
 * have.
 *
 * The audit measured the dead key (OUT-FS-3): site/config.example.php carried
 * 'homepage' => 'home'; the only reader (Site::home()) had zero callers
 * (product, tests, docs); the router serves "first directory in content/" at
 * `/` (core/router.php). An operator changing the key changed nothing — the
 * front door is decided by directory-name order.
 *
 * The proposal (the engineering subset — no pre-decision; recorded at the PR,
 * the operator's merge is the approval point): remove the promise, document
 * the directory-order rule. These pins hold the removal: the example carries
 * no such key, and the dead reader stays dead — re-adding either is a
 * conscious, reviewed act.
 */
final class HomepageConfigKeyTest extends TestCase
{
    public function testTheExampleConfigCarriesNoHomepageKey(): void
    {
        $example = require dirname(__DIR__, 2) . '/site/config.example.php';

        $this->assertIsArray($example);
        $this->assertArrayNotHasKey(
            'homepage',
            $example['site'] ?? [],
            'the example must not promise a front door the router does not serve'
        );
    }

    public function testSiteCarriesNoHomeReader(): void
    {
        $this->assertFalse(
            method_exists(Site::class, 'home'),
            'the dead reader stays dead — the router serves the first content directory'
        );
    }
}
