<?php

namespace App\Models;

use App\Support\Seo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/** A call that a visitor booked with the studio. Times are kept in UTC. */
class Booking extends Model
{
    public const TOPICS = [
        'question' => 'I have questions about a script',
        'demo' => 'Show me a demo',
        'custom' => 'I want something customised or built',
        'install' => 'Help me install or set up',
    ];

    protected $fillable = [
        'name', 'email', 'phone', 'product_id', 'topic', 'message', 'starts_at', 'minutes',
        'timezone', 'meeting_url', 'status', 'slot_key', 'reminded_at',
        'visit_id', 'traffic_source', 'traffic_medium', 'traffic_campaign', 'traffic_content',
    ];

    protected $attributes = ['status' => 'booked'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'reminded_at' => 'datetime', 'minutes' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('status', 'booked')->where('starts_at', '>', now());
    }

    public static function slotKey(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d H:i');
    }

    public function canBeCancelled(): bool
    {
        return $this->status === 'booked' && $this->starts_at->isFuture();
    }

    /** Frees the time for someone else. */
    public function cancel(): void
    {
        $this->update(['status' => 'cancelled', 'slot_key' => null]);
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }

    /** Such as "Tuesday 5 January 2027, 3:00 PM (Europe/London time)". */
    public function timeFor(string $timezone): string
    {
        return $this->starts_at->copy()->setTimezone($timezone)->format('l j F Y, g:i A').' ('.str_replace('_', ' ', $timezone).' time)';
    }

    public function howItHappens(): string
    {
        return $this->meeting_url ? 'Join the call at '.$this->meeting_url : 'We will call you on WhatsApp at +'.$this->phone;
    }

    /** Personal links, so nobody can open another person's booking by guessing its number. */
    public function link(string $route = 'calls.show'): string
    {
        return URL::signedRoute($route, $this);
    }

    public function calendarTitle(): string
    {
        return 'Call with '.Seo::siteName();
    }

    public function googleCalendarUrl(): string
    {
        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $this->calendarTitle(),
            'dates' => $this->starts_at->format('Ymd\THis\Z').'/'.$this->endsAt()->format('Ymd\THis\Z'),
            'details' => $this->howItHappens(),
        ]);
    }

    public function calendarFile(): string
    {
        $escape = fn (string $text) => addcslashes(str_replace(["\r\n", "\n"], ' ', $text), '\\;,');

        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.$escape(Seo::siteName()).'//Calls//EN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:call-'.$this->id.'@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.$this->created_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$this->starts_at->format('Ymd\THis\Z'),
            'DTEND:'.$this->endsAt()->format('Ymd\THis\Z'),
            'SUMMARY:'.$escape($this->calendarTitle()),
            'DESCRIPTION:'.$escape($this->howItHappens()),
            'END:VEVENT', 'END:VCALENDAR',
        ])."\r\n";
    }
}
