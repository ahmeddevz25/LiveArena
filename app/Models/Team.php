<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    protected $fillable = [
        'tournament_id',
        'coupon_id',
        'team_name',
        'player_ids',
        'session_token',
        'is_kicked',
        'kicked_at',
    ];

    protected $hidden = [
        'session_token',
    ];

    protected function casts(): array
    {
        return [
            'player_ids' => 'array',
            'is_kicked' => 'boolean',
            'kicked_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function matchResults(): HasMany
    {
        return $this->hasMany(MatchResult::class)->orderBy('match_number');
    }
}
