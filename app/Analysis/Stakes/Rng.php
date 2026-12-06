<?php

namespace App\Analysis\Stakes;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A seeded random source, so the same standings always give the same stakes.
 */
final class Rng
{
    private Randomizer $random;

    private ?float $spare = null;

    public function __construct(int $seed)
    {
        $this->random = new Randomizer(new Mt19937($seed));
    }

    /** A float in [0, 1). */
    public function float(): float
    {
        return $this->random->nextFloat();
    }

    public function normal(): float
    {
        if ($this->spare !== null) {
            $value = $this->spare;
            $this->spare = null;

            return $value;
        }
        do {
            $u = $this->float();
        } while ($u <= 0.0);
        $v = $this->float();
        $r = sqrt(-2.0 * log($u));
        $this->spare = $r * sin(2 * M_PI * $v);

        return $r * cos(2 * M_PI * $v);
    }

    /** A gamma variate (Marsaglia and Tsang). */
    public function gamma(float $shape): float
    {
        if ($shape < 1.0) {
            do {
                $u = $this->float();
            } while ($u <= 0.0);

            return $this->gamma($shape + 1.0) * $u ** (1.0 / $shape);
        }
        $d = $shape - 1.0 / 3.0;
        $c = 1.0 / sqrt(9.0 * $d);
        while (true) {
            $x = $this->normal();
            $v = (1.0 + $c * $x) ** 3;
            if ($v <= 0) {
                continue;
            }
            $u = $this->float();
            if ($u < 1 - 0.0331 * $x ** 4 || log(max($u, 1e-300)) < 0.5 * $x * $x + $d * (1 - $v + log($v))) {
                return $d * $v;
            }
        }
    }

    public function beta(float $a, float $b): float
    {
        $x = $this->gamma($a);
        $y = $this->gamma($b);

        return $x / ($x + $y);
    }

    public function binomial(int $n, float $p): int
    {
        $wins = 0;
        for ($i = 0; $i < $n; $i++) {
            if ($this->float() < $p) {
                $wins++;
            }
        }

        return $wins;
    }
}
