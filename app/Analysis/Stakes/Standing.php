<?php

namespace App\Analysis\Stakes;

/**
 * One team's row of the ESPN standings.
 */
final readonly class Standing
{
    /**
     * @param  list<int>|null  $conference  the conference record (college basketball)
     * @param  array{0: float, 1: float}|null  $strength  (wins, other games) for the win rate
     */
    public function __construct(
        public string $teamId,
        public string $group,
        public int $wins,
        public int $losses,
        public int $ties,
        public ?int $seed,
        public ?string $division = null,
        public ?array $conference = null,
        public ?array $strength = null,
        public ?int $points = null,
        public ?int $rank = null,
        public ?string $note = null,
    ) {}

    public function played(): int
    {
        return $this->wins + $this->losses + $this->ties;
    }

    public function score(): float
    {
        return $this->wins + 0.5 * $this->ties;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        $values = get_object_vars($this);

        return new self(...array_merge($values, $changes));
    }
}
