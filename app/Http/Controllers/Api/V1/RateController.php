<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CurrencyService;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;

class RateController extends Controller
{
    public function index(
        Request $request,
        CurrencyService $currencyService
    ) {
        $validated = $request->validate([
            'base' => 'nullable|string|size:3|alpha',
        ]);

        try {
            $rates = $currencyService->getRates(
                $validated['base'] ?? 'USD'
            );

            return response()->json([
                'success' => true,
                'message' => 'Currency rates fetched successfully',
                'base' => strtoupper($validated['base'] ?? 'USD'),
                'data' => $rates,
            ]);

        } catch (ConnectionException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Currency service unavailable',
            ], 503);

        } catch (\Illuminate\Http\Client\RequestException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Currency API returned an error',
            ], 502);
        }
    }
}
