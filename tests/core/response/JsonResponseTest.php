<?php

declare(strict_types=1);

namespace gestalt\tests\core\response;

use gestalt\JsonResponse;
use PHPUnit\Framework\TestCase;

/**
 * JsonResponse-Tests.
 *
 * Testet alle Response-Methoden und ihre JSON-Ausgabe.
 */
class JsonResponseTest extends TestCase
{
    private int $obLevelBefore = 0;

    protected function setUp(): void
    {
        // Record the output buffering depth before this test
        $this->obLevelBefore = ob_get_level();
    }

    protected function tearDown(): void
    {
        // Only clean up buffers that were opened after setUp
        while (ob_get_level() > $this->obLevelBefore) {
            ob_end_clean();
        }
    }

    // ========================
    // success()
    // ========================

    public function testSuccessWithData(): void
    {
        ob_start();
        JsonResponse::success(['id' => 1, 'name' => 'Test']);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertTrue($data['success']);
        $this->assertSame(['id' => 1, 'name' => 'Test'], $data['data']);
        $this->assertSame(200, http_response_code());
    }

    public function testSuccessWithMessage(): void
    {
        ob_start();
        JsonResponse::success(null, 'Operation complete');
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertTrue($data['success']);
        $this->assertSame('Operation complete', $data['message']);
    }

    public function testSuccessWithBoth(): void
    {
        ob_start();
        JsonResponse::success(['id' => 1], 'Created', 201);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertTrue($data['success']);
        $this->assertSame(1, $data['data']['id']);
        $this->assertSame('Created', $data['message']);
    }

    // ========================
    // error()
    // ========================

    public function testError(): void
    {
        ob_start();
        JsonResponse::error('Something went wrong', httpCode: 400);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Something went wrong', $data['message']);
    }

    public function testErrorWithErrors(): void
    {
        ob_start();
        JsonResponse::error('Bad request', ['field' => 'required'], 422);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame(['field' => 'required'], $data['errors']);
    }

    // ========================
    // validationFailure()
    // ========================

    public function testValidationFailure(): void
    {
        ob_start();
        JsonResponse::validationFailure(['email' => 'invalid email']);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Validation failed.', $data['message']);
        $this->assertSame(['email' => 'invalid email'], $data['errors']);
    }

    // ========================
    // notFound()
    // ========================

    public function testNotFound(): void
    {
        ob_start();
        JsonResponse::notFound('User not found');
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('User not found', $data['message']);
    }

    // ========================
    // conflict()
    // ========================

    public function testConflict(): void
    {
        ob_start();
        JsonResponse::conflict('Email already taken');
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Email already taken', $data['message']);
    }

    // ========================
    // unauthorized()
    // ========================

    public function testUnauthorized(): void
    {
        ob_start();
        JsonResponse::unauthorized('Login required');
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Login required', $data['message']);
    }

    // ========================
    // forbidden()
    // ========================

    public function testForbidden(): void
    {
        ob_start();
        JsonResponse::forbidden('Access denied');
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Access denied', $data['message']);
    }

    // ========================
    // methodNotAllowed()
    // ========================

    public function testMethodNotAllowed(): void
    {
        ob_start();
        JsonResponse::methodNotAllowed();
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Method not allowed.', $data['message']);
        $this->assertSame(405, http_response_code());
    }

    public function testMethodNotAllowedCustomMessage(): void
    {
        ob_start();
        JsonResponse::methodNotAllowed('Only POST is allowed');
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Only POST is allowed', $data['message']);
        $this->assertSame(405, http_response_code());
    }

    // ========================
    // serverError()
    // ========================

    public function testServerError(): void
    {
        ob_start();
        JsonResponse::serverError('Division by zero');
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('An internal error occurred.', $data['message']);
    }

    public function testServerErrorWithDebug(): void
    {
        ob_start();
        JsonResponse::serverError('Division by zero', debug: true);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Division by zero', $data['message']);
        $this->assertSame('Division by zero', $data['error']);
    }

    // ========================
    // tooManyRequests()
    // ========================

    public function testTooManyRequests(): void
    {
        ob_start();
        JsonResponse::tooManyRequests('Rate limit exceeded', 60);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertFalse($data['success']);
        $this->assertSame('Rate limit exceeded', $data['message']);
        $this->assertSame(60, $data['retryAfter']);
    }

    // ========================
    // make()
    // ========================

    public function testMake(): void
    {
        ob_start();
        JsonResponse::make(['custom' => 'data'], 200);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertSame(['custom' => 'data'], $data);
    }

    // ========================
    // paginated()
    // ========================

    public function testPaginated(): void
    {
        ob_start();
        JsonResponse::paginated(['item1', 'item2'], 1, 10, 25);
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertNotNull($data);
        $this->assertTrue($data['success']);
        $this->assertSame(['item1', 'item2'], $data['data']['items']);
        $this->assertSame(1, $data['data']['pagination']['currentPage']);
        $this->assertSame(10, $data['data']['pagination']['perPage']);
        $this->assertSame(25, $data['data']['pagination']['total']);
        $this->assertSame(3, $data['data']['pagination']['lastPage']);
        $this->assertTrue($data['data']['pagination']['hasMore']);
    }

    // ========================
    // Content-Type header
    // ========================

    public function testSuccessContentType(): void
    {
        // Skip header checks in CLI mode (headers_list() is empty)
        if (PHP_SAPI === 'cli') {
            $this->markTestSkipped('Header checks not available in CLI mode.');
        }

        ob_start();
        JsonResponse::success();
        ob_end_clean();

        $this->assertResponseHeader('Content-Type', 'application/json');
    }

    /**
     * Helper to check response headers.
     */
    private function assertResponseHeader(string $name, string $expected): void
    {
        $headers = headers_list();
        foreach ($headers as $header) {
            if (stripos($header, $name . ':') === 0) {
                $this->assertTrue(
                    stripos($header, $expected) !== false,
                    "Header '{$name}' does not contain '{$expected}'. Got: {$header}"
                );
                return;
            }
        }
        $this->fail("Header '{$name}' not found.");
    }
}
