<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A one-off round of review requests to earlier customers. Nothing is sent until an admin starts it. */
class ReviewCampaign extends Model
{
    protected $fillable = ['admin_id', 'name', 'audience', 'started_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime'];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ReviewRequest::class);
    }
}
