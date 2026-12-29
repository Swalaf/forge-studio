<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailStep extends Model
{
    /** Shown in admin so the owner knows who gets each email and when. */
    public const SEQUENCES = [
        'welcome' => ['Welcome', 'after someone confirms their subscription'],
        'abandoned' => ['Unfinished checkout', 'after a checkout that was never paid'],
        'post_purchase' => ['After a purchase', 'after payment'],
        'upsell' => ['Next script', 'after payment, suggesting a script they do not own'],
        'win_back' => ['Win back', 'after a customer\'s last purchase'],
    ];

    /** Installed by the migration; the owner edits the copies in the database. */
    public const DEFAULTS = [
        ['key' => 'welcome-1', 'sequence' => 'welcome', 'delay_hours' => 24, 'subject' => 'How to pick the right script', 'button' => 'Browse the scripts',
            'body' => "Hi {name},\n\nBefore you buy any script, check three things: that you can try a live demo, that updates are included, and that you can reach the developer when something breaks.\n\nEvery script page lists its demo, its requirements and what support is included, so you can check all three before paying."],
        ['key' => 'welcome-2', 'sequence' => 'welcome', 'delay_hours' => 96, 'subject' => 'Need it set up or changed for you?', 'button' => 'See what is available',
            'body' => "Hi {name},\n\nIf you would rather not install a script yourself, some of them offer installation at checkout. We also take on custom work, from small changes to complete builds.\n\nReply to this email and tell us what you are trying to build."],
        ['key' => 'abandoned-1', 'sequence' => 'abandoned', 'delay_hours' => 24, 'subject' => 'Did something go wrong with your {product} order?', 'button' => 'Go back to {product}',
            'body' => "Hi {name},\n\nYou started an order for {product} but it was not paid, and you have not been charged.\n\nIf the payment did not work, you can try another method. If you have a question first, reply to this email and we will answer it."],
        ['key' => 'post-purchase-1', 'sequence' => 'post_purchase', 'delay_hours' => 72, 'subject' => 'Is {product} up and running?', 'button' => 'Review {product}',
            'body' => "Hi {name},\n\nThanks for buying {product}. If you are stuck on installation or setup, reply to this email or open a support ticket from your account.\n\nIf it is working well, an honest review helps other buyers decide."],
        ['key' => 'upsell-1', 'sequence' => 'upsell', 'delay_hours' => 336, 'subject' => 'A script that goes with {product}', 'button' => 'See {suggestion}',
            'body' => "Hi {name},\n\nSince you use {product}, you may also find {suggestion} useful. Have a look at the demo and see if it fits what you are building."],
        ['key' => 'win-back-1', 'sequence' => 'win_back', 'delay_hours' => 2160, 'subject' => 'What are you building next?', 'button' => 'See what is new',
            'body' => "Hi {name},\n\nIt has been a while since you bought {product}. We have kept working on our scripts since then.\n\nIf you have a new project, reply and tell us about it. We can point you to a script or quote for the work."],
    ];

    protected $fillable = ['delay_hours', 'subject', 'body', 'button', 'is_enabled'];

    protected function casts(): array
    {
        return ['delay_hours' => 'integer', 'is_enabled' => 'boolean'];
    }

    public function sends(): HasMany
    {
        return $this->hasMany(EmailSend::class);
    }
}
