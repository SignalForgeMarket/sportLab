<?php

namespace App\Analysis\Kalshi;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Reads Kalshi's public market data. It only reads: there is no key, no
 * account and no order here. A failed read gives null and never raises.
 */
class KalshiClient
{
    private const ATTEMPTS = 3;

    /** Rounds of reads when Kalshi only asks to go slower. */
    private const LIMITED_ATTEMPTS = 12;

    /** The longest wait between rounds, in seconds. */
    private const MAX_WAIT = 5.0;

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
     * Kalshi limits (429) wait as long as it says and are tried again; the ones
     * that fail (5xx) have fewer attempts.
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
        $failures = array_fill_keys(array_keys($reads), 0);
        $wait = 0.0;
        for ($attempt = 1; $pending !== [] && $attempt <= self::LIMITED_ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                Sleep::for((int) (1000 * max($wait, 0.3 * min($attempt - 1, 3))))->milliseconds();
            }
            $wait = 0.0;
            $retry = [];
            foreach ($this->send($pending) as $key => $response) {
                if ($response instanceof Response && $response->successful()) {
                    $payload = $response->json();
                    $out[$key] = is_array($payload) ? $transform($payload) : null;
                } elseif ($response instanceof Response && $response->status() === 429) {
                    $wait = max($wait, min(self::MAX_WAIT, (float) $response->header('x-ratelimit-reset')));
                    $retry[$key] = $pending[$key];
                } elseif ((! $response instanceof Response || $response->serverError()) && ++$failures[$key] < self::ATTEMPTS) {
                    $retry[$key] = $pending[$key];
                }
            }
            $pending = $retry;
        }
        $failed = array_keys(array_filter($out, fn ($value) => $value === null));
        if ($failed !== []) {
            Log::info('Kalshi reads failed', ['reads' => $failed]);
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
