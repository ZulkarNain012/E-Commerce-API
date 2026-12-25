<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\RateController;
// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

// Route::get('/users', function () {
//     return response()->json([
//         'success' => true,
//         'message' => 'Users API working successfully'
//     ]);
// });

Route::prefix('v1')->group(function () {

    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'time' => now()->toISOString()
        ]);
    });

    Route::apiResource('categories', CategoryController::class);
     Route::get('/rates', [RateController::class, 'index']);
   

    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');


    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);

        Route::get('/me', [AuthController::class, 'me']);

        Route::put('/profile', [AuthController::class, 'updateProfile']);

        Route::put('/change-password', [AuthController::class, 'changePassword']);

        Route::apiResource('products', ProductController::class);
        Route::apiResource('orders', OrderController::class);
        
    });
    

    Route::get(
    'categories/{category}/products',
    [ProductController::class, 'categoryProducts']
    );


});