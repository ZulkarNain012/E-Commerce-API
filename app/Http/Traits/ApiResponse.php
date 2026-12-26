<?php

namespace App\Http\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

trait ApiResponse
{
    protected function successResponse($data = null, string $message = 'Success', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'errors' => null,
        ], $status);
    }

    protected function paginatedResponse(
        ResourceCollection $collection,
        string $message = 'Success',
        int $status = 200
    ): JsonResponse {
        $paginated = $collection->response()->getData(true);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $paginated['data'] ?? [],
            'links' => $paginated['links'] ?? null,
            'meta' => $paginated['meta'] ?? null,
            'errors' => null,
        ], $status);
    }

    protected function errorResponse(
        string $message,
        $errors = null,
        int $status = 400
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => $errors,
        ], $status);
    }
}
