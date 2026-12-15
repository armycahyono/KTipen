<?php

namespace App\Core\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ApiResponse
{
    /**
     * Format success response universal sesuai Blueprint Tahap 3.5
     */
    public static function success(mixed $data = null, string $message = 'Data berhasil diproses.', int $statusCode = Response::HTTP_OK, array $meta = []): JsonResponse
    {
        $requestId = request()->header('X-Request-ID') ?? ('req_' . Str::ulid());

        $defaultMeta = [
            'server_time' => now()->toIso8601String(),
            'request_id' => $requestId,
        ];

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data,
            'meta' => array_merge($defaultMeta, $meta),
        ], $statusCode);
    }

    /**
     * Format RFC 7807 Problem Details error response sesuai Blueprint Tahap 3.5
     */
    public static function error(
        string $title,
        string $message,
        int $statusCode = Response::HTTP_BAD_REQUEST,
        string $errorCode = 'ERR_BAD_REQUEST',
        array $errors = [],
        ?string $type = null
    ): JsonResponse {
        $requestId = request()->header('X-Request-ID') ?? ('req_' . Str::ulid());
        $typeUrl = $type ?? ('https://api.salampos.id/errors/' . Str::slug(strtolower($title)));

        $payload = [
            'status' => 'error',
            'type' => $typeUrl,
            'title' => $title,
            'status_code' => $statusCode,
            'message' => $message,
            'errors' => $errors,
            'error_code' => $errorCode,
            'request_id' => $requestId,
            'timestamp' => now()->toIso8601String(),
        ];

        return response()->json($payload, $statusCode, [
            'Content-Type' => 'application/problem+json',
        ]);
    }
}
