<?php

namespace Tests\Feature;

use App\Exceptions\ExceptionHandler;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ApiExceptionHandlerTest extends TestCase
{
    public function test_api_exceptions_use_the_standard_error_response(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $response
            ->assertNotFound()
            ->assertJson([
                'success' => false,
                'data' => null,
            ])
            ->assertJsonStructure(['message']);
    }

    public function test_validation_exceptions_include_field_errors(): void
    {
        $exception = ValidationException::withMessages([
            'order_id' => ['The order id field is required.'],
        ]);
        $response = app(ExceptionHandler::class)->render($exception);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([
            'success' => false,
            'message' => 'The given data was invalid.',
            'data' => null,
            'errors' => [
                'order_id' => ['The order id field is required.'],
            ],
        ], $response->getData(true));
    }
}
