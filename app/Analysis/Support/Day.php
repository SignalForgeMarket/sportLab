<?php

namespace App\Analysis\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Calendar days in US Eastern time, the day every league is read by.
 */
final class Day
{
    public static function tz(): string
    {
        $tz = config('analysis.timezone');

        return is_string($tz) ? $tz : 'America/New_York';
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz())->startOfDay();
    }

    /**
     * The Eastern calendar day of an ESPN time ("2026-11-29T16:30Z"), or of a
     * plain "YYYY-MM-DD". Null when the value is empty or not a date.
     */
    public static function parse(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            if (strlen($value) === 10) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                    return null;
                }
                $day = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::tz());

                return $day !== null && $day->format('Y-m-d') === $value ? $day : null;
            }

            return CarbonImmutable::parse($value)->setTimezone(self::tz())->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The "YYYY-MM-DD" text of a parsed day, or null.
     */
    public static function iso(?CarbonImmutable $day): ?string
    {
        return $day?->format('Y-m-d');
    }
}
