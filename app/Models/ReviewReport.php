<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewReport extends Model
{
    public const REASONS = [
        'spam' => 'Spam or advertising',
        'abusive' => 'Abusive or hateful',
        'private' => 'Shows private information',
        'off_topic' => 'Not about this product',
        'not_genuine' => 'Not a real customer',
    ];

    protected $fillable = ['reporter', 'reason', 'details', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }
}
