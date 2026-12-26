<?php

namespace App\Services;

use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\RefundRequest;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class VnpayService
{
    public function createPaymentUrl(
        array $payment,
        string $ipAddress
    ): string {
        $config = config('services.vnpay');

        foreach (['tmn_code', 'hash_secret', 'url', 'return_url'] as $key) {
            if (empty($config[$key])) {
                throw new InvalidArgumentException(
                    "Missing VNPAY configuration: {$key}"
                );
            }
        }

        $now = Carbon::now('Asia/Ho_Chi_Minh');

        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $config['tmn_code'],
            'vnp_Amount' => $this->toVnpayAmount(
                (string) $payment['amount']
            ),
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_CurrCode' => 'VND',
            'vnp_IpAddr' => $ipAddress,
            'vnp_Locale' => 'vn',
            'vnp_OrderInfo' => 'Thanh toan don hang '
                . $payment['order_code'],
            'vnp_OrderType' => 'other',
            'vnp_ReturnUrl' => $config['return_url'],
            'vnp_TxnRef' => $payment['txn_ref'],
            'vnp_ExpireDate' => $now
                ->copy()
                ->addMinutes($config['expire_minutes'] ?? 15)
                ->format('YmdHis'),
        ];

        $hashData = $this->buildHashData($params);

        $secureHash = hash_hmac(
            'sha512',
            $hashData,
            $config['hash_secret']
        );

        return $config['url']
            . '?'
            . $hashData
            . '&vnp_SecureHash='
            . $secureHash;
    }

    public function verifySignature(array $data): bool
    {
        $secret = config('services.vnpay.hash_secret');

        $receivedHash = $data['vnp_SecureHash'] ?? '';

        if (!$secret || !$receivedHash) {
            return false;
        }

        $params = [];

        foreach ($data as $key => $value) {
            if (
                str_starts_with($key, 'vnp_')
                && !is_array($value)
            ) {
                $params[$key] = (string) $value;
            }
        }

        unset(
            $params['vnp_SecureHash'],
            $params['vnp_SecureHashType']
        );

        $calculatedHash = hash_hmac(
            'sha512',
            $this->buildHashData($params),
            $secret
        );

        return hash_equals(
            strtolower($calculatedHash),
            strtolower($receivedHash)
        );
    }

    /**
     * Chuỗi để ký cho URL thanh toán + kiểm tra chữ ký trả về (dùng chung 1 hàm cho chắc khớp nhau).
     * VNPAY ký theo urlencode của PHP: sắp xếp key A→Z, dấu cách = "+" (RFC1738), KHÔNG phải "%20" (RFC3986).
     */
    private function buildHashData(array $params): string
    {
        ksort($params);

        return http_build_query($params, '', '&', PHP_QUERY_RFC1738);
    }

    /**
     * Convert VND decimal amount to VNPAY amount.
     * Example: 250000.00 => 25000000
     */
    private function toVnpayAmount(string $amount): string
    {
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException('Invalid amount.');
        }

        [$whole, $decimal] = array_pad(
            explode('.', $amount, 2),
            2,
            '00'
        );

        return ltrim($whole . str_pad($decimal, 2, '0'), '0') ?: '0';
    }

    /**
     * Convert stored amount to VNPAY integer amount without float.
     */
    public function toVnpayAmountForComparison(string $amount): string
    {
        return $this->toVnpayAmount($amount);
    }

    public function supportsRefunds(): bool
    {
        $refundUrl = config('services.vnpay.refund_url');
        $merchantCode = config('services.vnpay.tmn_code');
        $hashSecret = config('services.vnpay.hash_secret');

        return is_string($refundUrl)
            && trim($refundUrl) !== ''
            && is_string($merchantCode)
            && $merchantCode !== ''
            && is_string($hashSecret)
            && $hashSecret !== '';
    }

    /**
     * @return array{status: RefundStatus, response_code: ?string, response: ?array}
     *
     * @throws ConnectionException
     */
    public function requestFullRefund(
        Payment $payment,
        RefundRequest $refundRequest
    ): array {
        if (!$this->supportsRefunds()) {
            return [
                'status' => RefundStatus::Unsupported,
                'response_code' => null,
                'response' => null,
            ];
        }

        if (!$payment->vnp_transaction_no || !$payment->paid_at) {
            return [
                'status' => RefundStatus::ManualReview,
                'response_code' => null,
                'response' => null,
            ];
        }

        $params = [
            'vnp_RequestId' => $refundRequest->refund_ref,
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'refund',
            'vnp_TmnCode' => config('services.vnpay.tmn_code'),
            'vnp_TransactionType' => '02',
            'vnp_TxnRef' => $payment->txn_ref,
            'vnp_Amount' => $this->toVnpayAmount((string) $refundRequest->amount),
            'vnp_OrderInfo' => 'Hoan tien don hang '.$payment->order_code,
            'vnp_TransactionNo' => $payment->vnp_transaction_no,
            'vnp_TransactionDate' => $payment->paid_at->timezone('Asia/Ho_Chi_Minh')->format('YmdHis'),
            'vnp_CreateBy' => config('services.vnpay.refund_create_by'),
            'vnp_CreateDate' => now('Asia/Ho_Chi_Minh')->format('YmdHis'),
            'vnp_IpAddr' => '127.0.0.1',
        ];

        // API hoàn tiền KHÔNG ký kiểu query string: nối giá trị bằng "|" theo đúng thứ tự VNPAY quy định
        $hashData = implode('|', [
            $params['vnp_RequestId'], $params['vnp_Version'], $params['vnp_Command'], $params['vnp_TmnCode'],
            $params['vnp_TransactionType'], $params['vnp_TxnRef'], $params['vnp_Amount'], $params['vnp_TransactionNo'],
            $params['vnp_TransactionDate'], $params['vnp_CreateBy'], $params['vnp_CreateDate'], $params['vnp_IpAddr'],
            $params['vnp_OrderInfo'],
        ]);

        $params['vnp_SecureHash'] = hash_hmac(
            'sha512',
            $hashData,
            config('services.vnpay.hash_secret')
        );

        $response = Http::asJson()
            ->acceptJson()
            ->timeout(15)
            ->post(config('services.vnpay.refund_url'), $params);

        $responseData = $response->json();
        if (!$response->successful() || !is_array($responseData)) {
            return [
                'status' => RefundStatus::ManualReview,
                'response_code' => 'HTTP_'.$response->status(),
                'response' => is_array($responseData) ? $responseData : null,
            ];
        }

        $responseCode = $responseData['vnp_ResponseCode']
            ?? $responseData['RspCode']
            ?? null;

        if (!is_string($responseCode) || $responseCode === '') {
            return [
                'status' => RefundStatus::ManualReview,
                'response_code' => null,
                'response' => $responseData,
            ];
        }

        $status = match ($responseCode) {
            '00' => RefundStatus::Succeeded,
            '08' => RefundStatus::Processing,
            default => RefundStatus::Failed,
        };

        return [
            'status' => $status,
            'response_code' => $responseCode,
            'response' => $responseData,
        ];
    }
}