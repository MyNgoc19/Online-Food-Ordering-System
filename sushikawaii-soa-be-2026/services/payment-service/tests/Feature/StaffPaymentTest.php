<?php

namespace Tests\Feature;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.auth.url' => 'http://auth']);
        // Token "<role>-token" → đăng nhập với vai trò đó
        Http::fake(['auth/internal/verify' => fn (Request $r) => Http::response(['data' => [
            'id' => (string) Str::uuid(),
            'role' => explode('-', str_replace('Bearer ', '', $r->header('Authorization')[0]))[0],
        ]])]);
    }

    private function payment(string $status, int $amount): Payment
    {
        return Payment::create([
            'order_id' => (string) Str::uuid(), 'order_code' => 'SK-'.Str::random(6), 'customer_id' => (string) Str::uuid(),
            'txn_ref' => (string) Str::uuid(), 'idempotency_key' => Str::random(12), 'amount' => $amount, 'currency' => 'VND',
            'provider' => 'VNPAY', 'status' => $status, 'paid_at' => $status === Payment::STATUS_PAID ? now() : null,
        ]);
    }

    public function test_manager_lists_and_sees_stats(): void
    {
        $this->payment(Payment::STATUS_PAID, 230000);
        $this->payment(Payment::STATUS_FAILED, 90000);

        $this->withToken('manager-token')->getJson('/api/payments/manage?status=PAID&q=SK')
            ->assertOk()->assertJsonPath('data.total', 1);

        $this->withToken('manager-token')->getJson('/api/payments/manage/stats')
            ->assertOk()
            ->assertJsonPath('data.collected', 230000)
            ->assertJsonPath('data.transactions', 2)
            ->assertJsonPath('data.success_rate', 50);
    }

    public function test_customer_cannot_see_all_payments(): void
    {
        $this->withToken('customer-token')->getJson('/api/payments/manage')->assertForbidden();
    }
}
