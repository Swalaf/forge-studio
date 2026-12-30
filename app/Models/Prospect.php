<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A business that published its email address and may need one of our apps. */
class Prospect extends Model
{
    public const STATUSES = [
        'new' => 'Not contacted', 'contacted' => 'Contacted', 'replied' => 'Replied', 'customer' => 'Customer',
        'declined' => 'Not interested', 'skipped' => 'Skipped', 'do_not_contact' => 'Unsubscribed',
    ];

    /** Only these may still be written to. */
    public const OPEN = ['new', 'contacted'];

    protected $fillable = ['app', 'pitch', 'name', 'category', 'country', 'city', 'email', 'website', 'source_url', 'status', 'follow_up_on'];

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return ['follow_up_on' => 'date'];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ProspectMessage::class);
    }

    public function countryName(): string
    {
        return config('prospects.markets')[$this->country]['name'] ?? $this->country;
    }

    public function appName(): string
    {
        return config('prospects.apps')[$this->app] ?? $this->app;
    }
}
