<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /**
     * Trả JSON chuẩn theo .github/instructions.md: { status: bool, message: string, data: mixed }.
     * $result là mảng do Service trả về: ['status' => bool, 'code' => int, 'message' => string, 'data' => mixed].
     */
    protected function respond(array $result): JsonResponse
    {
        return response()->json([
            'status' => (bool) ($result['status'] ?? false),
            'message' => (string) ($result['message'] ?? ''),
            'data' => $result['data'] ?? null,
        ], (int) ($result['code'] ?? 200));
    }
}
