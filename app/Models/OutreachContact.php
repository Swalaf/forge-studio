<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OutreachContact extends Model
{
    public const KINDS = ['influencer' => 'Creator or influencer', 'website' => 'Website or blog'];

    public const STATUSES = [
        'found' => 'Not contacted', 'contacted' => 'Contacted', 'replied' => 'Replied',
        'agreed' => 'Agreed', 'declined' => 'Not interested', 'do_not_contact' => 'Do not contact',
    ];

    protected $fillable = ['kind', 'name', 'url', 'email', 'audience', 'status', 'product_id', 'notes', 'follow_up_on'];

    protected $attributes = ['status' => 'found'];

    protected function casts(): array
    {
        return ['audience' => 'integer', 'follow_up_on' => 'date'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OutreachMessage::class);
    }

    public function backlinks(): HasMany
    {
        return $this->hasMany(Backlink::class);
    }

    /**
     * The next kind of message that may be written, or null when we should
     * leave them alone: one pitch, then at most one follow-up.
     */
    public function nextMessageKind(): ?string
    {
        if (in_array($this->status, ['declined', 'do_not_contact'], true) || $this->messages->contains(fn (OutreachMessage $message) => $message->sent_at === null)) {
            return null;
        }

        return match ($this->messages->count()) {
            0 => 'pitch',
            1 => $this->status === 'contacted' ? 'follow_up' : null,
            default => null,
        };
    }
}
