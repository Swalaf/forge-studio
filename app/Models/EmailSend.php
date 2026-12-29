<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailSend extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['email_step_id', 'email', 'reference'];
}
