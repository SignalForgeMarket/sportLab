<?php

namespace App\Analysis\Kalshi;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads Kalshi's public market data. It only reads: there is no key, no
 * account and no order here. A failed read gives null and never raises.
 */
class KalshiClient
{
    private const ATTEMPTS = 3;

    /**
     * @param  array<string, string|int>  $query
     * @return array<array-key, mixed>|null
     */
    public function get(string $path, array $query = []): ?array
    {
        return $this->many([$path => [$path, $query]], fn (array $payload) => $payload)[$path];
    }

    /**
     * Many reads at once. $transform shrinks each payload as soon as it is
     * decoded: the bets of one game are several megabytes of JSON. Reads that
     * Kalshi limits (429) or fails (5xx) are tried again.
     *
     * @template T
     *
     * @param  array<string, array{0: string, 1: array<string, string|int>}>  $reads  key => [path, query]
     * @param  callable(array<array-key, mixed>): T  $transform
     * @return array<string, T|null>
     */
    public function many(array $reads, callable $transform): array
    {
        $out = array_fill_keys(array_keys($reads), null);
        $pending = $reads;
        for ($attempt = 1; $pending !== [] && $attempt <= self::ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                usleep(300_000 * ($attempt - 1));
            }
            $retry = [];
            foreach ($this->send($pending) as $key => $response) {
                if ($response instanceof Response && $response->successful()) {
                    $payload = $response->json();
                    $out[$key] = is_array($payload) ? $transform($payload) : null;
                } elseif (! $response instanceof Response || $response->status() === 429 || $response->serverError()) {
                    $retry[$key] = $pending[$key];
                }
            }
            $pending = $retry;
        }
        if ($pending !== []) {
            Log::info('Kalshi reads failed', ['reads' => array_keys($pending)]);
        }

        return $out;
    }

    /**
     * @param  array<string, array{0: string, 1: array<string, string|int>}>  $reads
     * @return array<string, mixed> a Response, or what went wrong
     */
    private function send(array $reads): array
    {
        $base = rtrim((string) config('kalshi.api'), '/').'/';
        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (string $key) => $pool->as($key)
                    ->acceptJson()
                    ->timeout((int) config('kalshi.timeout', 15))
                    ->get($base.$reads[$key][0], $reads[$key][1]),
                array_keys($reads),
            ));
        } catch (Throwable $e) {
            Log::info('Kalshi pool failed', ['error' => $e->getMessage()]);
            $responses = [];
        }

        $out = [];
        foreach (array_keys($reads) as $key) {
            $out[$key] = $responses[$key] ?? null;
        }

        return $out;
    }
}
