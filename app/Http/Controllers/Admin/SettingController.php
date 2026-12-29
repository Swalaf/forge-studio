<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\Analytics;
use App\Support\Contact;
use App\Support\Nav;
use App\Support\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    private const FIELDS = [
        'site_name' => 'Site name',
        'support_email' => 'Support email',
        'default_commission_pct' => 'Default author commission (%)',
        'payout_threshold_cents' => 'Minimum payout amount (cents)',
        'google_analytics_id' => 'Google Analytics measurement ID',
        'google_site_verification' => 'Google Search Console verification code',
        'bing_site_verification' => 'Bing Webmaster Tools verification code',
        'whatsapp_number' => 'WhatsApp number for enquiries',
    ];

    public function edit(): View
    {
        $values = collect(self::FIELDS)->keys()->mapWithKeys(fn ($key) => [$key => Setting::get($key)]);

        return view('admin.settings', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('settings'),
            'fields' => self::FIELDS, 'values' => $values,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['google_analytics_id' => strtoupper(trim((string) $request->input('google_analytics_id'))) ?: null]);
        $wa = trim((string) $request->input('whatsapp_number'));
        $request->merge(['whatsapp_number' => $wa === '' ? null : (Contact::normalize($wa) ?? $wa)]);
        $verification = trim((string) $request->input('google_site_verification'));
        $request->merge(['google_site_verification' => $verification === '' ? null : (Seo::cleanVerification($verification) ?? $verification)]);
        $bing = trim((string) $request->input('bing_site_verification'));
        $request->merge(['bing_site_verification' => $bing === '' ? null : (Seo::cleanVerification($bing) ?? $bing)]);
        $request->validate([
            'bing_site_verification' => ['nullable', 'regex:/^[A-Za-z0-9_\-]{10,100}$/'],
            'google_analytics_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'],
            'google_site_verification' => ['nullable', 'regex:/^[A-Za-z0-9_\-]{10,100}$/'],
            'whatsapp_number' => ['nullable', 'regex:/^\d{8,15}$/'],
        ], [
            'whatsapp_number.regex' => 'Enter a WhatsApp number such as 09017317245 or 2349017317245.',
            'bing_site_verification.regex' => 'Paste the meta tag Bing Webmaster Tools gives you, or just the code inside content="…".',
            'google_site_verification.regex' => 'Paste the HTML tag Google Search Console gives you, or just the code inside content="…".',
            'google_analytics_id.regex' => 'Use the GA4 measurement ID that starts with G- (for example G-AB12CD34EF).',
        ]);

        foreach (array_keys(self::FIELDS) as $key) {
            Setting::put($key, $request->input($key));
        }
        Analytics::forget();
        Seo::forget();
        Contact::forget();
        AuditLog::record('settings.updated');

        return back()->with('status', 'Settings saved.');
    }
}
