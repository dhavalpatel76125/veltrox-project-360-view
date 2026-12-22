<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $fillable = ['name', 'slug', 'live_version_id', 'disabled_at', 'left_out'];

    protected $attributes = ['disabled_at' => null, 'left_out' => null];

    protected function casts(): array
    {
        return ['disabled_at' => 'datetime', 'left_out' => 'array'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(Version::class);
    }

    public function liveVersion(): BelongsTo
    {
        return $this->belongsTo(Version::class, 'live_version_id');
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function url(): string
    {
        return config('veltrox.projects_url').'/'.$this->slug;
    }
}
