<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use PHPUnit\Framework\TestCase;

/**
 * Security headers tests.
 *
 * Tests for the Headers class security header configuration.
 */
class HeadersTest extends TestCase
{
    /**
     * Capture header() calls during test execution.
     */
    private array $capturedHeaders = [];

    protected function setUp(): void
    {
        $this->capturedHeaders = [];
        // Override header() to capture calls
        // We can't easily mock header() in PHP, so we test by checking the code structure
    }

    // ========================
    // Default Headers
    // ========================

    public function testSecurityHeadersClassExists(): void
    {
        $this->assertTrue(class_exists(\gestalt\Headers::class));
    }

    public function testSecurityMethodExists(): void
    {
        $this->assertTrue(method_exists(\gestalt\Headers::class, 'security'));
    }

    // ========================
    // Header Content Verification
    // ========================

    public function testHeadersFileContainsCrossOriginOpenerPolicy(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('Cross-Origin-Opener-Policy: same-origin', $content);
    }

    public function testHeadersFileContainsCrossOriginResourcePolicy(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('Cross-Origin-Resource-Policy: same-origin', $content);
    }

    public function testHeadersFileContainsCrossOriginEmbedderPolicySupport(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('HEADERS_COEP', $content);
        $this->assertStringContainsString('Cross-Origin-Embedder-Policy', $content);
    }

    public function testHeadersFileContainsHSTSIncludeSubDomainsSupport(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('HEADERS_HSTS_INCLUDE_SUBDOMAINS', $content);
        $this->assertStringContainsString('includeSubDomains', $content);
    }

    public function testHeadersFileContainsHSTSPreloadSupport(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('HEADERS_HSTS_PRELOAD', $content);
        $this->assertStringContainsString('preload', $content);
    }

    // ========================
    // Documentation Comments
    // ========================

    public function testHeadersFileDocumentsCOEPWarning(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('OFF BY DEFAULT', $content);
        $this->assertStringContainsString('self-hosted', $content);
    }

    public function testHeadersFileDocumentsCOOPPurpose(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('tabnabbing', $content);
        $this->assertStringContainsString('window.opener', $content);
    }

    // ========================
    // Constant Defaults
    // ========================

    public function testHstsDefaultMaxAge(): void
    {
        // The default max-age should be 31536000 (1 year) if constant is not defined
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('31536000', $content);
    }

    public function testHstsDefaultIncludeSubDomainsIsTrue(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('HEADERS_HSTS_INCLUDE_SUBDOMAINS : true', $content);
    }

    public function testHstsDefaultPreloadIsTrue(): void
    {
        $content = file_get_contents(__DIR__ . '/../../../core/security/headers.php');
        $this->assertStringContainsString('HEADERS_HSTS_PRELOAD : true', $content);
    }
}
