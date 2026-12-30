<?php

namespace App\Support;

use App\Models\ProspectMessage;
use Illuminate\Support\Facades\Cache;

/**
 * The mailboxes lead emails are sent from. They take turns, and one that the
 * mail server rejects rests for a while so another carries on. They share the
 * daily limit: more mailboxes never means more messages.
 */
class OutreachMailboxes
{
    private const REST_HOURS = 6;

    /**
     * @return array<string, string> mailer name => the address it sends from
     */
    public static function all(): array
    {
        $boxes = [];

        foreach (config('mail.outreach_mailers') as $mailer) {
            $from = $mailer === 'outreach' ? config('mail.outreach_from') : config("mail.mailers.$mailer.username");

            if (config("mail.mailers.$mailer.host") && $from) {
                $boxes[$mailer] = $from;
            }
        }

        return $boxes;
    }

    /**
     * The preferred mailbox if it can send, otherwise the one used least today.
     */
    public static function next(?string $preferred = null): ?string
    {
        $ready = self::ready();

        if (in_array($preferred, $ready, true)) {
            return $preferred;
        }

        $sent = ProspectMessage::where('sent_at', '>=', now(config('prospects.timezone'))->startOfDay()->utc())
            ->selectRaw('mailbox, count(*) as total')->groupBy('mailbox')->pluck('total', 'mailbox');

        return collect($ready)->sortBy(fn (string $mailer) => (int) ($sent[$mailer] ?? 0))->first();
    }

    /**
     * @return list<string>
     */
    public static function ready(): array
    {
        return array_values(array_filter(array_keys(self::all()), fn (string $mailer) => self::problem($mailer) === null));
    }

    /** Why this mailbox is resting, if it is. */
    public static function problem(string $mailer): ?string
    {
        return Cache::get("outreach.resting.$mailer");
    }

    public static function rest(string $mailer, string $reason): void
    {
        Cache::put("outreach.resting.$mailer", $reason, now()->addHours(self::REST_HOURS));
    }
}
