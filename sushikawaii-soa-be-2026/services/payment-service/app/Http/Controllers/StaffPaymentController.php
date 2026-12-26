<?php

namespace App\Http\Controllers;

use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\RefundRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * /api/payments/manage/... – quản lý / admin xem giao dịch VNPAY và hoàn tiền.
 */
class StaffPaymentController extends Controller
{
    // GET /api/payments/manage?status=PAID&q=SK-&from=2026-12-01&to=2026-12-31
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $payments = Payment::query()
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', strtoupper($s)))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->whereLike('order_code', "%{$s}%")
                ->orWhereRaw('CAST(txn_ref AS TEXT) LIKE ?', ["%{$s}%"]) // txn_ref là uuid → đổi sang chữ mới LIKE được
                ->orWhereLike('vnp_transaction_no', "%{$s}%")))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->latest()
            ->paginate($f['per_page'] ?? 20);

        return $this->successResponse('Payments retrieved successfully.', $payments);
    }

    // GET /api/payments/manage/stats?from&to – tổng tiền thu, số giao dịch theo trạng thái, hoàn tiền
    public function stats(Request $request): JsonResponse
    {
        $f = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $start = Carbon::parse($f['from'] ?? now()->subDays(6))->startOfDay();
        $end = Carbon::parse($f['to'] ?? now())->endOfDay();

        $payments = Payment::query()->whereBetween('created_at', [$start, $end]);
        $byStatus = (clone $payments)->groupBy('status')->selectRaw('status, COUNT(*) AS total, SUM(amount) AS amount')->get()
            ->mapWithKeys(fn ($r) => [$r->status => ['count' => (int) $r->total, 'amount' => (float) $r->amount]]);

        $refunds = RefundRequest::query()->whereBetween('created_at', [$start, $end]);
        $refundByStatus = (clone $refunds)->groupBy('status')->selectRaw('status, COUNT(*) AS total, SUM(amount) AS amount')->get()
            ->mapWithKeys(fn ($r) => [(is_object($r->status) ? $r->status->value : $r->status) => ['count' => (int) $r->total, 'amount' => (float) $r->amount]]);

        $collected = (float) Payment::query()->whereBetween('paid_at', [$start, $end])->sum('amount');
        $refunded = (float) ($refundByStatus[RefundStatus::Succeeded->value]['amount'] ?? 0);
        $total = array_sum(array_column($byStatus->all(), 'count'));
        $paid = $byStatus[Payment::STATUS_PAID]['count'] ?? 0;

        return $this->successResponse('Payment statistics retrieved successfully.', [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'collected' => $collected,            // tiền đã thu qua VNPAY
            'refunded' => $refunded,              // đã hoàn thành công
            'net' => $collected - $refunded,
            'transactions' => $total,
            'success_rate' => $total ? round($paid / $total * 100, 1) : 0, // %
            'by_status' => $byStatus,
            'refunds' => $refundByStatus,
            // Hoàn tiền cần người xử lý tay (sandbox không hỗ trợ / lỗi)
            'refunds_need_action' => RefundRequest::query()
                ->whereIn('status', [RefundStatus::Failed->value, RefundStatus::ManualReview->value, RefundStatus::Unsupported->value])->count(),
        ]);
    }
}
