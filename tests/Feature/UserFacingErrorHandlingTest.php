<?php

namespace Tests\Feature;

use App\Exceptions\Handler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class UserFacingErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unexpected_json_error_does_not_expose_technical_details(): void
    {
        $request = Request::create('/staff/pos/process-sale', 'POST', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $response = app(Handler::class)->render(
            $request,
            new RuntimeException('A valid idempotency key is required. SQLSTATE[23000] duplicate entry.')
        );

        $this->assertSame(500, $response->getStatusCode());
        $this->assertJsonStringEqualsJsonString(
            json_encode(['message' => 'We could not complete that request. Please try again.']),
            $response->getContent()
        );
        $this->assertStringNotContainsString('idempotency key', strtolower($response->getContent()));
        $this->assertStringNotContainsString('sqlstate', strtolower($response->getContent()));
    }

    public function test_unexpected_admin_error_uses_the_friendly_error_page(): void
    {
        $request = Request::create('/admin/inventory', 'GET');

        $response = app(Handler::class)->render(
            $request,
            new RuntimeException('SQLSTATE[42S02]: Base table or view not found')
        );

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('We Could Not Complete That Action', $response->getContent());
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }
}
