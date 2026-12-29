<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceRequest extends Model
{
    protected $fillable = [
        'customer_id', 'contact_name', 'contact_email', 'project_type',
        'budget_range', 'message', 'status',
        'visit_id', 'traffic_source', 'traffic_medium', 'traffic_campaign', 'traffic_content',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function project(): HasOne
    {
        return $this->hasOne(ServiceProject::class);
    }
}
