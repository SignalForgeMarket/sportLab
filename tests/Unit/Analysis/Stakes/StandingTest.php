<?php

use App\Analysis\Stakes\Standing;

it('counts games played and the score with a tie as half a win', function () {
    $row = new Standing('1', 'East', 10, 4, 2, 3);

    expect($row->played())->toBe(16)
        ->and($row->score())->toBe(11.0);
});

it('copies itself with changes and keeps the rest', function () {
    $row = new Standing('1', 'East', 10, 4, 2, 3, division: 'North', note: 'x');
    $copy = $row->with(['wins' => 5, 'strength' => [1.0, 2.0]]);

    expect($copy)->not->toBe($row)
        ->and($copy->wins)->toBe(5)
        ->and($copy->strength)->toBe([1.0, 2.0])
        ->and($copy->losses)->toBe(4)
        ->and($copy->division)->toBe('North')
        ->and($copy->note)->toBe('x')
        ->and($row->wins)->toBe(10);
});
