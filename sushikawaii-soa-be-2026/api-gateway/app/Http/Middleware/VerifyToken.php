<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Cửa gác" của gateway:
 * 1. Xóa header X-User-* do client tự gửi (chống giả mạo)
 * 2. Có token → hỏi auth-service token có hợp lệ không
 * 3. Hợp lệ → gắn X-User-Id, X-User-Role để service phía sau biết ai đang gọi
 * 4. Không có token / token sai: route public vẫn cho qua (như khách), route khác trả 401
 */
class VerifyToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->remove('X-User-Id');
        $request->headers->remove('X-User-Role');

        $isPublic = $this->isPublic($request);

        // Không có token: route public cho qua như khách, route riêng tư thì chặn
        if (! $request->bearerToken()) {
            return $isPublic
                ? $next($request)
                : response()->json(['message' => 'Bạn chưa đăng nhập.'], 401);
        }

        try {
            $response = Http::withToken($request->bearerToken())
                ->acceptJson()
                ->get(config('gateway.verify_url'));
        } catch (ConnectionException) {
            // auth-service tắt: route public (xem thực đơn...) vẫn cho đi tiếp như KHÁCH,
            // không để 1 service sập kéo sập cả trang chủ; route cần đăng nhập thì báo 503
            return $isPublic
                ? $next($request)
                : response()->json(['message' => 'Auth service đang không hoạt động.'], 503);
        }

        if ($response->failed()) {
            // Route public + token sai/hết hạn → vẫn cho đi tiếp như khách
            // (vd: xem menu, hoặc refresh token đã hết hạn)
            if ($isPublic) {
                return $next($request);
            }

            // 401: token sai/hết hạn, 403: tài khoản bị khóa
            return response()->json($response->json(), $response->status());
        }

        // Token hợp lệ → gắn thông tin user (kể cả ở route public, vd manager xem lịch sử giá)
        // auth-service trả { code, success, data: { id, role }, msg, time }
        $request->headers->set('X-User-Id', $response->json('data.id'));
        $request->headers->set('X-User-Role', $response->json('data.role'));

        return $next($request);
    }

    private function isPublic(Request $request): bool
    {
        $current = $request->method().' '.Str::after($request->path(), 'api/');

        return Str::is(config('gateway.public'), $current);
    }
}