<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class CurrencyService
{
    public function getRates(string $base = 'USD')
    {
        $response = Http::acceptJson()
            ->timeout(10)
            ->retry(2, 500)
            ->get('https://api.frankfurter.dev/v2/rates', [
                'base' => strtoupper($base),
            ]);

        $response->throw();

        return $response->json();
    }
}
