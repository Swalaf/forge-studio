<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EmailStep;
use App\Models\Setting;
use App\Notifications\SequenceEmail;
use App\Support\LeadOffer;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class EmailController extends Controller
{
    public function index(): View
    {
        return view('admin.emails', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('emails'),
            'offer' => LeadOffer::all(),
            'steps' => EmailStep::withCount('sends')->orderBy('id')->get(),
        ]);
    }

    public function updateOffer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lead_offer_title' => ['nullable', 'required_with:lead_offer_enabled', 'string', 'max:80'],
            'lead_offer_text' => ['nullable', 'string', 'max:300'],
            'lead_offer_reward' => ['nullable', 'string', 'max:500'],
            'postal_address' => ['nullable', 'string', 'max:300'],
        ], ['lead_offer_title.required_with' => 'Give the offer a headline before switching it on.']);

        $data['lead_offer_enabled'] = $request->boolean('lead_offer_enabled') ? '1' : '0';
        foreach (LeadOffer::FIELDS as $key) {
            Setting::put($key, $data[$key] ?? null, 'marketing');
        }
        LeadOffer::forget();
        AuditLog::record('lead_offer.updated', null, ['enabled' => $data['lead_offer_enabled'] === '1']);

        return back()->with('status', 'Saved.');
    }

    public function updateStep(Request $request, EmailStep $step): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'button' => ['required', 'string', 'max:60'],
            'delay_hours' => ['required', 'integer', 'min:1', 'max:8760'],
        ]);
        $enable = $request->boolean('is_enabled');

        if ($enable && ! LeadOffer::postalAddress()) {
            return back()->withErrors(['is_enabled' => 'Add your business postal address first. Marketing emails must show one by law in many countries.']);
        }

        $step->update($data + ['is_enabled' => $enable]);
        AuditLog::record('email_step.updated', $step, ['key' => $step->key, 'enabled' => $enable]);

        return back()->with('status', '"'.$step->subject.'" saved'.($enable ? ' and switched on.' : ', and is switched off.'));
    }

    /** Sends the saved version to the signed-in admin only. */
    public function test(Request $request, EmailStep $step): RedirectResponse
    {
        $email = $request->user()->email;
        $values = ['name' => 'there', 'product' => 'Example Script', 'suggestion' => 'Another Script'];
        Notification::route('mail', $email)->notify(new SequenceEmail($step->key, $email, $values, route('market.browse')));

        return back()->with('status', 'Test sent to '.$email.'.');
    }
}
