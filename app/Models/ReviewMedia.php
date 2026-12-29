<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ReviewMedia extends Model
{
    protected $table = 'review_media';

    protected $fillable = ['path'];

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
