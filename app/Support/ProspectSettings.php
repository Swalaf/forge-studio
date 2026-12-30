<?php

namespace App\Support;

use App\Models\Setting;

/** The switches in Admin → Business leads. All are off until the owner turns them on. */
class ProspectSettings
{
    public const FIND = 'prospects_find_enabled';

    public const SEND = 'prospects_send_enabled';

    /** Send drafts without asking the owner about each one. */
    public const AUTO_APPROVE = 'prospects_auto_approve';

    public const DAILY_LIMIT = 'prospects_daily_limit';

    /** Why sending stopped by itself, if it did. */
    public const PAUSED = 'prospects_paused_reason';

    public static function finding(): bool
    {
        return Setting::get(self::FIND) === '1';
    }

    public static function sending(): bool
    {
        return Setting::get(self::SEND) === '1' && self::problem() === null;
    }

    public static function autoApprove(): bool
    {
        return Setting::get(self::AUTO_APPROVE) === '1';
    }

    public static function dailyLimit(): int
    {
        return max(1, min((int) Setting::get(self::DAILY_LIMIT, '10'), (int) config('prospects.max_daily_limit')));
    }

    /** An equal share per country, so the ones that open earlier do not use up the day. */
    public static function dailyLimitPerMarket(): int
    {
        return (int) ceil(self::dailyLimit() / count(config('prospects.markets')));
    }

    /** What still has to be set up before anything can be sent. */
    public static function problem(): ?string
    {
        return match (true) {
            ! config('mail.mailers.outreach.host') || ! config('mail.outreach_from') => 'The separate outreach mailbox is not set up on the server yet.',
            LeadOffer::postalAddress() === '' => 'Add your business postal address in Email marketing first. Every message must show it.',
            default => null,
        };
    }

    public static function pause(string $reason): void
    {
        Setting::put(self::SEND, '0', 'prospects');
        Setting::put(self::PAUSED, $reason, 'prospects');
    }
}
