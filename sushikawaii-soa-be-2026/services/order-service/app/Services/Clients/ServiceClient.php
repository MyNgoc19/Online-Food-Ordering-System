<?php

namespace App\Services\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * GỌI SERVICE KHÁC (dùng chung cho OrderService và OrderSagaOrchestrator – trước đây nằm trong OrderService).
 *  - Kèm Bearer SERVICE_INTERNAL_TOKEN và Idempotency-Key (nếu có)
 *  - Service kia trả 4xx (vd 409 hết suất) → \DomainException với ĐÚNG câu thông báo của service đó
 *  - Không kết nối được / 5xx           → 503
 */
class ServiceClient
{
    public function post(string $service, string $endpoint, array $payload = [], int $timeout = 10, ?string $idempotencyKey = null): array
    {
        return $this->send('POST', $service, $endpoint, $payload, $timeout, $idempotencyKey);
    }

    public function get(string $service, string $endpoint, array $query = [], int $timeout = 10): array
    {
        return $this->send('GET', $service, $endpoint, $query, $timeout);
    }

    private function send(string $method, string $service, string $endpoint, array $payload, int $timeout, ?string $idempotencyKey = null): array
    {
        $baseUrl = config("services.{$service}.url");
        $token = config('services.internal.token');

        if (! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new RuntimeException(ucfirst($service).' Service URL is not configured.');
        }

        $request = Http::timeout($timeout)->acceptJson()->asJson()
            ->withHeaders(array_filter([
                'Authorization' => $token ? "Bearer {$token}" : null,
                'Idempotency-Key' => $idempotencyKey,
            ]));

        $url = rtrim($baseUrl, '/').$endpoint;

        try {
            $response = $method === 'GET' ? $request->get($url, $payload) : $request->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new ServiceUnavailableHttpException(null, 'Unable to connect to '.ucfirst($service).' Service.', $e);
        }

        if ($response->clientError()) {
            // Giữ nguyên lý do service kia đưa ra (vd "Không đặt được: Ebi Sushi (không đủ suất)")
            throw new \DomainException($response->json('message') ?? $response->json('msg') ?? ucfirst($service)." Service rejected the request ({$response->status()}).");
        }

        if ($response->serverError()) {
            throw new ServiceUnavailableHttpException(null, ucfirst($service)." Service error ({$response->status()}).");
        }

        $result = $response->json();
        if (! is_array($result)) {
            throw new RuntimeException(ucfirst($service).' Service returned an invalid response.');
        }

        return $result;
    }
}
