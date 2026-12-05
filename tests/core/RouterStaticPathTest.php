<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * The dev-server router must find a file it is actually asked for.
 *
 * Measured in the weberruss.studio snapshot (2026-10-03, task D93): the image
 * variants extension names its derivative directories `@slot` and builds their
 * URLs with rawurlencode(), so a request arrives as
 * `/uploads/.image-variants/studio/%40case-ryoku/2560w.avif`.
 * `parse_url(..., PHP_URL_PATH)` does not decode percent-encoding, and the old
 * check asked the filesystem for a file literally named `%40slot`:
 *
 *   uploads/.image-variants/studio/%40case-ryoku/2560w.avif  -> 404
 *   same file on disk: 567 931 bytes, and unkodiert requested -> 200
 *
 * Consequence measured on the page: all five case cards had naturalWidth 0.
 * nginx decodes, so production was unaffected — the local measurement stack was
 * the one that could not see its own images.
 *
 * Decoding is the fix, and decoding is also the risk: `%2e%2e` becomes `..`, and
 * the extension list contains readable types (.txt, .json, .xml, .html). These
 * tests hold both halves — the encoded file is served, a path that leaves the
 * document root is not.
 */
final class RouterStaticPathTest extends TestCase
{
    /** @var string scratch document root */
    private string $docRoot;

    public static function setUpBeforeClass(): void
    {
        // The shipped router is a server script; under the cli SAPI it defines
        // its decision function and stops there (guarded inside the file).
        require_once BASE_PATH . '/router.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->docRoot = $this->env->getBaseDir() . '/web';
        foreach ([
            '/uploads/.image-variants/studio/@case-ryoku',
            '/site/css',
            '/site/assets',
            '/content/01.home',
            '/secret',
        ] as $dir) {
            mkdir($this->docRoot . $dir, 0755, true);
        }
        file_put_contents($this->docRoot . '/uploads/.image-variants/studio/@case-ryoku/2560w.avif', 'avif');
        file_put_contents($this->docRoot . '/site/css/studio.css', 'css');
        file_put_contents($this->docRoot . '/content/01.home/index.md', 'md');
        file_put_contents($this->docRoot . '/index.php', '<?php');
        file_put_contents($this->docRoot . '/secret/token.txt', 'secret');
        // A file outside the document root that a traversal attempt could reach.
        file_put_contents(dirname($this->docRoot) . '/outside.txt', 'outside');
    }

    private function served(string $urlPath): ?string
    {
        return router_static_file($this->docRoot, $urlPath);
    }

    public function testPlainStaticFileIsServed(): void
    {
        $resolved = $this->served('/site/css/studio.css');
        $this->assertNotNull($resolved, 'a plain existing css file must be served');
        $this->assertStringEndsWith('/site/css/studio.css', $resolved);
    }

    public function testPercentEncodedSlotDirectoryIsServed(): void
    {
        // The C7 bug: this exact shape answered 404 while the file was on disk.
        $resolved = $this->served('/uploads/.image-variants/studio/%40case-ryoku/2560w.avif');
        $this->assertNotNull($resolved, 'a percent-encoded path must be resolved against the decoded file name');
        $this->assertStringEndsWith('/@case-ryoku/2560w.avif', $resolved);
    }

    public function testEncodedSpaceIsServed(): void
    {
        file_put_contents($this->docRoot . '/site/assets/my cover.png', 'png');
        $this->assertNotNull($this->served('/site/assets/my%20cover.png'));
    }

    public function testEncodedPathWithoutAFileIsNotServed(): void
    {
        $this->assertNull($this->served('/uploads/.image-variants/studio/%40missing/2560w.avif'));
    }

    public function testDoubleEncodedPathIsNotServed(): void
    {
        // One decode yields "%40case-ryoku", which is not a file name on disk.
        $this->assertNull($this->served('/uploads/.image-variants/studio/%2540case-ryoku/2560w.avif'));
    }

    public function testExtensionsOutsideTheListAreNotServed(): void
    {
        $this->assertNull($this->served('/content/01.home/index.md'), 'markdown is not a static type');
        $this->assertNull($this->served('/index.php'), 'php is executed by the router, never served raw');
    }

    public function testTraversalThroughEncodingStaysInsideTheDocumentRoot(): void
    {
        $this->assertNull($this->served('/%2e%2e/outside.txt'), '%2e%2e must not leave the document root');
        $this->assertNull($this->served('/../outside.txt'), 'a literal traversal must not leave it either');
    }

    public function testDotSegmentsInsideTheRootAreNormalised(): void
    {
        $resolved = $this->served('/site/./css/../css/studio.css');
        $this->assertNotNull($resolved, 'a detour inside the root is the same file');
        $this->assertStringEndsWith('/site/css/studio.css', $resolved);
    }

    public function testNormaliserCollapsesSegments(): void
    {
        $this->assertSame('/a/c', router_normalize_path('/a/b/../c'));
        $this->assertSame('/a/c', router_normalize_path('/a/./b/../c/'));
        $this->assertSame('/etc/passwd', router_normalize_path('/a/../../etc/passwd'));
        $this->assertSame('/', router_normalize_path('/'));
    }

    public function testSymlinkedAssetTreeInsideTheRootIsServed(): void
    {
        // Containment is lexical, so a symlink inside the served tree keeps
        // working - the deployment pattern (uploads/ symlinked out of the doc
        // root) that realpath containment broke, measured in a worktree.
        symlink($this->docRoot . '/site/css', $this->docRoot . '/linked');
        $resolved = $this->served('/linked/studio.css');
        $this->assertNotNull($resolved, 'a symlink inside the document root must still be served');
        $this->assertStringEndsWith('/linked/studio.css', $resolved);
    }

    public function testContainmentIsLexicalNotFilesystemResolved(): void
    {
        // Named trade-off: a symlink that points out of the document root is
        // served, exactly like nginx/apache serve it. The router guards the
        // URL, not the filesystem - the extension list is the real limit here.
        symlink(dirname($this->docRoot) . '/outside.txt', $this->docRoot . '/escape.txt');
        $this->assertNotNull($this->served('/escape.txt'));
        $this->assertStringContainsString('/escape.txt', $this->served('/escape.txt'));
    }

    public function testStaticFileInsideTheDocumentRootKeepsItsOldContract(): void
    {
        // Serving any allowed-extension file inside the root is what the shim
        // always did (robots.txt, sitemap.xml). The guard added here is only
        // about not leaving the root — narrowing it further would break the
        // legitimate types the list carries.
        file_put_contents($this->docRoot . '/robots.txt', 'User-agent: *');
        $this->assertNotNull($this->served('/robots.txt'));
    }

    public function testPathThatIsNotAbsoluteIsNotServed(): void
    {
        $this->assertNull($this->served('site/css/studio.css'));
        $this->assertNull($this->served(''));
    }

    public function testRouterFileRunsNoRequestHandlingOutsideTheServerSapi(): void
    {
        $php = PHP_BINARY ?: 'php';
        $descriptors = [[ 'pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
        $proc = proc_open(escapeshellarg($php) . ' ' . escapeshellarg(BASE_PATH . '/router.php'), $descriptors, $pipes);
        $this->assertIsResource($proc);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        $this->assertSame(0, $code, 'router.php run under cli must exit cleanly, got: ' . $stdout . $stderr);
        $this->assertSame('', $stdout, 'it must not route a request or emit anything');
        $this->assertSame('', $stderr, 'it must not warn about missing server variables');
    }

    public function testDecisionFunctionLivesInTheShippedRouterFile(): void
    {
        $source = file_get_contents(BASE_PATH . '/router.php');
        $this->assertNotFalse($source);
        $this->assertStringContainsString('urldecode(', $source, 'the decode is the fix — a later edit must not drop it');
        $this->assertStringContainsString('router_normalize_path(', $source, 'containment is lexical — realpath() would refuse symlinked asset trees');
        $this->assertStringNotContainsString('realpath($', $source, 'no realpath call: it resolves symlinks and that broke served derivatives');
        $this->assertStringContainsString(
            'router_named_script(',
            $source,
            'a request naming an endpoint file must run that file, not the directory index'
        );
    }

    // ------------------------------------------------------------------
    // router_named_script() — the request must run the endpoint it names
    // ------------------------------------------------------------------

    private function named(string $urlPath): ?string
    {
        // The function is declared in the shipped router script, which this
        // process includes at runtime (setUpBeforeClass). Resolved through a
        // variable because a static reference is judged against the workspace
        // index, which is rooted at the main checkout, not this worktree
        // (.agents/memory/intelephense-index-is-rooted-at-the-main-checkout.md).
        // The assertion is the real check that the shipped file declares it.
        $this->assertTrue(
            function_exists('router_named_script'),
            'router.php must define router_named_script()'
        );

        $callable = 'router_named_script';

        return $callable($this->docRoot, $urlPath);
    }

    public function testANamedEndpointScriptIsHandedToTheServer(): void
    {
        mkdir($this->docRoot . '/api/pages', 0755, true);
        file_put_contents($this->docRoot . '/api/pages/index.php', '<?php');
        file_put_contents($this->docRoot . '/api/pages/show.php', '<?php');

        $resolved = $this->named('/api/pages/show.php');

        $this->assertNotNull(
            $resolved,
            'measured 2026-11-28: this request was served by api/pages/index.php, skipping every check in show.php'
        );
        $this->assertStringEndsWith('/api/pages/show.php', $resolved);
    }

    public function testADirectoryIndexIsNotSubstitutedForAMissingScript(): void
    {
        mkdir($this->docRoot . '/api/pages', 0755, true);
        file_put_contents($this->docRoot . '/api/pages/index.php', '<?php');

        $this->assertNull($this->named('/api/pages/zzz-no-such-file.php'));
    }

    public function testOnlyPhpScriptsAreNamedScripts(): void
    {
        // Static types are the other function's decision; the front-controller
        // URL ('/') and directory indexes must keep the existing behaviour.
        $this->assertNull($this->named('/site/css/studio.css'));
        $this->assertNull($this->named('/'));
        $this->assertNull($this->named('/index.html'));
    }

    public function testTraversalCannotNominateAScriptOutsideTheDocumentRoot(): void
    {
        file_put_contents(dirname($this->docRoot) . '/outside.php', '<?php');

        $this->assertNull($this->named('/../outside.php'));
        $this->assertNull($this->named('/%2e%2e/outside.php'));
    }

    public function testAScriptOutsideTheApiTreeIsNotHandedToTheServer(): void
    {
        // Handing back *every* existing .php would be broader than the bug.
        // The app exposes .php URLs in one place: the API. The frontend is
        // /<slug> through the front controller, the panel is /panel/ - both
        // already reach index.php by the up-traversal, unchanged. So a request
        // for an internal script must stay on the old path instead of being
        // executed, the way the shipped nginx deny rules and .htaccess keep
        // core/, site/ and bin/ from being executed at all. A worktree route is
        // bound to the LAN address by rule (.agents/memory/
        // serve-the-verification-stack-on-the-lan-address.md), so "only the dev
        // server" is not a reason to be loose here.
        mkdir($this->docRoot . '/core/update', 0755, true);
        mkdir($this->docRoot . '/bin', 0755, true);
        file_put_contents($this->docRoot . '/core/update/runner.php', '<?php');
        file_put_contents($this->docRoot . '/bin/sign-manifest.php', '<?php');
        file_put_contents($this->docRoot . '/site/config.php', '<?php');

        $this->assertNull(
            $this->named('/core/update/runner.php'),
            'an internal core script must not become executable just because a request names it'
        );
        $this->assertNull(
            $this->named('/bin/sign-manifest.php'),
            'a signing helper must not be reachable over HTTP in the harness'
        );
        $this->assertNull(
            $this->named('/site/config.php'),
            'the config must not be executed as a page'
        );
    }
}
