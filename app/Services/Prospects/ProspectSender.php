<?php

namespace App\Services\Prospects;

use App\Mail\ProspectEmail;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Support\OutreachMailboxes;
use App\Support\ProspectSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Sends approved messages (or any draft, if the owner switched approval off) slowly: one per run, on weekdays in the office hours
 * of the business's own country, up to the daily limit. A mailbox with a mail error rests while another takes over;
 * with none left, sending stops until the owner looks at it.
 */
class ProspectSender
{
    public function __construct(private ProspectWriter $writer) {}

    public function sendNext(): bool
    {
        if (! ProspectSettings::sending() || ($open = $this->openMarkets()) === [] || $this->sentToday() >= ProspectSettings::dailyLimit()) {
            return false;
        }

        $message = $this->nextApproved($open) ?? $this->approveNext($open);

        if (! $message) {
            return false;
        }

        $prospect = $message->prospect;

        if (Lead::where('email', $prospect->email)->whereNotNull('unsubscribed_at')->exists()) {
            $prospect->update(['status' => 'do_not_contact', 'follow_up_on' => null]);

            return false;
        }

        if (! $this->acceptsMail(Str::after($prospect->email, '@'))) {
            $prospect->update(['status' => 'skipped']);
            $message->forceFill(['approved_at' => null, 'error' => 'This address cannot receive email.'])->save();

            return false;
        }

        // A reminder comes from the same mailbox as the first message, if it can.
        $mailbox = OutreachMailboxes::next($prospect->messages()->whereNotNull('sent_at')->value('mailbox'));

        if (! $mailbox) {
            return false;
        }

        // Claimed before sending, so overlapping runs cannot send the same message twice.
        if (! ProspectMessage::whereKey($message->id)->whereNull('sent_at')->whereNotNull('approved_at')->update(['sent_at' => now(), 'mailbox' => $mailbox, 'error' => null])) {
            return false;
        }

        try {
            Mail::mailer($mailbox)->to($prospect->email)->send(new ProspectEmail($message, OutreachMailboxes::all()[$mailbox]));
        } catch (\Throwable $e) {
            // One address the server refuses must not stop everyone else's messages.
            if ($this->addressRefused($e)) {
                $prospect->update(['status' => 'skipped', 'follow_up_on' => null]);
                ProspectMessage::whereKey($message->id)->update(['sent_at' => null, 'approved_at' => null, 'error' => Str::limit($e->getMessage(), 290)]);

                return false;
            }

            if (array_diff(OutreachMailboxes::ready(), [$mailbox]) !== []) {
                OutreachMailboxes::rest($mailbox, Str::limit($e->getMessage(), 200));
                // The server said no, so it never left and another mailbox can send it.
                $approval = $this->rejectedByServer($e) ? [] : ['approved_at' => null, 'error' => Str::limit($e->getMessage(), 290)];
                ProspectMessage::whereKey($message->id)->update(['sent_at' => null, 'mailbox' => null] + $approval);
                report($e);

                return false;
            }

            // It may have left before the error, so it is not sent again without a new approval.
            ProspectMessage::whereKey($message->id)->update(['sent_at' => null, 'approved_at' => null, 'error' => Str::limit($e->getMessage(), 290)]);
            ProspectSettings::pause('A message to '.$prospect->name.' could not be sent: '.Str::limit($e->getMessage(), 200));
            report($e);

            return false;
        }

        $prospect->update(['status' => 'contacted', 'follow_up_on' => $message->kind === 'pitch' ? today()->addDays((int) config('prospects.follow_up_days')) : null]);
        AuditLog::record('prospect.sent', $prospect, ['kind' => $message->kind]);

        return true;
    }

    /** Only codes that say the recipient's address is wrong. Anything else may be our mailbox. */
    private function addressRefused(\Throwable $e): bool
    {
        return $e instanceof TransportExceptionInterface && preg_match('/\b5\.1\.(1|2|3|6|10)\b/', $e->getMessage()) === 1;
    }

    /** A failed login or a refusal code means nothing was accepted. A dropped connection could mean either. */
    private function rejectedByServer(\Throwable $e): bool
    {
        return $e instanceof TransportExceptionInterface && preg_match('/Failed to authenticate|but got code "[45]\d\d"/', $e->getMessage()) === 1;
    }

    /** @param  list<string>  $markets */
    private function nextApproved(array $markets): ?ProspectMessage
    {
        return $this->pendingIn($markets)->whereNotNull('approved_at')->oldest('approved_at')->oldest('id')->first();
    }

    /**
     * When the owner chose to send without reading each draft. Messages that
     * failed before and pitches on hold still wait for the owner.
     *
     * @param  list<string>  $markets
     */
    private function approveNext(array $markets): ?ProspectMessage
    {
        if (! ProspectSettings::autoApprove()) {
            return null;
        }

        $held = array_keys(array_filter(config('prospects.pitches'), fn (array $pitch) => $pitch['hold'] ?? false));
        $message = $this->pendingIn($markets)->whereNull('approved_at')->whereNull('error')
            ->whereRelation('prospect', fn ($query) => $query->whereNotIn('pitch', $held))->oldest('id')->first();

        if ($message) {
            $message->forceFill(['approved_at' => now()])->save();
            AuditLog::record('prospect.approved', $message->prospect, ['kind' => $message->kind, 'automatic' => true]);
        }

        return $message;
    }

    /** @param  list<string>  $markets */
    private function pendingIn(array $markets): Builder
    {
        return ProspectMessage::pending()->whereRelation('prospect', fn ($query) => $query->whereIn('country', $markets))->with('prospect');
    }

    /** Writes the single reminder for businesses that did not answer. It is approved like any other message. */
    public function draftFollowUps(): int
    {
        $due = Prospect::where('status', 'contacted')->whereDate('follow_up_on', '<=', today())->limit(50)->get();

        foreach ($due as $prospect) {
            $this->writer->followUp($prospect);
            $prospect->update(['follow_up_on' => null]);
        }

        return $due->count();
    }

    public function sentToday(?string $market = null): int
    {
        return ProspectMessage::where('sent_at', '>=', now(config('prospects.timezone'))->startOfDay()->utc())
            ->when($market, fn ($query) => $query->whereRelation('prospect', 'country', $market))->count();
    }

    protected function acceptsMail(string $domain): bool
    {
        return checkdnsrr($domain.'.', 'MX');
    }

    /**
     * Countries where it is office hours now and today's share is not used up.
     *
     * @return list<string>
     */
    private function openMarkets(): array
    {
        return array_keys(array_filter(config('prospects.markets'), function (array $market, string $code) {
            $now = now($market['timezone']);

            return $now->isWeekday() && $now->hour >= config('prospects.send_from_hour') && $now->hour < config('prospects.send_until_hour')
                && $this->sentToday($code) < ProspectSettings::dailyLimitPerMarket();
        }, ARRAY_FILTER_USE_BOTH));
    }
}
