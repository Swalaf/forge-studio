<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewImportRow extends Model
{
    protected $fillable = [
        'product_id', 'review_id', 'source_text', 'author_name', 'contact', 'country', 'rating', 'title', 'body',
        'reviewed_on', 'fingerprint', 'duplicate_note', 'ai_checked', 'ai_note', 'status',
    ];

    protected $hidden = ['source_text', 'author_name', 'contact'];

    protected $attributes = ['status' => 'waiting'];

    protected function casts(): array
    {
        return [
            'source_text' => 'encrypted',
            'author_name' => 'encrypted',
            'contact' => 'encrypted',
            'rating' => 'integer',
            'reviewed_on' => 'date',
            'ai_checked' => 'boolean',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(ReviewImport::class, 'review_import_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }
}
