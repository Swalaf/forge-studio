<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\Analytics;
use App\Support\Nav;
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
        $request->validate([
            'google_analytics_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'],
        ], [
            'google_analytics_id.regex' => 'Use the GA4 measurement ID that starts with G- (for example G-AB12CD34EF).',
        ]);

        foreach (array_keys(self::FIELDS) as $key) {
            Setting::put($key, $request->input($key));
        }
        Analytics::forget();
        AuditLog::record('settings.updated');

        return back()->with('status', 'Settings saved.');
    }
}
