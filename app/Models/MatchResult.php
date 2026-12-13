<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchResult extends Model
{
    protected $fillable = [
        'tournament_id',
        'team_id',
        'match_number',
        'kills',
        'placement',
        'multiplier',
        'points',
    ];

    protected function casts(): array
    {
        return [
            'match_number' => 'integer',
            'kills' => 'integer',
            'placement' => 'integer',
            'multiplier' => 'float',
            'points' => 'float',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
