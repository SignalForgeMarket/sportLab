<?php

namespace App\Analysis\Espn;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads ESPN's public JSON. A failed read gives null and never raises: one
 * missing piece must not blank the page.
 */
class EspnClient
{
    public function site(string $path): string
    {
        return rtrim((string) config('analysis.espn.site'), '/').'/'.ltrim($path, '/');
    }

    public function standings(string $path): string
    {
        return rtrim((string) config('analysis.espn.standings'), '/').'/'.ltrim($path, '/');
    }

    /**
     * One JSON object, or null on any failure. A 403 on the primary host is
     * read again on the fallback host.
     *
     * @return array<array-key, mixed>|null
     */
    public function get(string $url): ?array
    {
        try {
            $response = $this->request()->get($url);
            if ($response->status() === 403 && ($fallback = $this->fallback($url)) !== null) {
                $response = $this->request()->get($fallback);
            }

            return $this->decode($url, $response);
        } catch (Throwable $e) {
            Log::info('ESPN read failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Many reads at once (a few at a time). The keys of the result are the
     * keys of $urls.
     *
     * @param  array<string, string>  $urls
     * @return array<string, array<array-key, mixed>|null>
     */
    public function many(array $urls): array
    {
        $out = [];
        $size = max(1, (int) config('analysis.espn.concurrency', 8));
        foreach (array_chunk($urls, $size, true) as $chunk) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk) {
                    $requests = [];
                    foreach ($chunk as $key => $url) {
                        $requests[] = $pool->as((string) $key)
                            ->acceptJson()
                            ->timeout((int) config('analysis.espn.timeout', 15))
                            ->get($url);
                    }

                    return $requests;
                });
            } catch (Throwable $e) {
                Log::info('ESPN pool failed', ['error' => $e->getMessage()]);
                $responses = [];
            }
            foreach ($chunk as $key => $url) {
                $response = $responses[$key] ?? null;
                if ($response instanceof Response && $response->status() === 403) {
                    $out[$key] = $this->get($url);

                    continue;
                }
                $out[$key] = $response instanceof Response ? $this->decode($url, $response) : null;
            }
        }

        return $out;
    }

    /**
     * Like many(), but each answer is kept in the cache for $ttl seconds. A
     * failed read is not cached. $transform (if given) shrinks a payload
     * before it is cached.
     *
     * @param  array<string, string>  $urls  cache key => url
     * @param  (callable(array<array-key, mixed>): array<array-key, mixed>)|null  $transform
     * @return array<string, array<array-key, mixed>|null>
     */
    public function cachedMany(array $urls, int $ttl, ?callable $transform = null): array
    {
        $out = [];
        $missing = [];
        foreach ($urls as $key => $url) {
            $hit = Cache::get($this->cacheKey($key));
            if (is_array($hit)) {
                $out[$key] = $hit;
            } else {
                $missing[$key] = $url;
            }
        }
        foreach ($this->many($missing) as $key => $payload) {
            if ($payload !== null && $transform !== null) {
                $payload = $transform($payload);
            }
            if ($payload !== null) {
                Cache::put($this->cacheKey($key), $payload, $ttl);
            }
            $out[$key] = $payload;
        }

        return $out;
    }

    /**
     * One cached read.
     *
     * @return array<array-key, mixed>|null
     */
    public function cached(string $key, string $url, int $ttl): ?array
    {
        return $this->cachedMany([$key => $url], $ttl)[$key];
    }

    private function cacheKey(string $key): string
    {
        return 'espn:'.$key;
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->timeout((int) config('analysis.espn.timeout', 15));
    }

    private function fallback(string $url): ?string
    {
        $primary = rtrim((string) config('analysis.espn.site'), '/');
        $fallback = rtrim((string) config('analysis.espn.site_fallback'), '/');

        return $fallback !== '' && str_starts_with($url, $primary)
            ? $fallback.substr($url, strlen($primary))
            : null;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decode(string $url, Response $response): ?array
    {
        if (! $response->successful()) {
            Log::info('ESPN read failed', ['url' => $url, 'status' => $response->status()]);

            return null;
        }
        $data = $response->json();

        return is_array($data) && ! array_is_list($data) ? $data : null;
    }
}
