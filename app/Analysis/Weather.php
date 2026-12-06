<?php

namespace App\Analysis;

use App\Analysis\Support\Json;

/**
 * The game forecast from the ESPN summary. Strong wind, likely rain, or deep
 * cold make scoring harder. A rule of thumb, not a model. ESPN gives no
 * forecast for soccer, so a soccer game has no impact (null).
 */
final class Weather
{
    public static function impact(?int $temp, ?int $gust, ?int $rain): ?string
    {
        if ($temp === null && $gust === null && $rain === null) {
            return null;
        }
        if (($gust ?? 0) >= 25 || ($rain ?? 0) >= 60 || ($temp !== null && $temp <= 25)) {
            return 'high';
        }
        if (($gust ?? 0) >= 15 || ($rain ?? 0) >= 30 || ($temp !== null && $temp <= 40)) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * @return array{indoor: bool, temperature_f: ?int, gust_mph: ?int, precipitation_pct: ?int, impact: ?string}
     */
    public static function parse(mixed $summary, bool $indoor, bool $indoorSport): array
    {
        if ($indoor || $indoorSport) {
            return ['indoor' => true, 'temperature_f' => null, 'gust_mph' => null, 'precipitation_pct' => null, 'impact' => null];
        }
        $summary = Json::obj($summary);
        $weather = Json::obj(Json::obj($summary['gameInfo'] ?? null)['weather'] ?? null);
        if ($weather === []) {
            $weather = Json::obj($summary['weather'] ?? null);
        }
        $temp = Json::rounded($weather['temperature'] ?? null);
        $gust = Json::rounded($weather['gust'] ?? null);
        $rain = Json::rounded($weather['precipitation'] ?? null);

        return [
            'indoor' => false,
            'temperature_f' => $temp,
            'gust_mph' => $gust,
            'precipitation_pct' => $rain,
            'impact' => self::impact($temp, $gust, $rain),
        ];
    }
}
