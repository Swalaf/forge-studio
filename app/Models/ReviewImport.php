<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One batch of feedback that customers gave somewhere else. The uploaded file
 * and each row's original words are kept privately as proof.
 */
class ReviewImport extends Model
{
    public const SOURCES = [
        'csv' => 'CSV or Excel file',
        'whatsapp' => 'WhatsApp chat export',
        'youtube' => 'YouTube comments',
        'support' => 'Support tickets on this site',
        'manual' => 'Typed in by hand',
    ];

    protected $fillable = ['admin_id', 'source', 'label', 'file_path', 'options', 'status', 'message', 'skipped_count'];

    protected $attributes = ['status' => 'queued'];

    protected function casts(): array
    {
        return ['options' => 'array', 'skipped_count' => 'integer'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ReviewImportRow::class);
    }

    public function option(string $key): mixed
    {
        return $this->options[$key] ?? null;
    }
}
