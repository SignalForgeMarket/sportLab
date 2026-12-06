<?php

namespace App\Analysis\Support;

/**
 * Small readers for ESPN JSON, where every field is optional.
 */
final class Json
{
    /**
     * The value when it is an array (a JSON object or list), else [].
     *
     * @return array<array-key, mixed>
     */
    public static function obj(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The value when it is a list, else [].
     *
     * @return list<mixed>
     */
    public static function list(mixed $value): array
    {
        return is_array($value) && array_is_list($value) ? $value : [];
    }

    /**
     * A trimmed, non-empty string, else null. Numbers are kept as text.
     */
    public static function text(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * An integer from "8", "+8", 8 or 8.0, else null.
     */
    public static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^\s*[+-]?\d+\s*$/', $value) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    /**
     * A number from "8.5", 8 or 8.5, rounded to an integer, else null.
     */
    public static function rounded(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            return (int) round((float) $value);
        }

        return null;
    }

    /**
     * A float from a number or a numeric string, else null.
     */
    public static function float(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }
}
