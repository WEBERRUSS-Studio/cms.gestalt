<?php

declare(strict_types=1);

namespace gestalt\tests\core\files;

use gestalt\FileUrls;
use PHPUnit\Framework\TestCase;

/**
 * URL shapes the files API hands to the panel.
 *
 * The portable shape (no BASE_URL) is what content stores and what
 * portableUploadPaths() normalizes to; the panel display resolves it
 * proxy-proof in JS (window.BASE_URL). The regression this guards: the API
 * used to emit BASE_URL-prefixed URLs, which the browser doubled behind the
 * production proxy — the Files view showed no images.
 */
class FileUrlsTest extends TestCase
{
    public function testPortableReferenceForTheUploadsRoot(): void
    {
        $this->assertSame('/uploads/photo.jpg', FileUrls::portable('', 'photo.jpg'));
    }

    public function testPortableReferenceInsideASubdirectory(): void
    {
        $this->assertSame('/uploads/2024/photo.jpg', FileUrls::portable('2024', 'photo.jpg'));
    }

    public function testPortableReferenceNeverCarriesAnInstallPrefix(): void
    {
        $url = FileUrls::portable('media', 'photo.jpg');
        $this->assertStringStartsWith('/uploads/', $url, 'portable means root-absolute without BASE_URL');
        $this->assertStringNotContainsString('weberruss', $url, 'no install-specific path in the reference');
    }
}
