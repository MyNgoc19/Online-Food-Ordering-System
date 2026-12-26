<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthServiceJwtTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('auth.jwt')->get('/api/jwt-test', function (Request $request) {
            return response()->json([
                'id' => $request->user()->id,
                'role' => $request->user()->role,
            ]);
        });
    }

    public function test_it_sets_the_identity_returned_by_auth_service(): void
    {
        config(['services.auth.url' => 'http://auth-service:8000']);
        Http::fake([
            'http://auth-service:8000/internal/verify' => Http::response([
                'id' => 'a7fd7e54-f10a-4b79-9f38-c631c7d451ed',
                'role' => 'customer',
            ]),
        ]);

        $response = $this->getJson('/api/jwt-test', [
            'Authorization' => 'Bearer test-jwt',
        ]);

        $response
            ->assertOk()
            ->assertExactJson([
                'id' => 'a7fd7e54-f10a-4b79-9f38-c631c7d451ed',
                'role' => 'customer',
            ]);

        Http::assertSent(fn ($request): bool =>
            $request->url() === 'http://auth-service:8000/internal/verify'
            && $request->hasHeader('Authorization', 'Bearer test-jwt')
        );
    }

    public function test_it_rejects_a_token_auth_service_does_not_accept(): void
    {
        config(['services.auth.url' => 'http://auth-service:8000']);
        Http::fake([
            'http://auth-service:8000/internal/verify' => Http::response([], 401),
        ]);

        $this->getJson('/api/jwt-test', [
            'Authorization' => 'Bearer invalid-jwt',
        ])->assertUnauthorized();
    }
}
