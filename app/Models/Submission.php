<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How far we are with one of the places in App\Support\ListingPlaces. */
class Submission extends Model
{
    public const STATUSES = ['todo' => 'To do', 'submitted' => 'Submitted', 'listed' => 'Listed', 'rejected' => 'Rejected', 'skipped' => 'Skipped'];

    protected $fillable = ['place', 'status', 'listing_url', 'notes'];
}
