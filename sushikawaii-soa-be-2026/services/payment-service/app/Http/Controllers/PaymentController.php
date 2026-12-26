<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatePaymentRequest;
use App\Http\Requests\CreateRefundRequest;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService
    ) {}

    public function store(CreatePaymentRequest $request): JsonResponse
    {
        $payment = $this->paymentService->createPayment(
            $request->validated(),
            $request->ip() ?? '127.0.0.1'
        );
        $paymentData = [
            'id' => $payment->id,
            'order_id' => $payment->order_id,
            'order_code' => $payment->order_code,
            'txn_ref' => $payment->txn_ref,
            'amount' => $payment->amount,
            'provider' => $payment->provider,
            'status' => $payment->status,
            'payment_url' => $payment->payment_url,
            'created_at' => $payment->created_at,
        ];

        return $this->successResponse(
            'Payment created successfully.',
            $paymentData,
            $payment->wasRecentlyCreated ? 201 : 200
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $payment = $this->paymentService->getCustomerPayment(
            (string) $request->user()->id,
            $id
        );
        abort_if(! $payment, 404, 'Payment not found.');

        return $this->successResponse('Payment retrieved successfully.', $payment);
    }

    public function history(Request $request, string $orderId): JsonResponse
    {
        $payments = $this->paymentService->getCustomerPaymentsForOrder(
            (string) $request->user()->id,
            $orderId
        );

        return $this->successResponse('Payment history retrieved successfully.', $payments);
    }

    public function requestRefund(CreateRefundRequest $request): JsonResponse
    {
        $refundRequest = $this->paymentService->requestFullRefund(
            $request->validated()
        );
        $refundData = [
            'id' => $refundRequest->id,
            'refund_ref' => $refundRequest->refund_ref,
            'order_id' => $refundRequest->order_id,
            'payment_id' => $refundRequest->payment_id,
            'amount' => $refundRequest->amount,
            'status' => $refundRequest->status->value,
            'provider_response_code' => $refundRequest->provider_response_code,
            'requested_at' => $refundRequest->requested_at,
            'processed_at' => $refundRequest->processed_at,
        ];

        return $this->successResponse(
            'Refund request processed.',
            $refundData,
            $refundRequest->wasRecentlyCreated ? 201 : 200
        );
    }

    public function showRefund(string $refundRef): JsonResponse
    {
        $refundRequest = $this->paymentService->getRefundByReference($refundRef);
        abort_if(! $refundRequest, 404, 'Refund request not found.');
        $refundData = [
            'refund_ref' => $refundRequest->refund_ref,
            'order_id' => $refundRequest->order_id,
            'payment_id' => $refundRequest->payment_id,
            'amount' => $refundRequest->amount,
            'status' => $refundRequest->status->value,
            'provider_response_code' => $refundRequest->provider_response_code,
            'requested_at' => $refundRequest->requested_at,
            'processed_at' => $refundRequest->processed_at,
        ];

        return $this->successResponse('Refund status retrieved successfully.', $refundData);
    }

    public function refunds(string $paymentId): JsonResponse
    {
        $refunds = $this->paymentService->getRefundsByPaymentId($paymentId);
        $refundData = $refunds->map(function ($refundRequest): array {
            $refund = [
                'refund_ref' => $refundRequest->refund_ref,
                'order_id' => $refundRequest->order_id,
                'payment_id' => $refundRequest->payment_id,
                'amount' => $refundRequest->amount,
                'status' => $refundRequest->status->value,
                'provider_response_code' => $refundRequest->provider_response_code,
                'requested_at' => $refundRequest->requested_at,
                'processed_at' => $refundRequest->processed_at,
            ];

            return $refund;
        });

        return $this->successResponse('Refund history retrieved successfully.', $refundData);
    }
}
