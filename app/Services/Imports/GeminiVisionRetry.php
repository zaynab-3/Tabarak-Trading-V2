<?php

namespace App\Services\Imports;

use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

class GeminiVisionRetry
{
    /**
     * Retry temporary HTTP failures only, within a single wall-clock budget.
     * Do not retry quota, authentication, validation or ambiguous network errors.
     *
     * @param Closure(int): Response $send
     */
    public function send(Closure $send, int $budgetSeconds): Response
    {
        $budgetSeconds = max(1, min(90, $budgetSeconds));
        $deadline = hrtime(true) + $budgetSeconds * 1_000_000_000;
        $response = $send($budgetSeconds);

        foreach ([5, 15] as $delay) {
            if (! in_array($response->status(), [500, 502, 503, 504], true)) {
                break;
            }

            $remaining = (int) floor(($deadline - hrtime(true)) / 1_000_000_000);
            if ($remaining <= $delay + 1) {
                break;
            }

            Log::info('Gemini image analysis temporary failure; retry scheduled.', [
                'status' => $response->status(),
                'delay_seconds' => $delay,
            ]);

            Sleep::for($delay)->seconds();

            $remaining = (int) floor(($deadline - hrtime(true)) / 1_000_000_000);
            if ($remaining < 1) {
                break;
            }

            $response = $send($remaining);
        }

        return $response;
    }
}
