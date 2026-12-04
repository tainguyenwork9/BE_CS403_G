<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->trangThai) {
            return response()->json([
                'status' => false,
                'message' => 'Tài khoản của bạn đã bị khóa hoặc không hợp lệ.',
                'data' => null,
            ], 403);
        }

        if (! in_array($user->vaiTro, $roles, true)) {
            return response()->json([
                'status' => false,
                'message' => 'Bạn không có quyền truy cập.',
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
