<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreatorProfile extends Model
{
    protected $fillable = [
        'brand_name',
        'brand_subtitle',
        'handle',
        'display_name',
        'verified_badge',
        'bio_en',
        'bio_es',
        'avatar_path',
        'social_links',
    ];

    protected function casts(): array
    {
        return [
            'verified_badge' => 'boolean',
            'social_links' => 'array',
        ];
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        if (str_starts_with($this->avatar_path, 'http://') || str_starts_with($this->avatar_path, 'https://')) {
            return $this->avatar_path;
        }

        return '/'.ltrim($this->avatar_path, '/');
    }

    protected $appends = ['avatar_url'];
}
