<?php

namespace App\Http\Traits;

trait ApiResponse
{
    protected function successResponse($data = null,string $message = 'Success',int $status = 200) {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'errors' => null,
        ], $status);
    }

    protected function errorResponse(
        string $message,
        $errors = null,
        int $status = 400
    ) {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => $errors,
        ], $status);
    }
}
