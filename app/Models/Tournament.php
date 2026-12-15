<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_CALCULATING = 'calculating';
    public const STATUS_FINAL = 'final';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_CALCULATING,
        self::STATUS_FINAL,
    ];

    public const MODES = [
        'solo' => 1,
        'duo' => 2,
        'trio' => 3,
        'squad' => 4,
    ];

    protected $fillable = [
        'slug',
        'title',
        'title_es',
        'game_label',
        'mode',
        'total_matches',
        'winning_spots',
        'max_slots',
        'prize_pool',
        'banner_path',
        'description',
        'description_es',
        'starts_at',
        'status',
        'lobby_code',
        'lobby_code_updated_at',
        'discord_proof_url',
    ];

    protected $hidden = [
        'lobby_code',
        'discord_proof_url',
    ];

    protected $appends = ['banner_url', 'required_players'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'lobby_code_updated_at' => 'datetime',
            'total_matches' => 'integer',
            'winning_spots' => 'integer',
            'max_slots' => 'integer',
        ];
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function activeTeams(): HasMany
    {
        return $this->hasMany(Team::class)->where('is_kicked', false);
    }

    public function matchResults(): HasMany
    {
        return $this->hasMany(MatchResult::class);
    }

    public function getRequiredPlayersAttribute(): int
    {
        return self::MODES[$this->mode] ?? 1;
    }

    public function getBannerUrlAttribute(): ?string
    {
        if (! $this->banner_path) {
            return null;
        }

        if (str_starts_with($this->banner_path, 'http://') || str_starts_with($this->banner_path, 'https://')) {
            return $this->banner_path;
        }

        return '/'.ltrim($this->banner_path, '/');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isInProgress(): bool
    {
        return $this->status === self::STATUS_IN_PROGRESS;
    }

    public function isCalculating(): bool
    {
        return $this->status === self::STATUS_CALCULATING;
    }

    public function isFinal(): bool
    {
        return $this->status === self::STATUS_FINAL;
    }
}
