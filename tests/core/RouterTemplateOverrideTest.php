<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Events;
use gestalt\HookNames;
use gestalt\Request;
use gestalt\Router;
use PHPUnit\Framework\TestCase;

/**
 * The `template.file` filter runs inside the one gate the frontend actually
 * renders through — Router::templateFile (v1.3 TASK-14).
 *
 * The row's sketch built a new TemplateLoader and left the real router
 * untouched; measured 2026-12-11, every frontend render (page, collection,
 * entry) resolves through templateFile() and the renderer.php methods have
 * no production caller (pinned by RendererPageApiTest). The seam therefore
 * rides the live door, and the sketch's `eval('?>' . $content)` never
 * ships — templates stay files the server includes.
 *
 * The filtered path is re-validated at the door, never trusted from the
 * filter: a filtered value only wins when it is a real file inside the
 * installation (realpath containment, the PathValidator rule that closed
 * audit finding 1). Hostile or broken filters fall back to the default.
 */
final class RouterTemplateOverrideTest extends TestCase
{
    private string $designDir = '';

    private string $name = '';

    /** @var array<int,array{0:string,1:callable}> listeners to remove */
    private array $listeners = [];

    protected function setUp(): void
    {
        $this->name = 't14probe' . substr(md5(uniqid('', true)), 0, 8);
        $this->designDir = TESTS_DIR . '/tmp/t14-design-' . $this->name;
        mkdir($this->designDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->listeners as [$event, $listener]) {
            Events::removeListener($event, $listener);
        }
        exec('rm -rf ' . escapeshellarg($this->designDir));
    }

    private function register(\Closure $listener): void
    {
        Events::filter(HookNames::TEMPLATE_FILE, $listener);
        $this->listeners[] = [HookNames::TEMPLATE_FILE, $listener];
    }

    private function templateFile(?string $name): ?string
    {
        $router = new Router(Request::create());
        $method = new \ReflectionMethod($router, 'templateFile');

        return $method->invoke($router, $name);
    }

    public function testADesignFileInsideTheInstallWinsOverTheDefault(): void
    {
        $candidate = $this->designDir . '/' . $this->name . '.php';
        file_put_contents($candidate, "<?php // design override\n");
        $name = $this->name;
        $this->register(static function (?string $value, mixed $data) use ($candidate, $name): ?string {
            return (is_array($data) && ($data['name'] ?? '') === $name) ? $candidate : null;
        });

        // The name exists nowhere in site/templates — only the filter can answer.
        $this->assertFileDoesNotExist(SITE_TEMPLATES_DIR . '/' . $this->name . '.php');
        $this->assertSame(realpath($candidate), $this->templateFile($this->name), 'a design-provided template resolves');
    }

    public function testAFilterCannotWalkOutsideTheInstall(): void
    {
        $default = realpath(SITE_TEMPLATES_DIR . '/news.php');
        $this->assertNotFalse($default, 'the shipped news template anchors this test');
        $this->register(static function (?string $value, mixed $data): ?string {
            return (is_array($data) && ($data['name'] ?? '') === 'news') ? '/etc/passwd' : null;
        });

        $this->assertSame($default, $this->templateFile('news'), 'a path outside the installation never wins');
    }

    public function testABrokenFilterValueFallsBackToTheDefault(): void
    {
        $default = realpath(SITE_TEMPLATES_DIR . '/news.php');
        $missing = $this->designDir . '/nope.php';
        $this->register(static function (?string $value, mixed $data) use ($missing): ?string {
            return (is_array($data) && ($data['name'] ?? '') === 'news') ? $missing : null;
        });

        $this->assertSame($default, $this->templateFile('news'), 'a filtered path that is not a file is refused');
    }

    public function testTheFilterSeesTheNormalNameGate(): void
    {
        // The name gate stays in front of the filter: a walking-out name is
        // refused before any listener runs (audit finding 1 unchanged).
        $seen = false;
        $this->register(static function (?string $value, mixed $data) use (&$seen): ?string {
            $seen = true;

            return null;
        });

        $this->assertNull($this->templateFile('../../core/version'));
        $this->assertFalse($seen, 'a refused name must never reach any filter');
    }

    public function testANormalButInvalidNameNeverReachesTheFilter(): void
    {
        // "news item" with a space has no containment to save the door —
        // no such file exists, so without the regex gate the FILTER would
        // see a name the door had never vetted.
        $seen = false;
        $this->register(static function (?string $value, mixed $data) use (&$seen): ?string {
            $seen = true;

            return null;
        });

        $this->assertNull($this->templateFile('news item'));
        $this->assertFalse($seen, 'the name regex, not the file check, is the gate in front of the filter');
    }
}
