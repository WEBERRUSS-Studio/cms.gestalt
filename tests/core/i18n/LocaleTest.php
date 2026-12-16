<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use gestalt\Locale;
use PHPUnit\Framework\TestCase;

/**
 * Locale-Tests.
 *
 * Testet Locale::stripFromUrl() für normale und entartete URL-Eingaben,
 * insbesondere Protocol-relative Pfade (doppelte Schrägstriche), die
 * parse_url() ohne Pfad-Teil liefern.
 */
class LocaleTest extends TestCase
{
    public function testStripFromUrlReturnsPathForNormalUrl(): void
    {
        $this->assertSame('/index.php', Locale::stripFromUrl('/index.php'));
        $this->assertSame('/', Locale::stripFromUrl('/'));
    }

    public function testStripFromUrlDoesNotThrowForProtocolRelativePath(): void
    {
        // Doppelte Schrägstriche in der URL erzeugen einen
        // protocol-relative Pfad; parse_url() liefert dafür keinen
        // PATH-Teil. stripFromUrl() darf trotzdem nicht werfen.
        $this->assertSame('/index.php', Locale::stripFromUrl('//index.php'));
    }

    public function testUrlForNormalizesTheEmptyPathToTheRoot(): void
    {
        // DES-12 (issue #524): the empty path is the homepage — the sitemap
        // passes '' while the head passes '/'. One normalization point
        // decides the form, so the discovery seam (sitemap loc, canonical,
        // hreflang) cannot split across two URLs.
        $prop = new \ReflectionProperty(Locale::class, 'config');
        $before = $prop->getValue(null);
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);
        try {
            $this->assertSame('/', Locale::urlFor(''), 'the empty path is the root');
            $this->assertSame(
                '/de/',
                Locale::urlFor('', 'de'),
                'the prefixed root keeps its slash'
            );
            // The shapes that were already consistent stay exactly as they were.
            $this->assertSame('/', Locale::urlFor('/'));
            $this->assertSame('/de/', Locale::urlFor('/', 'de'));
            $this->assertSame('/de/about', Locale::urlFor('/about', 'de'));
        } finally {
            $prop->setValue(null, $before);
        }
    }
}
