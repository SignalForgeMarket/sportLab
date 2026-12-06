<?php

use App\Analysis\Stakes\Rng;

it('gives the same sequence for the same seed and floats in [0, 1)', function () {
    $a = new Rng(42);
    $b = new Rng(42);
    $other = new Rng(43);
    $seqA = array_map(fn () => $a->float(), range(1, 50));
    $seqB = array_map(fn () => $b->float(), range(1, 50));
    $seqC = array_map(fn () => $other->float(), range(1, 50));

    expect($seqA)->toBe($seqB)->not->toBe($seqC);
    foreach ($seqA as $value) {
        expect($value)->toBeGreaterThanOrEqual(0.0)->toBeLessThan(1.0);
    }
});

it('draws normals in pairs with a sensible mean and spread', function () {
    $rng = new Rng(1);
    $values = array_map(fn () => $rng->normal(), range(1, 4000));
    $mean = array_sum($values) / count($values);
    $var = array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $values)) / count($values);

    expect(abs($mean))->toBeLessThan(0.1)
        ->and(abs($var - 1.0))->toBeLessThan(0.1);
});

it('draws positive gamma variates with the right mean, shape above and below 1', function (float $shape) {
    $rng = new Rng(3);
    $values = array_map(fn () => $rng->gamma($shape), range(1, 3000));
    foreach ($values as $v) {
        expect($v)->toBeGreaterThan(0.0);
    }

    expect(abs(array_sum($values) / count($values) - $shape))->toBeLessThan(0.1 * max(1.0, $shape));
})->with([0.5, 1.0, 4.0]);

it('draws beta variates in (0, 1) with mean a / (a + b)', function () {
    $rng = new Rng(5);
    $values = array_map(fn () => $rng->beta(6.0, 2.0), range(1, 2000));
    foreach ($values as $v) {
        expect($v)->toBeGreaterThan(0.0)->toBeLessThan(1.0);
    }

    expect(abs(array_sum($values) / count($values) - 0.75))->toBeLessThan(0.02);
});

it('draws binomial counts between 0 and n', function () {
    $rng = new Rng(9);

    expect($rng->binomial(0, 0.5))->toBe(0)
        ->and($rng->binomial(10, 1.0))->toBe(10)
        ->and($rng->binomial(10, 0.0))->toBe(0);

    $draws = array_map(fn () => $rng->binomial(20, 0.3), range(1, 500));
    expect(min($draws))->toBeGreaterThanOrEqual(0)
        ->and(max($draws))->toBeLessThanOrEqual(20)
        ->and(abs(array_sum($draws) / 500 - 6.0))->toBeLessThan(0.5);
});
