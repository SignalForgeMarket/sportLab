<?php

namespace App\Analysis;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * One league of the Analysis Center, read from config/analysis.php.
 */
final readonly class League
{
    /**
     * @param  array<string, mixed>  $settings
     */
    public function __construct(
        public string $sport,
        public array $settings,
    ) {}

    public static function find(string $sport): ?self
    {
        // Soccer paths hold a dot ("soccer/eng.1"), so the list is read whole
        // instead of with config's dot notation.
        $settings = ((array) config('analysis.leagues', []))[$sport] ?? null;

        return is_array($settings) && str_contains($sport, '/') ? new self($sport, $settings) : null;
    }

    public static function get(string $sport): self
    {
        return self::find($sport) ?? throw new InvalidArgumentException("Unknown league {$sport}");
    }

    /**
     * Every league, in the config order.
     *
     * @return array<string, self>
     */
    public static function all(): array
    {
        $out = [];
        foreach (array_keys((array) config('analysis.leagues', [])) as $sport) {
            $out[(string) $sport] = self::get((string) $sport);
        }

        return $out;
    }

    public function label(): string
    {
        return (string) $this->settings['label'];
    }

    /** football | daily | soccer */
    public function family(): string
    {
        return (string) $this->settings['family'];
    }

    public function isFootball(): bool
    {
        return $this->family() === 'football';
    }

    public function isDaily(): bool
    {
        return $this->family() === 'daily';
    }

    public function isSoccer(): bool
    {
        return $this->family() === 'soccer';
    }

    public function isBasketball(): bool
    {
        return str_starts_with($this->sport, 'basketball/');
    }

    /** The sport group: football, basketball, hockey or soccer. */
    public function category(): string
    {
        return explode('/', $this->sport)[0];
    }

    public function periods(): int
    {
        return (int) $this->settings['periods'];
    }

    public function hasDepthChart(): bool
    {
        return (bool) $this->settings['depth_chart'];
    }

    public function indoorSport(): bool
    {
        return (bool) $this->settings['indoor_sport'];
    }

    public function historySeasons(): int
    {
        return (int) $this->settings['history_seasons'];
    }

    public function stakesRule(): string
    {
        return (string) $this->settings['stakes'];
    }

    /** The letter for a tied game: "D" (draw) in soccer, else "T". */
    public function tieLetter(): string
    {
        return $this->isSoccer() ? 'D' : 'T';
    }

    /**
     * @return array<string, mixed>
     */
    public function elo(): array
    {
        return (array) $this->settings['elo'];
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /**
     * The season a day belongs to, named by the year it started.
     */
    public function seasonOf(CarbonImmutable $day): int
    {
        return match ($this->family()) {
            // The NFL season starts in September; January and February
            // playoff games belong to the season of the year before.
            'football' => $day->month >= 3 ? $day->year : $day->year - 1,
            'daily' => $day->month >= (int) $this->dailyOpen()[0] ? $day->year : $day->year - 1,
            default => $this->soccerStartMonth() === 1 || $day->month >= $this->soccerStartMonth()
                ? $day->year
                : $day->year - 1,
        };
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function dailyOpen(): array
    {
        /** @var array{0: int, 1: int} $open */
        $open = $this->settings['season_open'];

        return $open;
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function dailyClose(): array
    {
        /** @var array{0: int, 1: int} $close */
        $close = $this->settings['season_close'];

        return $close;
    }

    public function soccerStartMonth(): int
    {
        return (int) ($this->settings['season_start_month'] ?? 7);
    }
}
