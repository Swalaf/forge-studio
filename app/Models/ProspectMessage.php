<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message to a business. It is only sent after the owner approved this exact text. */
class ProspectMessage extends Model
{
    protected $fillable = ['kind', 'subject', 'body'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    /** Not sent, and the business has not answered, declined or unsubscribed. */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('sent_at')->whereHas('prospect', fn (Builder $prospect) => $prospect->whereIn('status', Prospect::OPEN));
    }
}
