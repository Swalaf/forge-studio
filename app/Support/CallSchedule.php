<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * When visitors can book a call. The hours are the owner's own; every visitor
 * sees them in their own time zone. Set in Admin → Calls.
 */
class CallSchedule
{
    public const SETTING = 'call_schedule';

    /** Late hours, so that Europe, the Americas and Asia all find a daytime slot. */
    public const DEFAULTS = [
        'enabled' => true,
        'timezone' => 'Africa/Lagos',
        'days' => [1, 2, 3, 4, 5, 6], // 1 = Monday
        'from' => '10:00',
        'until' => '21:00',
        'minutes' => 30,
        'notice_hours' => 3,
        'days_ahead' => 14,
        'meeting_url' => null, // empty = we call the visitor on WhatsApp
    ];

    /**
     * @return array{enabled: bool, timezone: string, days: list<int>, from: string, until: string, minutes: int, notice_hours: int, days_ahead: int, meeting_url: ?string}
     */
    public static function all(): array
    {
        return array_replace(self::DEFAULTS, json_decode((string) Setting::get(self::SETTING, '{}'), true) ?: []);
    }

    public static function isOpen(): bool
    {
        return (bool) self::all()['enabled'];
    }

    /**
     * Free start times, in UTC.
     *
     * @return list<Carbon>
     */
    public static function slots(): array
    {
        $schedule = self::all();

        if (! $schedule['enabled']) {
            return [];
        }

        $earliest = now()->addHours($schedule['notice_hours']);
        $taken = Booking::whereNotNull('slot_key')->where('status', 'booked')->where('starts_at', '>', now()->subDay())->get(['starts_at', 'minutes']);
        $today = now($schedule['timezone'])->startOfDay();
        $slots = [];

        for ($i = 0; $i <= $schedule['days_ahead']; $i++) {
            $day = $today->copy()->addDays($i);

            if (! in_array($day->dayOfWeekIso, $schedule['days'], true)) {
                continue;
            }

            $close = $day->copy()->setTimeFromTimeString($schedule['until']);

            for ($start = $day->copy()->setTimeFromTimeString($schedule['from']); $start->copy()->addMinutes($schedule['minutes'])->lte($close); $start->addMinutes($schedule['minutes'])) {
                $end = $start->copy()->addMinutes($schedule['minutes']);
                $free = $taken->doesntContain(fn (Booking $booking) => $booking->starts_at->lt($end) && $booking->endsAt()->gt($start));

                if ($free && $start->gte($earliest)) {
                    $slots[] = $start->copy()->utc();
                }
            }
        }

        return $slots;
    }
}
