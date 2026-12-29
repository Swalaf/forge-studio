<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoChannel extends Model
{
    protected $fillable = ['youtube_id', 'name'];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime'];
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    /** Accepts the channel ID itself or any address that contains it. */
    public static function idFrom(string $value): ?string
    {
        return preg_match('/(?:^|[\/=])(UC[A-Za-z0-9_-]{22})(?![A-Za-z0-9_-])/', trim($value), $m) ? $m[1] : null;
    }
}
