<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who played and who started in one finished game, per team id.
 *
 * @property int $id
 * @property string $sport
 * @property string $event_id
 * @property array<string, list<string>> $played
 * @property array<string, list<string>> $starters
 * @property array<string, array{0: string, 1: string, 2: string}> $athletes
 */
#[Fillable(['sport', 'event_id', 'played', 'starters', 'athletes'])]
class EspnBox extends Model
{
    protected function casts(): array
    {
        return [
            'played' => 'array',
            'starters' => 'array',
            'athletes' => 'array',
        ];
    }
}
