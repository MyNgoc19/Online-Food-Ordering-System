<?php

namespace App\Http\Controllers;

use App\Http\Controllers;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use App\Models\Payment;
use Illuminate\Http\Request;

class VnpayController extends Controller
{
    public function __construct(
        private PaymentService $paymentService
    ) {
    }

    public function handle(Request $request): JsonResponse
    {
        $callback = $request->all();

        $result = $this->paymentService
            ->processVnpayIpn($callback);

        return response()->json($result);
    }

    /**
     * Return URL is only for displaying payment result.
     * It must never update payment status.
     */
    /**
     * GET /api/payments/vnpay/return?vnp_... – trang FE /payment/vnpay-return gọi lại với nguyên query VNPAY gửi về.
     * Kiểm tra chữ ký rồi xử lý GIỐNG IPN (idempotent: IPN tới trước / sau đều không xử lý 2 lần).
     * Nhờ vậy chạy trên máy (VNPAY không gọi được IPN vào localhost) đơn vẫn được xác nhận.
     */
    public function paymentReturn(Request $request): JsonResponse
    {
        $result = $this->paymentService->processVnpayIpn($request->query());
        $payment = Payment::query()->where('txn_ref', $request->query('vnp_TxnRef'))->first();

        return response()->json([
            'success' => in_array($result['RspCode'] ?? null, ['00', '02'], true), // 02 = đã xử lý trước đó
            'message' => $result['Message'] ?? '',
            'data' => $payment ? [
                'order_id' => $payment->order_id,
                'order_code' => $payment->order_code,
                'amount' => $payment->amount,
                'status' => $payment->status,
                'response_code' => $request->query('vnp_ResponseCode'),
            ] : null,
        ]);
    }
}
