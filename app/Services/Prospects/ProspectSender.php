<?php

namespace App\Services\Prospects;

use App\Mail\ProspectEmail;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Support\ProspectSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sends approved messages slowly: one per run, on weekdays in the office hours
 * of the business's own country, up to the daily limit. A mail error stops sending until the owner looks at it.
 */
class ProspectSender
{
    public function __construct(private ProspectWriter $writer) {}

    public function sendNext(): bool
    {
        if (! ProspectSettings::sending() || ($open = $this->openMarkets()) === [] || $this->sentToday() >= ProspectSettings::dailyLimit()) {
            return false;
        }

        $message = ProspectMessage::pending()->whereNotNull('approved_at')->whereRelation('prospect', fn ($query) => $query->whereIn('country', $open))->with('prospect')->oldest('approved_at')->oldest('id')->first();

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

        // Claimed before sending, so overlapping runs cannot send the same message twice.
        if (! ProspectMessage::whereKey($message->id)->whereNull('sent_at')->whereNotNull('approved_at')->update(['sent_at' => now(), 'error' => null])) {
            return false;
        }

        try {
            Mail::mailer('outreach')->to($prospect->email)->send(new ProspectEmail($message));
        } catch (\Throwable $e) {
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

    /** Writes the single reminder for businesses that did not answer. It waits for approval too. */
    public function draftFollowUps(): int
    {
        $due = Prospect::where('status', 'contacted')->whereDate('follow_up_on', '<=', today())->limit(50)->get();

        foreach ($due as $prospect) {
            $this->writer->followUp($prospect);
            $prospect->update(['follow_up_on' => null]);
        }

        return $due->count();
    }

    public function sentToday(): int
    {
        return ProspectMessage::where('sent_at', '>=', now(config('prospects.timezone'))->startOfDay()->utc())->count();
    }

    protected function acceptsMail(string $domain): bool
    {
        return checkdnsrr($domain.'.', 'MX');
    }

    /**
     * Countries where it is office hours now.
     *
     * @return list<string>
     */
    private function openMarkets(): array
    {
        return array_keys(array_filter(config('prospects.markets'), function (array $market) {
            $now = now($market['timezone']);

            return $now->isWeekday() && $now->hour >= config('prospects.send_from_hour') && $now->hour < config('prospects.send_until_hour');
        }));
    }
}
