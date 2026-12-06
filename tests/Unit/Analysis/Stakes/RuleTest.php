<?php

use App\Analysis\Stakes\Rule;

it('builds the rule of each league', function (string $name, string $kind, int $games, int $line, bool $divisions, int $places) {
    $rule = Rule::for($name);

    expect($rule)->toBeInstanceOf(Rule::class)
        ->and($rule->kind)->toBe($kind)
        ->and($rule->seasonGames)->toBe($games)
        ->and($rule->line)->toBe($line)
        ->and($rule->divisions)->toBe($divisions)
        ->and($rule->divisionPlaces)->toBe($places)
        ->and($rule->high)->toBeGreaterThan($rule->medium);
})->with([
    ['nfl', 'seeds', 17, 7, true, 1],
    ['nba', 'seeds', 82, 10, false, 1],
    ['nhl', 'seeds', 82, 8, true, 3],
    ['ncaab', 'conference', 18, 4, false, 1],
    ['bowl', 'bowl', 12, 6, false, 1],
    ['table', 'table', 0, 1, false, 1],
]);

it('has no rule for an unknown league', function () {
    expect(Rule::for('mlb'))->toBeNull()
        ->and(Rule::for(''))->toBeNull();
});
