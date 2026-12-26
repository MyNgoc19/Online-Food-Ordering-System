<?php

namespace App\Services;

use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Repositories\Interfaces\IPaymentRepository;
use App\Repositories\Interfaces\IRefundRequestRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentService
{
    public function __construct(
        private IPaymentRepository $paymentRepository,
        private IRefundRequestRepository $refundRequestRepository,
        private VnpayService $vnpayService
    ) {}

    public function createPayment(
        array $data,
        string $ipAddress
    ): Payment {
        $existingPayment = $this->paymentRepository
            ->findByIdempotencyKey($data['idempotency_key']);

        if ($existingPayment) {
            $payment = $this->validateDuplicate($existingPayment, $data);

            return $this->ensurePaymentUrl($payment, $ipAddress);
        }

        try {
            $payment = DB::transaction(function () use ($data) {
                return $this->paymentRepository->create([
                    'order_id' => $data['order_id'],
                    'order_code' => $data['order_code'],
                    'customer_id' => $data['customer_id'],

                    'txn_ref' => (string) Str::uuid(),
                    'idempotency_key' => $data['idempotency_key'],

                    'amount' => $data['amount'],
                    'currency' => 'VND',
                    'provider' => 'VNPAY',

                    'status' => Payment::STATUS_PENDING,

                    'metadata' => $data['metadata'] ?? null,
                ]);
            });

            return $this->ensurePaymentUrl($payment, $ipAddress);

        } catch (QueryException $exception) {
            // Handle concurrent requests using the same idempotency key.
            $existingPayment = $this->paymentRepository
                ->findByIdempotencyKey($data['idempotency_key']);

            if ($existingPayment) {
                $payment = $this->validateDuplicate(
                    $existingPayment,
                    $data
                );

                return $this->ensurePaymentUrl($payment, $ipAddress);
            }

            throw $exception;
        }
    }

    private function ensurePaymentUrl(
        Payment $payment,
        string $ipAddress
    ): Payment {
        if ($payment->payment_url !== null) {
            return $payment;
        }

        if (! $payment->isPending()) {
            return $payment;
        }

        $url = $this->vnpayService->createPaymentUrl([
            'txn_ref' => $payment->txn_ref,
            'order_code' => $payment->order_code,
            'amount' => (string) $payment->amount,
        ], $ipAddress);

        return $this->paymentRepository->update($payment, [
            'payment_url' => $url,
        ]);
    }

    private function validateDuplicate(
        Payment $payment,
        array $data
    ): Payment {
        $sameAmount = number_format(
            (float) $payment->amount,
            2,
            '.',
            ''
        ) === number_format(
            (float) $data['amount'],
            2,
            '.',
            ''
        );

        $sameRequest =
            $payment->order_id === $data['order_id']
            && $payment->order_code === $data['order_code']
            && $payment->customer_id === $data['customer_id']
            && $sameAmount
            && $payment->provider === 'VNPAY';

        if (! $sameRequest) {
            throw new ConflictHttpException(
                'Idempotency key has already been used with different payment data.'
            );
        }

        return $payment;
    }

    public function getPaymentById(string $id): ?Payment
    {
        return $this->paymentRepository->findById($id);
    }

    public function getCustomerPayment(string $customerId, string $paymentId): ?Payment
    {
        return $this->paymentRepository->findByIdForCustomer(
            $paymentId,
            $customerId
        );
    }

    public function getPaymentsByOrderId(string $orderId)
    {
        return $this->paymentRepository->getByOrderId($orderId);
    }

    public function getCustomerPaymentsForOrder(
        string $customerId,
        string $orderId
    ): Collection {
        return $this->paymentRepository->getByOrderIdForCustomer(
            $orderId,
            $customerId
        );
    }

    public function requestFullRefund(array $data): RefundRequest
    {
        [$refundRequest, $shouldExecute] = DB::transaction(function () use ($data): array {
            $existingRefund = $this->refundRequestRepository
                ->findByIdempotencyKeyForUpdate($data['idempotency_key']);

            if ($existingRefund) {
                return [$this->validateDuplicateRefund($existingRefund, $data), false];
            }

            $payment = $this->paymentRepository
                ->findLatestByOrderIdForUpdate($data['order_id']);

            if (! $payment) {
                throw new NotFoundHttpException('No payment exists for this order.');
            }

            $existingRefund = $this->refundRequestRepository
                ->findByIdempotencyKeyForUpdate($data['idempotency_key']);

            if ($existingRefund) {
                return [$this->validateDuplicateRefund($existingRefund, $data), false];
            }

            if (! $payment->isPaid()) {
                throw new ConflictHttpException(
                    'Only a PAID transaction can be refunded.'
                );
            }

            $refundStatus = $this->vnpayService->supportsRefunds()
                ? RefundStatus::Processing
                : RefundStatus::Unsupported;

            $refundRequest = $this->refundRequestRepository->create([
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'refund_ref' => (string) Str::uuid(),
                'idempotency_key' => $data['idempotency_key'],
                'amount' => $payment->amount,
                'reason' => $data['reason'],
                'status' => $refundStatus,
                'requested_at' => now(),
                'processed_at' => $refundStatus === RefundStatus::Unsupported
                    ? now()
                    : null,
            ]);

            if ($refundStatus === RefundStatus::Processing) {
                $this->paymentRepository->update($payment, [
                    'status' => Payment::STATUS_REFUND_PENDING,
                ]);
            }

            return [$refundRequest, true];
        });

        if (! $shouldExecute || $refundRequest->status !== RefundStatus::Processing) {
            return $refundRequest->load('payment');
        }

        try {
            $providerResult = $this->vnpayService->requestFullRefund(
                $refundRequest->payment,
                $refundRequest
            );
        } catch (ConnectionException) {
            $providerResult = [
                'status' => RefundStatus::ManualReview,
                'response_code' => 'CONNECTION_TIMEOUT',
                'response' => null,
            ];
        }

        return $this->completeRefund($refundRequest, $providerResult);
    }

    private function validateDuplicateRefund(
        RefundRequest $refundRequest,
        array $data
    ): RefundRequest {
        if (
            $refundRequest->order_id !== $data['order_id']
            || $refundRequest->reason !== $data['reason']
        ) {
            throw new ConflictHttpException(
                'Idempotency key has already been used with different refund data.'
            );
        }

        return $refundRequest->load('payment');
    }

    private function completeRefund(
        RefundRequest $refundRequest,
        array $providerResult
    ): RefundRequest {
        return DB::transaction(function () use ($refundRequest, $providerResult): RefundRequest {
            $lockedRefund = RefundRequest::query()
                ->whereKey($refundRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            $payment = Payment::query()
                ->whereKey($lockedRefund->payment_id)
                ->lockForUpdate()
                ->firstOrFail();
            $refundStatus = $providerResult['status'];
            $response = $providerResult['response'];

            if ($refundStatus === RefundStatus::Succeeded) {
                $remainingAmount = bcsub(
                    (string) $payment->amount,
                    (string) $payment->refunded_amount,
                    2
                );

                if (bccomp((string) $lockedRefund->amount, $remainingAmount, 2) > 0) {
                    $refundStatus = RefundStatus::ManualReview;
                } else {
                    $payment->refunded_amount = bcadd(
                        (string) $payment->refunded_amount,
                        (string) $lockedRefund->amount,
                        2
                    );
                    $payment->status = bccomp(
                        (string) $payment->refunded_amount,
                        (string) $payment->amount,
                        2
                    ) === 0
                        ? Payment::STATUS_REFUNDED
                        : Payment::STATUS_REFUND_PENDING;
                    $payment->save();
                }
            } elseif ($refundStatus === RefundStatus::Failed) {
                $payment->status = Payment::STATUS_REFUND_FAILED;
                $payment->save();
            }

            $safeResponse = $response;
            if (is_array($safeResponse)) {
                unset($safeResponse['vnp_SecureHash'], $safeResponse['vnp_SecureHashType']);
            }

            $this->refundRequestRepository->update($lockedRefund, [
                'status' => $refundStatus,
                'provider_response_code' => $providerResult['response_code'],
                'provider_refund_id' => is_array($safeResponse)
                    ? ($safeResponse['vnp_TransactionNo'] ?? $safeResponse['provider_refund_id'] ?? null)
                    : null,
                'raw_response_json' => $safeResponse,
                'processed_at' => in_array(
                    $refundStatus,
                    [RefundStatus::Succeeded, RefundStatus::Failed, RefundStatus::Unsupported],
                    true
                ) ? now() : null,
            ]);

            return $lockedRefund->refresh()->load('payment');
        });
    }

    public function getRefundByReference(string $refundRef): ?RefundRequest
    {
        return $this->refundRequestRepository
            ->findByReference($refundRef)?->load('payment');
    }

    public function getRefundsByPaymentId(string $paymentId): Collection
    {
        if (! $this->paymentRepository->findById($paymentId)) {
            throw new NotFoundHttpException('Payment not found.');
        }

        return $this->refundRequestRepository->getByPaymentId($paymentId);
    }

    /**
     * Process VNPAY IPN callback.
     */
    public function processVnpayIpn(array $callback): array
    {
        // 1. Verify callback signature before processing.
        if (! $this->vnpayService->verifySignature($callback)) {
            return [
                'RspCode' => '97',
                'Message' => 'Invalid signature',
            ];
        }

        // 2. Validate required callback fields.
        $txnRef = $callback['vnp_TxnRef'] ?? null;
        $vnpAmount = $callback['vnp_Amount'] ?? null;
        $responseCode = $callback['vnp_ResponseCode'] ?? null;
        $transactionStatus = $callback['vnp_TransactionStatus'] ?? null;
        $orderInfo = $callback['vnp_OrderInfo'] ?? null;

        if (
            ! $txnRef ||
            ! $vnpAmount ||
            ! $responseCode ||
            ! $transactionStatus
        ) {
            return [
                'RspCode' => '99',
                'Message' => 'Missing callback information',
            ];
        }

        $result = DB::transaction(function () use (
            $callback,
            $txnRef,
            $vnpAmount,
            $responseCode,
            $transactionStatus,
            $orderInfo
        ) {
            // 3. Lock payment row to prevent concurrent processing.
            $payment = $this->paymentRepository
                ->findByTxnRefForUpdate($txnRef);

            if (! $payment) {
                return [
                    'RspCode' => '01',
                    'Message' => 'Order not found',
                ];
            }

            // 4. Verify amount against stored payment.
            $expectedAmount = $this->vnpayService
                ->toVnpayAmountForComparison(
                    (string) $payment->amount
                );

            if (
                ! ctype_digit((string) $vnpAmount) ||
                (string) $vnpAmount !== $expectedAmount
            ) {
                return [
                    'RspCode' => '04',
                    'Message' => 'Invalid amount',
                ];
            }

            // 5. Verify order information.
            $expectedOrderInfo = 'Thanh toan don hang '
                .$payment->order_code;

            if ($orderInfo !== $expectedOrderInfo) {
                return [
                    'RspCode' => '01',
                    'Message' => 'Invalid order information',
                ];
            }

            // 6. Verify merchant and transaction reference.
            if (
                ($callback['vnp_TmnCode'] ?? null)
                !== config('services.vnpay.tmn_code')
            ) {
                return [
                    'RspCode' => '97',
                    'Message' => 'Invalid merchant',
                ];
            }

            if (
                ($callback['vnp_CurrCode'] ?? 'VND') !== 'VND'
            ) {
                return [
                    'RspCode' => '04',
                    'Message' => 'Invalid currency',
                ];
            }

            // 7. Idempotency: do not process a final payment twice.
            if (! $payment->isPending()) {
                $result = [
                    'RspCode' => '02',
                    'Message' => 'Payment already processed',
                ];

                if (in_array($payment->status, [
                    Payment::STATUS_PAID,
                    Payment::STATUS_FAILED,
                ], true)) {
                    $result['order_notification'] = [
                        'order_id' => $payment->order_id,
                        'payment_status' => $payment->status,
                        'amount' => (string) $payment->amount,
                    ];
                }

                return $result;
            }

            // 8. Update payment status.
            $isSuccess =
                $responseCode === '00'
                && $transactionStatus === '00';

            $this->paymentRepository->update($payment, [
                'status' => $isSuccess
                    ? Payment::STATUS_PAID
                    : Payment::STATUS_FAILED,

                'vnp_transaction_no' => $callback['vnp_TransactionNo'] ?? null,

                'response_code' => $responseCode,

                'raw_callback_json' => $callback,

                'paid_at' => $isSuccess
                    ? now()
                    : null,
            ]);

            // 9. Payment is stored. Order notification is handled
            // separately after the transaction is committed.

            $result = [
                'RspCode' => '00',
                'Message' => 'Confirm Success',
            ];

            $result['order_notification'] = [
                'order_id' => $payment->order_id,
                'payment_status' => $isSuccess
                    ? Payment::STATUS_PAID
                    : Payment::STATUS_FAILED,
                'amount' => (string) $payment->amount,
            ];

            return $result;
        });

        $orderNotification = $result['order_notification'] ?? null;
        unset($result['order_notification']);

        if (is_array($orderNotification) && ! $this->notifyOrderService($orderNotification)) {
            return [
                'RspCode' => '99',
                'Message' => 'Payment saved; order notification will be retried.',
            ];
        }

        return $result;
    }

    /**
     * @param  array{order_id: string, payment_status: string, amount: string}  $data
     */
    private function notifyOrderService(array $data): bool
    {
        $orderServiceUrl = config('services.order.url');
        $internalToken = config('services.internal.token');

        if (
            ! is_string($orderServiceUrl)
            || trim($orderServiceUrl) === ''
            || ! is_string($internalToken)
            || $internalToken === ''
        ) {
            Log::error('Payment result could not be delivered to Order Service because configuration is missing.');

            return false;
        }

        try {
            $response = Http::timeout(10)
                ->withToken($internalToken)
                ->acceptJson()
                ->asJson()
                ->post(
                    rtrim($orderServiceUrl, '/').'/api/internal/orders/payment-result',
                    $data
                );
        } catch (ConnectionException $exception) {
            Log::error('Payment result notification to Order Service failed.', [
                'order_id' => $data['order_id'],
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::error('Order Service rejected a verified payment result.', [
                'order_id' => $data['order_id'],
                'http_status' => $response->status(),
            ]);

            return false;
        }

        return true;
    }
}
