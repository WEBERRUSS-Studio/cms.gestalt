<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the shipped Apache configuration (task F1 follow-up).
 *
 * Why this test exists: the shipped .htaccess declared
 *
 *     AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css
 *                                 application/javascript application/json
 *
 * across two lines. .htaccess has no line continuation, so the second line is a
 * directive of its own. Apache answers "Invalid command 'application/javascript'"
 * — a 500 for every request in the directory. It stayed silent for months because
 * the block sits inside <IfModule mod_deflate.c> and the module was not loaded.
 * The moment a host enabled mod_deflate, the site broke.
 *
 * A configuration file that only works while the feature it configures is absent
 * is a latent failure, and nothing in the suite noticed. This test is the notice.
 */
class HtaccessSyntaxTest extends TestCase
{
    /**
     * Directives the shipped .htaccess is allowed to use.
     *
     * The point of an allowlist rather than a "looks fine" heuristic: the failure
     * shape was a line whose first token is a MIME type. An allowlist refuses any
     * token that is not a directive, which is the same judgement Apache makes.
     *
     * @var list<string>
     */
    private const ALLOWED_DIRECTIVES = [
        'Options',
        'AddDefaultCharset',
        'AddOutputFilterByType',
        'ExpiresActive',
        'ExpiresByType',
        'Header',
        'Require',
        'RewriteCond',
        'RewriteEngine',
        'RewriteRule',
        'SetHandler',
        'AllowOverride',
        'DirectoryIndex',
        'FileETag',
        'AddType',
        'Deny',
        'Allow',
        'Include',
        'ErrorDocument',
        'CustomLog',
        'ErrorLog',
    ];

    /**
     * The non-comment, non-blank lines of a configuration file.
     *
     * Takes the path, not the contents: passing a contents string here is how a
     * helper silently returns nothing and a test passes for the wrong reason.
     *
     * @return list<string>
     */
    private function lines(string $file): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', (string) file_get_contents($file)) as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $out[] = $trimmed;
        }
        return $out;
    }

    public function testEveryLineOfTheShippedHtaccessIsADirectiveOrABlock(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';
        $this->assertFileExists($file);

        $offenders = [];

        foreach ($this->lines($file) as $line) {
            if (preg_match('/^<\/?[A-Za-z]/', $line)) {
                // <IfModule ...>, <FilesMatch ...>, </IfModule>
                continue;
            }

            $first = preg_split('/\s+/', $line)[0] ?? '';

            if (!in_array($first, self::ALLOWED_DIRECTIVES, true)) {
                $offenders[] = $line;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'every line of .htaccess must start with a known directive; '
            . "these do not (Apache would read them as their own directive):\n"
            . implode("\n", $offenders)
        );
    }

    public function testAddOutputFilterByTypeIsDeclaredOnASingleLine(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';

        foreach ($this->lines($file) as $line) {
            if (!str_starts_with($line, 'AddOutputFilterByType')) {
                continue;
            }

            // The exact shape of the old bug: a MIME type on a line of its own.
            $this->assertMatchesRegularExpression(
                '/^AddOutputFilterByType\s+DEFLATE\s+(\S+\s*)+$/',
                $line,
                'the filter list must sit on the same line as the directive'
            );
        }
    }

    public function testDeflateCompressionLevelIsNotUsedInHtaccess(): void
    {
        // Apache: "DeflateCompressionLevel not allowed here" in .htaccess context.
        // Checked on the directive lines only - a comment may name the directive
        // while explaining why it is absent, and that is not a configuration.
        foreach ($this->lines(dirname(__DIR__, 2) . '/.htaccess') as $line) {
            $this->assertStringNotContainsString('DeflateCompressionLevel', $line);
        }
    }

    public function testCompressionIsDeclaredForTextTypesOnly(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // Types that are already compressed and measured to grow under gzip
        // (woff2 +41 / +47 bytes, avif +28 bytes) must not appear in a filter list.
        // Checked inside the filter list, not anywhere in the file: the same media
        // types belong in the Expires block, with the opposite decision.
        $deflated = $this->deflatedTypes(dirname(__DIR__, 2) . '/.htaccess', 'AddOutputFilterByType');
        foreach (['image/png', 'image/jpeg', 'image/webp', 'image/avif', 'font/woff2', 'image/gif'] as $type) {
            $this->assertNotContains($type, $deflated, '.htaccess must not deflate ' . $type);
        }

        $this->assertContains('text/css', $deflated);
        $this->assertContains('application/javascript', $deflated);

        $this->assertMatchesRegularExpression('/gzip\s+on;/', $nginx, 'the nginx reference must declare compression');

        preg_match('/gzip_types[^;]*;/', $nginx, $gzipTypes);
        $nginxTypes = preg_split('/\s+/', trim((string) ($gzipTypes[0] ?? ''), ';')) ?: [];
        array_shift($nginxTypes); // the "gzip_types" token itself

        foreach (['text/css', 'application/javascript', 'image/svg+xml'] as $type) {
            $this->assertContains($type, $nginxTypes, 'the nginx reference must compress ' . $type);
        }
        foreach (['image/png', 'image/jpeg', 'image/webp', 'image/avif', 'font/woff2'] as $type) {
            $this->assertNotContains($type, $nginxTypes, 'the nginx reference must not deflate ' . $type);
        }
    }

    /**
     * The content types a directive lists, taken from the directive's own line.
     *
     * @return list<string>
     */
    private function deflatedTypes(string $file, string $directive): array
    {
        $types = [];
        foreach ($this->lines($file) as $line) {
            if (!str_starts_with($line, $directive)) {
                continue;
            }
            $tokens = preg_split('/\s+/', $line) ?: [];
            array_shift($tokens); // AddOutputFilterByType
            array_shift($tokens); // DEFLATE
            foreach ($tokens as $token) {
                if ($token !== '') {
                    $types[] = $token;
                }
            }
        }
        return $types;
    }

    public function testBothConfigsApplyTheSameRuleToCodeAssets(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        $rule = 'public, max-age=0, must-revalidate';

        $this->assertStringContainsString($rule, $htaccess, '.htaccess must state the revalidate rule');
        $this->assertStringContainsString($rule, $nginx, 'nginx.conf must state the same rule');

        // A long max-age on css/js is the failure this task removed: an update
        // whose reference omits or mis-stamps the ?v= marker would silently
        // serve the old file — the posture must not depend on the stamp.
        $this->assertStringNotContainsString('text/css "access plus 1 month"', $htaccess);
        $this->assertStringNotContainsString('application/javascript "access plus 1 month"', $htaccess);
        $this->assertStringNotContainsString('expires 30d', $nginx, 'css/js must not carry a 30-day max-age');
    }

    public function testUploadedMediaKeepsALongLifetimeInBothConfigs(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // upload.php gives every file a unique suffix, so a media URL that exists
        // never changes content. That is what makes a year defensible here and not
        // defensible for css/js.
        $this->assertMatchesRegularExpression('/max-age=31536000, immutable/', $htaccess);
        $this->assertMatchesRegularExpression('/max-age=31536000, immutable/', $nginx);
    }

    /**
     * Derived media must not inherit the immutable rule.
     *
     * uploads/.image-variants/ and uploads/.thumbs/ are generated from an upload
     * and rewritten at the SAME path when the source changes - the generator skips
     * only while the recorded source fingerprint still matches. Immutable on a
     * path that is rewritten is a stale image the visitor never asks for again.
     *
     * Measured 2026-10-03: touching uploads/studio/case-ryoku.png moved its
     * fingerprint 4386336-1790926759 -> 4386336-1791040267 and rewrote
     * uploads/.image-variants/studio/@case-ryoku/1440w.avif in place. Same URL.
     */
    public function testDerivedMediaIsMarkedAndRevalidatedNotImmutable(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';
        $htaccess = (string) file_get_contents($file);

        $conditions = array_values(array_filter(
            $this->lines($file),
            static fn (string $line): bool => str_starts_with($line, 'RewriteCond') && str_contains($line, 'uploads/')
        ));

        $this->assertNotSame([], $conditions, 'a RewriteCond must recognise a dot-directory under uploads');
        $this->assertStringContainsString(
            'uploads/\\.',
            $conditions[0],
            'the condition must match a dot-directory (uploads/.image-variants/), not any directory'
        );
        $this->assertStringContainsString(
            'ENV=DERIVED_MEDIA:1',
            $htaccess,
            'the recognition has to reach the header rules as an environment flag'
        );

        // The immutable rule must be the exception, not the default: a request that
        // is not derived media gets it.
        $this->assertMatchesRegularExpression(
            '/Header always set Cache-Control "public, max-age=31536000, immutable" env=!DERIVED_MEDIA/',
            $htaccess,
            'immutable may apply only when DERIVED_MEDIA is not set'
        );

        // Both rules have to sit in the SAME FilesMatch section. Measured on the
        // live stack: an env-conditional override placed outside the section lost
        // to the value inside it, on a request where the env var was verifiably
        // set. A rule that depends on section ordering it does not have is a rule
        // that works by accident.
        $section = $this->filesMatchSection($file, 'png|jpg|jpeg|gif|webp|avif|svg|ico');
        $this->assertNotSame('', $section, 'the media FilesMatch section must exist');
        $this->assertStringContainsString('max-age=0, must-revalidate', $section);
        $this->assertStringContainsString('env=!DERIVED_MEDIA', $section);
    }

    /**
     * Every static type the product serves must be named by a caching rule.
     *
     * The failure this catches: woff2 was absent from both FilesMatch lists. It
     * inherited the host's "no-store", so every visit re-downloaded both font
     * files (52 956 bytes) while css and js were cached. A type that is simply not
     * listed does not fail loudly - it silently gets whatever the server defaults
     * to, which is exactly the kind of decision nobody made on purpose.
     */
    public function testEveryServedStaticTypeIsCoveredByACachingRule(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';
        $covered = $this->filesMatchExtensions($file);

        $served = [
            'css', 'js', 'mjs', 'json',
            'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico',
            'woff', 'woff2', 'ttf', 'otf',
        ];

        $missing = array_values(array_diff($served, $covered));

        $this->assertSame(
            [],
            $missing,
            'these types are served by the product but named by no caching rule, so they '
            . "inherit the server default:\n" . implode(', ', $missing)
        );
    }

    /**
     * mod_expires must not write caching headers alongside mod_headers.
     *
     * Measured on the live stack with mod_expires loaded and an Expires block in
     * this file: every media response carried TWO Cache-Control headers -
     * "public, max-age=31536000, immutable" from mod_headers and "max-age=31536000"
     * from mod_expires - and derived media carried an Expires of one year next to a
     * Cache-Control of revalidate. Two modules writing one header is not a belt and
     * a brace, it is two answers to one question.
     */
    public function testOnlyOneModuleWritesTheCachingHeader(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';

        foreach ($this->lines($file) as $line) {
            $this->assertStringNotContainsString('ExpiresActive', $line, 'mod_expires must not be enabled here');
            $this->assertStringNotContainsString('ExpiresByType', $line, 'mod_expires must not set lifetimes here');
        }
    }

    // ---------------------------------------------------------------
    // An error response is not the asset
    // ---------------------------------------------------------------

    /**
     * FilesMatch keys on the file NAME. A request for a real media file that
     * answers 403 or 500 therefore matches the caching rule of a healthy one.
     * Measured on the live stack with a 000-mode .png:
     *
     *   without the rule below   403  Cache-Control: public, max-age=31536000, immutable
     *   with the rule below      403  Cache-Control: no-store
     *
     * "immutable" on a refusal is a promise to never ask again about a file that
     * was merely unreadable for one moment.
     */
    public function testErrorResponsesDoNotInheritTheCachingRuleOfTheFileName(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';

        foreach (['\.(css|js', '\.(png|jpg'] as $section) {
            $body = $this->filesMatchSection($file, $section);

            $this->assertNotSame('', $body, "caching section {$section} is missing");
            $this->assertStringContainsString(
                'Header always set Cache-Control "no-store" expr=%{REQUEST_STATUS}>=400',
                $body,
                "the caching section {$section} must clear Cache-Control on error statuses",
            );
        }
    }

    /**
     * The rule must sit INSIDE the section. Measured twice on this same file, in
     * both directions: a Header directive placed after a FilesMatch section does
     * not override a directive inside it - not the env-conditional one (derived
     * media kept "immutable" while the env var was verifiably set), and not the
     * status-conditional one (a 403 on a .png kept "immutable" until the rule
     * moved inside the section).
     *
     * filesMatchSection() stops at </FilesMatch>, so a rule placed after the
     * section is invisible to it by construction.
     */
    public function testErrorRuleSitsInsideEachCachingSection(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';
        $htaccess = (string) file_get_contents($file);

        $this->assertSame(
            2,
            substr_count($htaccess, 'expr=%{REQUEST_STATUS}>=400'),
            'the error-status rule must appear once per caching section',
        );

        foreach (['\.(css|js', '\.(png|jpg'] as $section) {
            $this->assertStringContainsString(
                'expr=%{REQUEST_STATUS}>=400',
                $this->filesMatchSection($file, $section),
                "the error-status rule must be inside {$section}, not after it",
            );
        }
    }

    /**
     * A missing media file is answered by the front controller with the site's own
     * 404 page - measured, not assumed. An explicit "missing media -> 404" rule
     * was tried and removed: it produced Apache's 404 (236 B, iso-8859-1) instead
     * of the site's (1 016 B, UTF-8). Correct status, worse page.
     */
    public function testMissingMediaIsLeftToTheFrontController(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');

        $this->assertStringNotContainsString(
            'R=404',
            $htaccess,
            'no second 404 mechanism beside the front controller',
        );

        $this->assertStringContainsString(
            "RewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^(.*)$ index.php [QSA,L]",
            $htaccess,
            'the SPA fallback must stay the single fallback for unmatched paths',
        );
    }

    /**
     * The Apache file must deny the repository directory, like the nginx reference does.
     *
     * Measured 2026-10-16 on the live stack (weberruss.studio O16): with a guard installed in
     * the docroot above this file, a checkout that carries its own .htaccess still served its
     * repository — GET /.git/refs/heads/main answered 200 41 B and the 75 719 101 B pack
     * answered 200 — because a parent-directory rewrite is not final when the directory has its
     * own rule set. Checkouts without their own .htaccess answered 404 at the same depth, which
     * is what made the leak look closed. The nginx reference never had this hole: it denies
     * every dot path.
     */
    public function testTheGitDirectoryIsDeniedAndBothConfigsAgreeOnIt(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';

        $rules = array_values(array_filter(
            $this->lines($file),
            static fn (string $line): bool => str_starts_with($line, 'RewriteRule')
                && str_contains($line, '\\.git')
        ));

        $this->assertNotSame([], $rules, '.htaccess must carry a rule for .git');
        // Literal, as every rule expectation in this file is: the shape is the
        // finding. `^\.git/` demanded a slash a git worktree pointer does not
        // have, and that pointer answered 200 twice on this machine — ./github/.git
        // (66 B) and a task worktree's /.git (89 B), each printing an absolute
        // installation path. One rule, boundary on both sides, still [F].
        $this->assertSame(
            ['RewriteRule (^|/)\.git(/|$) - [F,L]'],
            $rules,
            'the .git rule must forbid the request (F) rather than route it, and it '
            . 'must cover .git as a FILE (no trailing slash) at any depth'
        );

        // The nginx reference already denies dot paths; the two files must not disagree.
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');
        $dotBlock = strpos($nginx, 'location ~ /\\.');
        $this->assertNotFalse($dotBlock, 'the nginx reference must carry the dot-path location');
        $this->assertStringContainsString(
            'deny all;',
            substr($nginx, $dotBlock, 120),
            'the nginx reference must keep denying every dot path'
        );
    }

    /**
     * PHP under site/ must be refused by the product, in both shipped configs.
     *
     * Measured 2026-10-22 on the live Apache stack of weberruss.studio (its task O23):
     *
     *   GET /site/urls.php             200    0 B
     *   GET /site/templates/studio.php 200  281 B   PHP fatal "Undefined constant BASE_PATH"
     *                                                in /var/www/html/…/site/templates/studio.php:160
     *   GET /site/components/head.php  200   … B   PHP warning + fatal, same shape
     *
     * The files were reachable and executed: the answer names the absolute path inside the
     * container and a line number. Only the *name* config.php was covered, by the FilesMatch
     * block. The rule is therefore scoped to `.php` — a rule for the whole directory would
     * 403 the product's own assets.
     *
     * QUALITY-96 closed the divergence the whole-directory shape left: the shipped frontend
     * loads site/js/nav.js (footer.php) and the seven site/fonts/*.woff2 (base.css) by URL —
     * measured as the complete asset set. The nginx reference used to deny the whole /site/
     * tree, deadening the mobile nav and falling every display font back on a following
     * nginx. The decided shape: the two asset paths open (their own ^~ blocks, the
     * /uploads/ precedent), the denial's original targets — the tree, dotfiles, the PHP
     * family, config, templates — closed. The nested rules inside the opened blocks are not
     * decoration: a ^~ block's boost bypasses the global `~ /\.` regex and the global PHP
     * router, so without them an opened path would serve a .php file as static text and
     * exempt its dotfiles from the general refusal.
     */
    public function testSitePhpIsDeniedAndBothConfigsRefuseIt(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';

        $rules = array_values(array_filter(
            $this->lines($file),
            static fn (string $line): bool => str_starts_with($line, 'RewriteRule')
                && str_contains($line, 'site/')
        ));

        $this->assertNotSame([], $rules, '.htaccess must carry a rule for PHP files under site/');
        $this->assertMatchesRegularExpression(
            '/^RewriteRule \^site\/[a-zA-Z0-9.*\\\\+?\-]+\.php\$\s+-\s+\[F(,L)?\]$/',
            $rules[0],
            'the site rule must forbid the request (F) rather than route it to the front controller'
        );

        // The directory also holds css/js the frontpage loads by URL. A rule without the .php
        // anchor would 403 the product's own assets — the opposite failure of the one above.
        $this->assertStringContainsString(
            '.php',
            $rules[0],
            'the site rule may only refuse PHP, not the whole directory'
        );

        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // The denial's original target stays closed: the /site/ tree itself.
        $this->assertMatchesRegularExpression(
            '/location \^~ \/site\/\s*\{ deny all; return 404; \}/',
            $nginx,
            'the nginx reference must keep refusing the /site/ tree'
        );

        // The measured asset set — the paths the shipped frontend loads by
        // URL. Each carries its own ^~ block (longest prefix wins over the
        // tree denial), and each keeps the PHP family and dotfiles refused
        // inside: the ^~ boost would otherwise bypass both global rules.
        foreach (['/site/js/', '/site/fonts/'] as $assetPath) {
            $block = strpos($nginx, 'location ^~ ' . $assetPath);
            $this->assertNotFalse(
                $block,
                "the nginx reference must open {$assetPath} — the shipped frontend loads it by URL"
            );

            $window = substr($nginx, $block, 500);
            $this->assertStringContainsString(
                'location ~ /\\.',
                $window,
                "{$assetPath} must keep the dotfile backstop — the ^~ boost bypasses the global ~ /\\. rule"
            );
            $this->assertMatchesRegularExpression(
                '/location ~ \\\.\(php\[0-9\]\?\|phtml\|phar\|pl\|py\|cgi\|sh\)\$/',
                $window,
                "{$assetPath} must keep the PHP-family refusal — the ^~ boost bypasses the global PHP router"
            );
        }
    }

    /**
     * The nginx reference must keep the same three-way split, including the
     * derived-media location winning over the uploads location.
     *
     * nginx chooses the longest matching prefix, so "^~ /uploads/." beats
     * "^~ /uploads/" for every derived file. Written the other way round the
     * derived rule would never be reached - and that is invisible in the config.
     */
    public function testNginxReferenceCarriesTheDerivedMediaLocation(): void
    {
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        $derived = strpos($nginx, 'location ^~ /uploads/.image-variants/');
        $uploads = strpos($nginx, 'location ^~ /uploads/ {');

        $this->assertNotFalse($derived, 'the nginx reference needs a derived-media location');
        $this->assertNotFalse($uploads, 'the nginx reference needs the uploads location');

        preg_match('/location \^~ \/uploads\/\.image-variants\/ \{[^}]*\}/s', $nginx, $block);
        $this->assertNotFalse($derived, 'derived media location found');
        $this->assertStringContainsString('max-age=0, must-revalidate', $block[0] ?? '');
        $this->assertStringNotContainsString('immutable', $block[0] ?? '', 'derived media may not be immutable');

        // Fonts must be named, not left to the server default.
        $this->assertMatchesRegularExpression('/location ~\* \\\.\(css\|js\|mjs\|json\|woff2\?\)\$/', $nginx);
    }

    /**
     * The body of one FilesMatch section, found by a substring of its pattern.
     *
     * Line-based on purpose: the pattern carries escaped characters, and a regex
     * that has to reproduce those escapes is a test that fails on its own helper
     * instead of on the configuration.
     */
    private function filesMatchSection(string $file, string $patternSubstring): string
    {
        $lines = preg_split('/\r?\n/', (string) file_get_contents($file)) ?: [];
        $body = [];
        $in = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (!$in && str_starts_with($trimmed, '<FilesMatch') && str_contains($trimmed, $patternSubstring)) {
                $in = true;
                continue;
            }
            if ($in && $trimmed === '</FilesMatch>') {
                break;
            }
            if ($in) {
                $body[] = $trimmed;
            }
        }

        return implode("\n", $body);
    }

    /**
     * Every extension named by a FilesMatch pattern in the file.
     *
     * @return list<string>
     */
    private function filesMatchExtensions(string $file): array
    {
        preg_match_all('/<FilesMatch "\\\\?\.\(([^)]+)\)\$">/', (string) file_get_contents($file), $matches);

        $extensions = [];
        foreach ($matches[1] ?? [] as $alternatives) {
            foreach (explode('|', $alternatives) as $alternative) {
                // "woff2?" means woff or woff2.
                if (str_ends_with($alternative, '?')) {
                    $extensions[] = rtrim($alternative, '?');
                    $extensions[] = rtrim($alternative, '?') . '2';
                    continue;
                }
                $extensions[] = $alternative;
            }
        }

        return array_values(array_unique($extensions));
    }

    // ------------------------------------------------------------------
    // The protected path set: both shipped configs, and the runnable check
    // ------------------------------------------------------------------

    /**
     * Directories the product considers internal.
     *
     * @var array<string,string> path => the Apache rule that must refuse it
     */
    private const PROTECTED_DIRS = [
        'content/' => 'RewriteRule ^content/ - [F,L]',
        // Not `^\.git/`: a git worktree pointer is a FILE named `.git` with no
        // trailing slash, and the slash-carrying rule answered 200 for it twice —
        // ./github/.git (66 B) and every task worktree's /.git (89 B), each
        // printing an absolute installation path. The rule must match the path
        // with or without the slash, at any depth this file governs.
        '.git' => 'RewriteRule (^|/)\.git(/|$) - [F,L]',
        '.cache/' => 'RewriteRule ^\.cache/ - [F,L]',
        '.logs/' => 'RewriteRule ^\.logs/ - [F,L]',
        '.backups/' => 'RewriteRule ^\.backups/ - [F,L]',
        'vendor/' => 'RewriteRule ^vendor/ - [F,L]',
        'node_modules/' => 'RewriteRule ^node_modules/ - [F,L]',
        'tests/' => 'RewriteRule ^tests/ - [F,L]',
        // The CLI entry point: a shell tool. cli/gestalt has no .php suffix,
        // so an ungoverned web read would serve it as text; the file also
        // refuses a non-CLI SAPI, and the URL layer does not rely on that.
        'cli/' => 'RewriteRule ^cli/ - [F,L]',
        // The PHP internals of the product (SEC-01, audit F3/F5): the class the
        // configs closed for tests/ and cli/ was left open for these roots —
        // measured 2026-12-14: a stock Apache served core/helpers.php and
        // bin/secret-scan.sh as plain text, and a built tree would serve
        // modules/, coverage/ (test reports carry absolute paths) and dist/
        // the same way the moment those directories exist on the served root.
        'core/' => 'RewriteRule ^core/ - [F,L]',
        'bin/' => 'RewriteRule ^bin/ - [F,L]',
        'modules/' => 'RewriteRule ^modules/ - [F,L]',
        'coverage/' => 'RewriteRule ^coverage/ - [F,L]',
        'dist/' => 'RewriteRule ^dist/ - [F,L]',
        // The retired publication helper attached the published branch as a generated
        // worktree at ./github — a second, complete copy of the application
        // inside the served root. See the block in .htaccess.
        'github/' => 'RewriteRule ^github/ - [F,L]',
        // The protected media tree (Decision 0057): originals and derivatives
        // of protected media leave the public uploads/ scope; the extension's
        // endpoint is the only door, so both shipped configs refuse the tree.
        // Unanchored per the worktree-depth lesson — as the dot rule above.
        'uploads/protected/' => 'RewriteRule (^|/)uploads/protected/ - [F,L]',
    ];

    public function testEveryProtectedDirectoryIsRefusedByApache(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');

        foreach (self::PROTECTED_DIRS as $path => $rule) {
            $this->assertStringContainsString(
                $rule,
                $htaccess,
                '.htaccess must refuse ' . $path
            );
        }

        // site/ is refused for its PHP part only — the directory also holds the
        // css/js the shipped templates load by URL (.htaccess explains why).
        $this->assertStringContainsString('RewriteRule ^site/.*\.php$ - [F,L]', $htaccess);
    }

    public function testEveryProtectedDirectoryIsRefusedByTheNginxReference(): void
    {
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // One rule covers every dot path: .git, .cache, .logs, .backups, .env.
        // Literal, because the rule's own backslash is the thing being asserted
        // and a regex around it is a escaping trap worth avoiding.
        $this->assertStringContainsString(
            'location ~ /\. {',
            $nginx,
            'nginx.conf must refuse dot paths (.git, .cache, .logs, .backups, .env)'
        );

        // Each of these blocks is written on one line, so one line must carry
        // both the location and the refusal.
        foreach (['content/', 'site/', 'tests/', 'vendor/', 'node_modules/', 'github/', 'cli/', 'core/', 'bin/', 'modules/', 'coverage/', 'dist/', 'uploads/protected/'] as $path) {
            $this->assertMatchesRegularExpression(
                '/^\s*location\s+\^~\s+\/' . preg_quote($path, '/') . '.*deny all.*$/m',
                $nginx,
                'nginx.conf must deny ' . $path
            );
        }
    }

    /**
     * The same set has to be checkable against a running server, or "the deny
     * rules are required" stays a sentence nobody verifies.
     */
    public function testTheRunnableCheckProbesTheSamePaths(): void
    {
        $script = dirname(__DIR__, 2) . '/bin/check-public-paths.sh';
        $this->assertFileExists($script);
        $this->assertStringContainsString('#!/usr/bin/env bash', (string) file_get_contents($script));
        $this->assertTrue(
            is_executable($script),
            'bin/check-public-paths.sh must be executable so the release gate can run it'
        );

        $source = (string) file_get_contents($script);
        foreach (array_keys(self::PROTECTED_DIRS) as $path) {
            $this->assertStringContainsString(
                '/' . $path,
                $source,
                'the check must probe ' . $path
            );
        }

        $this->assertStringContainsString('/site/config.php', $source, 'the check must probe the config');
        $this->assertStringContainsString('/.env', $source, 'the check must probe the environment file');
    }

    /**
     * The probe list is the product's one list of protected URLs: the shell
     * probe runs it, the doctor command runs the script (QUALITY-48 — one
     * policy, several doors, no copy in PHP), and this test pins it. A path
     * removed here loosens the confidentiality promise silently, which is the
     * drift class QUALITY-37 named; any change — shrinking OR growing — must
     * be an act visible in a diff, so the set is snapshotted exactly.
     *
     * @var list<string>
     */
    private const PROBE_LIST_SNAPSHOT = [
        '/content/',
        '/content/pages/',
        '/site/',
        '/site/config.php',
        '/site/managed.php',
        '/.env',
        '/.git',
        '/.git/HEAD',
        '/.cache/',
        '/.logs/',
        '/.backups/',
        '/.github/',
        '/.github/workflows/ci.yml',
        '/vendor/',
        '/vendor/composer/installed.json',
        '/node_modules/',
        '/tests/',
        '/tests/core/',
        '/cli/',
        '/cli/gestalt',
        // SEC-01 — the product's own code roots, refused by both shipped configs
        // and probed inside too (a rule that denies the directory but serves the
        // file protects nothing — the shape this list already learned from
        // .github/workflows and uploads/protected).
        '/core/',
        '/core/helpers.php',
        '/bin/',
        '/bin/secret-scan.sh',
        '/modules/',
        '/modules/content/',
        '/coverage/',
        '/dist/',
        '/composer.json',
        '/composer.lock',
        '/package.json',
        '/package-lock.json',
        '/extensions/password/runtime/',
        '/extensions/password/runtime/config.json',
        '/extensions/demo-design/templates/',
        '/extensions/demo-design/templates/news-item.php',
        '/github/',
        '/github/panel/',
        '/github/.git',
        '/uploads/protected/',
        '/uploads/protected/probe/',
        '/uploads/protected/probe/probe.png',
        '/uploads/protected/probe/.variants/probe.png',
    ];

    public function testTheProbeListIsSnapshotPinned(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/check-public-paths.sh');

        $this->assertMatchesRegularExpression(
            '/PROTECTED_PATHS=\(.*?\n\)/s',
            $script,
            'the probe list must live in the PROTECTED_PATHS array'
        );
        $block = substr($script, (int) strpos($script, 'PROTECTED_PATHS=('));
        $block = substr($block, 0, (int) strpos($block, "\n)"));
        preg_match_all('/"([^"]+)"/', $block, $matches);

        $this->assertSame(
            self::PROBE_LIST_SNAPSHOT,
            $matches[1],
            'the probe list changed — shrinking it loosens the confidentiality promise '
                . 'silently; any change is an act, so this snapshot must move with it'
        );
    }

    /**
     * The deny set is anchored at the served root, so a nested copy of the
     * application is a hole in it — measured, not theorised.
     *
     * The retired publication helper attached the published branch as a worktree at
     * ./github (a generated folder to look at, never a place to work). Measured
     * 2026-12-07 on the dev stack with that folder present, before this test
     * existed:
     *
     *   GET /github/index.php   200  8 156 B   a second, stale CMS instance
     *   GET /github/panel/      200 11 702 B   a second admin panel
     *   GET /github/.git         200     66 B   "gitdir: <checkout>/.git/worktrees/github"
     *
     * while /content/pages answered 403 at the same depth. The dot-path rule is
     * `^\.git/` — with a slash — so the worktree pointer file, which carries no
     * slash, fell through it and printed an absolute installation path.
     *
     * `^github/` covers the pointer as well, being a directory prefix. The
     * runnable check has to probe the shape that actually broke: a dot file at
     * depth, not only a dot directory.
     */
    public function testANestedCopyOfTheApplicationIsRefusedToo(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $this->assertStringContainsString(
            'RewriteRule ^github/ - [F,L]',
            $htaccess,
            'the generated published mirror must not be a URL surface'
        );

        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/check-public-paths.sh');
        // The pointer shape at both levels it exists on this machine: the mirror
        // in the app root and a task worktree one directory deeper.
        foreach (['/.git', '/github/', '/github/.git', '/github/panel/'] as $path) {
            $this->assertStringContainsString(
                '"' . $path . '"',
                $source,
                'the runnable check must probe the nested-copy shape: ' . $path
            );
        }
    }

    /**
     * The two shipped configs must refuse the SAME dot paths.
     *
     * Measured 2026-12-08 on the live Apache stack, at two depths, with CI on
     * the same commit green:
     *
     *   GET /cms.gestalt/.github/workflows/ci.yml                    200  6 518 B
     *   GET /worktrees/cms.gestalt/<br>/.github/workflows/ci.yml     200  6 518 B
     *
     * The Apache file denied the dot paths it happened to name — `.git`,
     * `.cache/`, `.logs/`, `.backups/` — so every other dot directory was
     * served: here the CI configuration, with its runner labels and internal
     * service names. The nginx reference never had the hole
     * (`location ~ /\. { deny all; }`), which means the config this project
     * does not ship as its production file was the stricter one, and any
     * feature adding a dot directory (a cache, a runtime state dir,
     * `.well-known`) would be open on Apache and closed on nginx.
     *
     * The nginx reference carries exactly two dot exceptions —
     * `location ^~ /uploads/.image-variants/` and `…/.thumbs/` — because derived
     * media is not an internal: it is the delivered image. The Apache rule must
     * carry the same two, or the shipped front page breaks the moment its deny
     * set becomes correct; and they must be those two, not \"every dot path under
     * uploads/\", which is a shape wider than the feature (QUALITY-19).
     */
    public function testEveryDotPathIsRefusedByApacheWithTheSameExceptionsAsNginx(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');

        // One rule for every dot path. Unanchored on purpose: a task worktree
        // or the published mirror is served at its own depth, where a
        // root-anchored rule never reaches (that is the lesson of `^\.git/`).
        $this->assertStringContainsString(
            'RewriteRule (^|/)\. - [F,L]',
            $htaccess,
            '.htaccess must refuse every dot path, not only the ones it happens to name'
        );

        // The exceptions must be the ones nginx has — the two generated dirs, and
        // only those (the shape \"every dot path under uploads/\" is what QUALITY-19
        // closed: it served a dot file dropped directly into uploads/).
        foreach (
            [
                'RewriteCond %{REQUEST_URI} !(^|/)uploads/\\.image-variants/',
                'RewriteCond %{REQUEST_URI} !(^|/)uploads/\\.thumbs/',
            ] as $condition
        ) {
            $this->assertStringContainsString(
                $condition,
                $htaccess,
                'the derived-media exception must match the nginx reference, '
                . 'otherwise the shipped images stop being served'
            );
        }

        // The runnable check must probe a dot FILE that really exists. A dot
        // DIRECTORY can answer 403 from `Options -Indexes` and look protected
        // while the file inside it answers 200 — the vacuity shape QUALITY-16
        // removed for the rest of the list.
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/check-public-paths.sh');
        foreach (['/.github/', '/.github/workflows/ci.yml'] as $path) {
            $this->assertStringContainsString(
                '"' . $path . '"',
                $source,
                'the runnable check must probe ' . $path
            );
        }
    }

    /**
     * The dot exception names the two generated directories — nothing wider.
     *
     * The exception that PR #67 added ("exactly as wide as the nginx reference")
     * was written as a *shape*: every dot path under `uploads/`. Measured on the
     * worktree route on 2026-12-08, with a real file placed where the shape
     * allows one:
     *
     *   GET /worktrees/…/uploads/.leak-probe.txt   200  14 B
     *
     * A dot file dropped directly into `uploads/` was served — by both configs,
     * since each carried the same wide shape. `uploads/` is where user files
     * live; whatever lands there in a dot file (a tool's cache, a backup remnant,
     * an editor swap) becomes public, which is the same class as the dot-path
     * finding that opened this row, one directory deeper.
     *
     * The generated set is closed and named in this repository's own tooling —
     * `router.php` serves it, `bin/backup.sh` excludes it, `tests/e2e/lib/instance.js`
     * copies it, `panel/css/admin.css` styles it: `.image-variants/` and
     * `.thumbs/`. Naming those two is exactly as wide as the feature and no wider,
     * and a future generated directory must be named here to exist — which is the
     * point: the exception fails closed.
     */
    public function testTheDerivedMediaExceptionNamesTheTwoGeneratedDirsAndNothingWider(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // Apache: two named exceptions, ANDed before the general dot refusal.
        foreach (
            [
                'RewriteCond %{REQUEST_URI} !(^|/)uploads/\\.image-variants/',
                'RewriteCond %{REQUEST_URI} !(^|/)uploads/\\.thumbs/',
            ] as $condition
        ) {
            $this->assertStringContainsString(
                $condition,
                $htaccess,
                'the Apache exception must name a generated directory, not every dot path in uploads/'
            );
        }

        $wide = 'RewriteCond %{REQUEST_URI} !(^|/)uploads/\\.';
        $wideLines = array_values(array_filter(
            $this->lines(dirname(__DIR__, 2) . '/.htaccess'),
            static fn (string $line): bool => trim($line) === $wide
        ));
        $this->assertSame(
            [],
            $wideLines,
            'the wide shape re-opens the row: a dot file directly in uploads/ is served '
            . '(the named conditions contain the same prefix, so this is asserted per line)'
        );

        // nginx: the same two names, each `^~` so it beats `location ~ /\\.`.
        foreach (
            [
                'location ^~ /uploads/.image-variants/ {',
                'location ^~ /uploads/.thumbs/ {',
            ] as $block
        ) {
            $this->assertStringContainsString($block, $nginx, 'the nginx reference must carry ' . $block);
            $at = strpos($nginx, $block);
            $body = substr($nginx, (int) $at, (int) strpos(substr($nginx, (int) $at), '}')) ?: '';
            $this->assertStringContainsString('max-age=0, must-revalidate', $body, $block . ' is derived media');
            $this->assertStringNotContainsString('immutable', $body, $block . ' may not be immutable');
        }

        $this->assertStringNotContainsString(
            'location ^~ /uploads/. {',
            $nginx,
            'the wide shape re-opens the row on nginx too'
        );
    }

    /**
     * An extension's runtime state directory is an internal, on every host.
     *
     * Measured 2026-12-11 on the live Apache stack, with every shipped deny rule
     * in place and CI green on the same commit:
     *
     *   GET /extensions/password/runtime/config.json   200  (~300 B, argon2id)
     *   GET /extensions/.settings.json                 403
     *
     * The dot rule closed the dot state file; `extensions/<slug>/runtime/` —
     * gitignored per-install state, and the password gate keeps its ARGON2ID
     * GATE HASH there — was never a dot path and no rule named it. Serving it
     * hands out the offline-cracking target for the site lockdown. An
     * extension's own secrets land in the same shape (the webhooks package
     * stores HMAC signing secrets there), so the deny belongs to the product:
     *   - `extensions/.htaccess` — one guard under the packages' own
     *     directory, so it travels with any install that ships the layer
     *     (the C23 lesson: a guard someone else must write is not a
     *     protection) and stays tracked, unlike the gitignored runtime
     *     directories it protects;
     *   - the two shipped configs refuse the shape as defense in depth;
     *   - the runnable probe names the FILE, not just the directory — a
     *     directory can answer 403 from -Indexes while the file inside
     *     answers 200 (QUALITY-16's vacuity shape).
     */
    public function testExtensionRuntimeStateIsRefusedByBothConfigs(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $this->assertStringContainsString(
            'RewriteRule ^extensions/[^/]+/runtime/ - [F,L]',
            $htaccess,
            'the Apache deny must name the runtime shape, relative so it reaches worktree depths'
        );

        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');
        $this->assertStringContainsString(
            'location ~ ^/extensions/[^/]+/runtime/ {',
            $nginx,
            'the nginx reference must carry the same shape'
        );

        // The package layer carries its own guard — the rule that works on a
        // host that ships neither config above. It sits in extensions/ itself
        // because the runtime directories are per-install state and fully
        // gitignored: nothing guard-shaped may live inside what the guard
        // denies, or the release pipeline's instance-state find trips on it.
        $guardPath = dirname(__DIR__, 2) . '/extensions/.htaccess';
        $this->assertFileExists($guardPath, 'the extension layer must carry its own runtime guard');
        $guard = (string) file_get_contents($guardPath);
        $this->assertMatchesRegularExpression(
            '/RewriteRule \S*runtime\/.*\[F/',
            $guard,
            'the layer guard must refuse the runtime shape'
        );

        // Runtime CONTENT stays untracked — the guard lives above the ignore,
        // not inside it.
        $this->assertMatchesRegularExpression(
            '/^extensions\/\*\/runtime\//m',
            (string) file_get_contents(dirname(__DIR__, 2) . '/.gitignore'),
            'extension runtime state must stay gitignored whole'
        );

        // And the runnable check probes the file shape, not only the directory.
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/check-public-paths.sh');
        foreach (['/extensions/password/runtime/', '/extensions/password/runtime/config.json'] as $path) {
            $this->assertStringContainsString(
                '"' . $path . '"',
                $source,
                'the probe must name ' . $path . ' — the directory alone is the vacuous half'
            );
        }
    }

    /**
     * DES-04 — a package's PRESENTATION roots are web-denied by the host, not
     * by a per-file convention inside the template.
     *
     * Measured exposure (Decision 0067's baseline): the shipped rules denied
     * only each package's `runtime/` directory — every package template was
     * directly
     * URL-executable PHP (the answer was a fatal with the render scope absent,
     * 200-status or a leaked warning trail depending on the display setting).
     * The honest answer at the time lived inside each shipped template: the
     * demo-design guard `if (!isset($entry, $collection)) { 403 }` — a rule
     * every partner package can ship wrong or not at all.
     *
     * R2 replaces it with one host rule mirroring the `site/` denial: direct
     * request execution is refused under `extensions/<slug>/templates|components/`,
     * in the layer guard that travels with the installed layer AND in both
     * shipped server configs. Declared endpoints stay reachable — the
     * webhooks `api.php` precedent: the rule names presentation roots, not
     * the package's api surfaces. The demo-design guard is gone as the
     * dogfood proof that a package needs no self-protection.
     */
    public function testPackagePresentationRootsAreDeniedByBothConfigs(): void
    {
        $guardPath = dirname(__DIR__, 2) . '/extensions/.htaccess';
        $guard = (string) file_get_contents($guardPath);
        $this->assertMatchesRegularExpression(
            '/RewriteRule \S*\(templates\|components\).*\[F/',
            $guard,
            'the layer guard must refuse the presentation roots'
        );

        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $this->assertStringContainsString(
            'RewriteRule ^extensions/[^/]+/(templates|components)/ - [F,L]',
            $htaccess,
            'the root Apache config must name the presentation shape'
        );

        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');
        $this->assertStringContainsString(
            'location ~ ^/extensions/[^/]+/(templates|components)/ {',
            $nginx,
            'the nginx reference must carry the same shape'
        );

        // The probe names a REAL shipped file inside a presentation root —
        // the file-is-the-finding rule, not a phantom path.
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/check-public-paths.sh');
        foreach (['/extensions/demo-design/templates/', '/extensions/demo-design/templates/news-item.php'] as $path) {
            $this->assertStringContainsString(
                '"' . $path . '"',
                $source,
                'the probe must name ' . $path . ' — a real template, not a phantom'
            );
        }

        // Dogfood: the shipped design template carries no self-guard anymore —
        // the host rule is the protection.
        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/extensions/demo-design/templates/news-item.php');
        $this->assertStringNotContainsString(
            'http_response_code(403)',
            $template,
            'the per-file guard convention ends with the host rule (R2)'
        );
    }

    /**
     * The protected media tree is refused by both shipped configs — and the
     * derived-media exceptions survive the addition (MEDIA-02, Decision 0057).
     *
     * Protected originals and derivatives leave the public uploads/ scope into
     * `uploads/protected/`; the extension's endpoint is the only door, so a
     * direct URL must be refused by the server configs. The two rules that
     * must not drift apart:
     *
     *   - the protected deny itself (both configs, named below);
     *   - the derived-media exceptions (`uploads/.image-variants/`,
     *     `uploads/.thumbs/` stay public) — a "fix" that swallows them under a
     *     wide uploads/ deny re-opens the row this file's QUALITY-19 history
     *     closed: the shipped front page breaks the moment its deny set
     *     becomes correct.
     *
     * Neither can drift without the other: removing the protected deny, or
     * widening any deny over the two generated dirs, reddens this test.
     *
     * The in-tree guard (the extension writes its own `uploads/protected/
     * .htaccess` when it creates the root — the C23 lesson) is named here for
     * MEDIA-04 to carry; it cannot be pinned before the extension exists.
     */
    public function testProtectedMediaTreeIsRefusedByBothConfigs(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $this->assertStringContainsString(
            'RewriteRule (^|/)uploads/protected/ - [F,L]',
            $htaccess,
            'the Apache deny must name the protected tree, unanchored per the worktree lesson'
        );

        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');
        $this->assertMatchesRegularExpression(
            '/^\s*location\s+\^~\s+\/uploads\/protected\/\s*\{\s*deny all;\s*return 404;\s*\}$/m',
            $nginx,
            'the nginx reference must carry the same refusal, `^~` so it beats the general /uploads/ block'
        );

        // The parity half: the two generated dirs stay public in BOTH configs —
        // the protected deny must not have swallowed them.
        foreach (
            [
                'RewriteCond %{REQUEST_URI} !(^|/)uploads/\\.image-variants/',
                'RewriteCond %{REQUEST_URI} !(^|/)uploads/\\.thumbs/',
            ] as $condition
        ) {
            $this->assertStringContainsString($condition, $htaccess, 'the derived-media exceptions must survive');
        }
        foreach (
            ['location ^~ /uploads/.image-variants/ {', 'location ^~ /uploads/.thumbs/ {'] as $block
        ) {
            $this->assertStringContainsString($block, $nginx, 'the derived-media blocks must survive');
        }

        // The runnable check names the FILE shapes — a planted original and a
        // planted derivative — not only the tree root.
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/check-public-paths.sh');
        foreach (
            [
                '/uploads/protected/',
                '/uploads/protected/probe/',
                '/uploads/protected/probe/probe.png',
                '/uploads/protected/probe/.variants/probe.png',
            ] as $path
        ) {
            $this->assertStringContainsString(
                '"' . $path . '"',
                $source,
                'the probe must name ' . $path . ' — the live drill plants a file at it'
            );
        }
    }

    // ==================================================================
    // SEC-10 (Decision 0070): the static uploads/ tree answers CSP
    // default-src 'none' + nosniff in BOTH shipped configs.
    // ==================================================================

    public function testTheApacheUploadsFileCarriesCspNoneAndNosniff(): void
    {
        $file = dirname(__DIR__, 2) . '/uploads/.htaccess';
        $source = (string) file_get_contents($file);

        // 'always' matters: without it mod_headers skips error statuses.
        $this->assertStringContainsString(
            'Header always set Content-Security-Policy "default-src \'none\'"',
            $source,
            'a direct-opened /uploads file must answer a CSP that lets it fetch nothing'
        );
        $this->assertStringContainsString(
            'Header always set X-Content-Type-Options "nosniff"',
            $source,
            'the static tree gets the same nosniff posture the API Responses carry'
        );
        $this->assertMatchesRegularExpression(
            '/<IfModule mod_headers\.c>.*Header always set Content-Security-Policy/s',
            $source,
            'the Header lines live inside <IfModule mod_headers.c> — a host without the module must not 500'
        );
    }

    public function testTheNginxUploadsBlocksCarryCspNoneAndNosniff(): void
    {
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // Three serving blocks in the uploads tree (Decision 0070 D2/D3); the
        // deny blocks answer no files and need none.
        $blocks = [
            'location ^~ /uploads/.image-variants/',
            'location ^~ /uploads/.thumbs/',
            'location ^~ /uploads/',
        ];
        foreach ($blocks as $head) {
            // One nesting level allowed (the general block nests the script
            // deny). '#' delimiter throughout: preg_quote was told to spare
            // '/', and the quoted heads carry it.
            $pattern = '#' . preg_quote($head, '#') . ' \{(?:[^{}]|\{[^}]*\})*\}#s';
            $this->assertSame(1, preg_match($pattern, $nginx, $m), 'the ' . $head . ' block must exist');
            $this->assertStringContainsString(
                'add_header Content-Security-Policy "default-src \'none\'" always;',
                $m[0],
                $head . ' must pin the CSP posture (always: error statuses carry it too)'
            );
            $this->assertStringContainsString(
                'add_header X-Content-Type-Options "nosniff" always;',
                $m[0],
                $head . ' must pin the nosniff posture'
            );
        }
    }
}
