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
}
