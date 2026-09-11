<?php

declare(strict_types=1);

namespace gestalt\tests\core\response;

use gestalt\ResponseType;
use PHPUnit\Framework\TestCase;

/**
 * ResponseType-Tests.
 *
 * Testet alle Enum-Werte, statusCode(), isError() und labels().
 */
class ResponseTypeTest extends TestCase
{
    // ========================
    // Value mapping
    // ========================

    public function testSuccessValue(): void
    {
        $this->assertSame('success', ResponseType::SUCCESS->value);
    }

    public function testErrorValue(): void
    {
        $this->assertSame('error', ResponseType::ERROR->value);
    }

    public function testFromValue(): void
    {
        $this->assertSame(ResponseType::SUCCESS, ResponseType::from('success'));
        $this->assertSame(ResponseType::ERROR, ResponseType::from('error'));
        $this->assertSame(ResponseType::CREATED, ResponseType::from('created'));
        $this->assertSame(ResponseType::DELETED, ResponseType::from('deleted'));
        $this->assertSame(ResponseType::VALIDATION_ERROR, ResponseType::from('validation_error'));
        $this->assertSame(ResponseType::UNAUTHORIZED, ResponseType::from('unauthorized'));
        $this->assertSame(ResponseType::FORBIDDEN, ResponseType::from('forbidden'));
        $this->assertSame(ResponseType::NOT_FOUND, ResponseType::from('not_found'));
        $this->assertSame(ResponseType::CONFLICT, ResponseType::from('conflict'));
        $this->assertSame(ResponseType::SERVER_ERROR, ResponseType::from('server_error'));
    }

    public function testFromInvalidValueThrows(): void
    {
        $this->expectException(\ValueError::class);
        ResponseType::from('invalid');
    }

    // ========================
    // statusCode()
    // ========================

    public function testSuccessStatusCode(): void
    {
        $this->assertSame(200, ResponseType::SUCCESS->statusCode());
    }

    public function testCreatedStatusCode(): void
    {
        $this->assertSame(201, ResponseType::CREATED->statusCode());
    }

    public function testDeletedStatusCode(): void
    {
        $this->assertSame(204, ResponseType::DELETED->statusCode());
    }

    public function testValidationErrorStatusCode(): void
    {
        $this->assertSame(422, ResponseType::VALIDATION_ERROR->statusCode());
    }

    public function testUnauthorizedStatusCode(): void
    {
        $this->assertSame(401, ResponseType::UNAUTHORIZED->statusCode());
    }

    public function testForbiddenStatusCode(): void
    {
        $this->assertSame(403, ResponseType::FORBIDDEN->statusCode());
    }

    public function testNotFoundStatusCode(): void
    {
        $this->assertSame(404, ResponseType::NOT_FOUND->statusCode());
    }

    public function testConflictStatusCode(): void
    {
        $this->assertSame(409, ResponseType::CONFLICT->statusCode());
    }

    public function testErrorStatusCode(): void
    {
        $this->assertSame(400, ResponseType::ERROR->statusCode());
    }

    public function testServerErrorStatusCode(): void
    {
        $this->assertSame(500, ResponseType::SERVER_ERROR->statusCode());
    }

    // ========================
    // isError()
    // ========================

    public function testSuccessIsNotError(): void
    {
        $this->assertFalse(ResponseType::SUCCESS->isError());
    }

    public function testCreatedIsNotError(): void
    {
        $this->assertFalse(ResponseType::CREATED->isError());
    }

    public function testDeletedIsNotError(): void
    {
        $this->assertFalse(ResponseType::DELETED->isError());
    }

    public function testErrorIsError(): void
    {
        $this->assertTrue(ResponseType::ERROR->isError());
    }

    public function testValidationErrorIsError(): void
    {
        $this->assertTrue(ResponseType::VALIDATION_ERROR->isError());
    }

    public function testUnauthorizedIsError(): void
    {
        $this->assertTrue(ResponseType::UNAUTHORIZED->isError());
    }

    public function testForbiddenIsError(): void
    {
        $this->assertTrue(ResponseType::FORBIDDEN->isError());
    }

    public function testNotFoundIsError(): void
    {
        $this->assertTrue(ResponseType::NOT_FOUND->isError());
    }

    public function testConflictIsError(): void
    {
        $this->assertTrue(ResponseType::CONFLICT->isError());
    }

    public function testServerErrorIsError(): void
    {
        $this->assertTrue(ResponseType::SERVER_ERROR->isError());
    }

    // ========================
    // fromString()
    // ========================

    public function testFromString(): void
    {
        $this->assertSame(ResponseType::SUCCESS, ResponseType::fromString('success'));
        $this->assertSame(ResponseType::ERROR, ResponseType::fromString('error'));
    }

    public function testFromInvalidStringThrows(): void
    {
        $this->expectException(\ValueError::class);
        ResponseType::fromString('invalid');
    }

    // ========================
    // labels()
    // ========================

    public function testLabelsReturnsAllValues(): void
    {
        $labels = ResponseType::labels();
        $this->assertIsArray($labels);
        $this->assertContains('success', $labels);
        $this->assertContains('error', $labels);
        $this->assertContains('created', $labels);
        $this->assertContains('deleted', $labels);
        $this->assertContains('validation_error', $labels);
        $this->assertContains('unauthorized', $labels);
        $this->assertContains('forbidden', $labels);
        $this->assertContains('not_found', $labels);
        $this->assertContains('conflict', $labels);
        $this->assertContains('method_not_allowed', $labels);
        $this->assertContains('server_error', $labels);
        $this->assertCount(11, $labels);
    }
}
