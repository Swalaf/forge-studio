<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\OutreachContact;
use App\Models\Prospect;
use App\Notifications\ConfirmSubscription;
use App\Services\Leads\LeadRecorder;
use App\Support\LeadOffer;
use App\Support\TrafficSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    private const RESEND_AFTER_MINUTES = 10;

    public function __construct(private LeadRecorder $leads) {}

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless(LeadOffer::isEnabled(), 404);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'website' => ['nullable', 'string'],
        ]);

        // People never see the "website" box; only form-filling bots complete it.
        if (blank($data['website'] ?? null)) {
            $lead = $this->leads->record($data['email'], 'offer', source: TrafficSource::attributes($request));
            self::sendConfirmation($lead);
        }

        $message = 'Check your inbox and click the link to confirm your email.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('status', $message);
    }

    public static function sendConfirmation(Lead $lead): void
    {
        if ($lead->confirmation_sent_at?->gt(now()->subMinutes(self::RESEND_AFTER_MINUTES))) {
            return;
        }

        $lead->update(['confirmation_sent_at' => now()]);
        Notification::route('mail', $lead->email)->notify(new ConfirmSubscription($lead->id));
    }

    public function confirm(Lead $lead): View
    {
        if (! $lead->isSubscribed()) {
            $lead->fill(['confirmed_at' => now(), 'unsubscribed_at' => null, 'last_activity_at' => now()]);
            $this->leads->refresh($lead);
        }

        return view('leads.confirmed', ['reward' => LeadOffer::isEnabled() ? LeadOffer::get('lead_offer_reward') : '']);
    }

    /** Opening the link only shows a button, because mail scanners open every link. */
    public function unsubscribePage(Request $request): View
    {
        return view('leads.unsubscribe', ['email' => (string) $request->query('email'), 'done' => false]);
    }

    /** Also called directly by Gmail and others for one-click unsubscribe. */
    public function unsubscribe(Request $request): View
    {
        $email = Lead::normalizeEmail((string) $request->query('email'));
        Lead::updateOrCreate(['email' => $email], ['unsubscribed_at' => now()] + (Lead::where('email', $email)->exists() ? [] : ['origin' => 'unsubscribe']));
        // The same address may also be on our own contact lists.
        Prospect::where('email', $email)->update(['status' => 'do_not_contact', 'follow_up_on' => null]);
        OutreachContact::where('email', $email)->update(['status' => 'do_not_contact', 'follow_up_on' => null]);

        return view('leads.unsubscribe', ['email' => $email, 'done' => true]);
    }
}
