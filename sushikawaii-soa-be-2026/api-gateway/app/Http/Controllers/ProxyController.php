<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Chuyển tiếp request sang service tương ứng và trả nguyên kết quả về client.
 */
class ProxyController extends Controller
{
    public function __invoke(Request $request, string $service)
    {
        $baseUrl = config("gateway.routes.{$service}");

        if (! $baseUrl) {
            return response()->json(['message' => 'Không tìm thấy API.'], 404);
        }

        $url = $baseUrl.'/'.$request->path(); // giữ nguyên đường dẫn /api/...

        // array_filter: bỏ header rỗng (vd route public không có X-User-Id)
        $http = Http::withHeaders(array_filter([
            'Accept' => 'application/json',
            'Authorization' => $request->header('Authorization'),
            'X-User-Id' => $request->header('X-User-Id'),
            'X-User-Role' => $request->header('X-User-Role'),
        ]))->withQueryParameters($request->query());

        // Có file upload (vd ảnh món ăn) → gửi dạng multipart
        foreach ($request->allFiles() as $field => $file) {
            $http->attach($field, file_get_contents($file->getRealPath()), $file->getClientOriginalName());
        }

        try {
            if ($request->allFiles()) {
                $response = $http->send($request->method(), $url, ['multipart' => $this->toMultipart($request->post())]);
            } elseif ($request->isMethod('GET')) {
                $response = $http->send('GET', $url);
            } else {
                $response = $http->send($request->method(), $url, ['json' => $request->post()]);
            }
        } catch (ConnectionException) {
            return response()->json(['message' => "Service {$service} đang không hoạt động."], 503);
        }

        return response($response->body(), $response->status())
            ->header('Content-Type', $response->header('Content-Type') ?: 'application/json');
    }

    private function toMultipart(array $fields): array
    {
        return collect($fields)
            ->map(fn ($value, $name) => ['name' => $name, 'contents' => (string) $value])
            ->values()
            ->all();
    }
}
