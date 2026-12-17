<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Application;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * QUALITY-103 (issue #568, campaign ARCH-FS-4): Application's surface is what
 * it does, not what its first docblock once promised.
 *
 * The class carried a dependency-container trio (set/get/has) and a container
 * map that zero code ever touched — 23 app() sites, every one config or locale
 * — while the docblock advertised "dependency container … application-wide
 * services". The trio is deleted (the promise withdrawn, QUALITY-97's posture:
 * dead advertisement is not capability); if a real DI need arrives, the surface
 * returns in one commit, decided then. These pins keep the promise from
 * silently returning as advertisement-only again: the trio stays absent, and
 * the docblock language names what the class actually carries.
 */
final class ApplicationSurfaceTest extends TestCase
{
    public function testTheDeadContainerTrioStaysOffTheSurface(): void
    {
        $methods = array_map(
            static fn (\ReflectionMethod $m): string => $m->getName(),
            (new ReflectionClass(Application::class))->getMethods(\ReflectionMethod::IS_PUBLIC)
        );

        foreach (['set', 'get', 'has'] as $dead) {
            $this->assertNotContains(
                $dead,
                $methods,
                "Application::$dead() had no callers when the container surface was retired — "
                . 're-introducing it means deciding it carries real services, not re-advertising one'
            );
        }

        $this->assertFalse(
            (new ReflectionClass(Application::class))->hasProperty('container'),
            'the container map went with its methods'
        );

        // The live half stays: config and i18n are the surface the 23 app() sites use.
        $this->assertContains('config', $methods);
        $this->assertContains('translate', $methods);
    }

    public function testTheDocblockNamesWhatTheClassCarries(): void
    {
        $doc = (string) (new ReflectionClass(Application::class))->getDocComment();

        $this->assertStringNotContainsString(
            'dependency container',
            $doc,
            'the DI promise is withdrawn — the class is a bootstrap and config locator'
        );
        $this->assertStringContainsString('config', $doc, 'what it carries is stated');
    }
}
