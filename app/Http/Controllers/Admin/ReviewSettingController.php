<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Reviews\MarketplaceStats;
use App\Services\Reviews\ReviewStats;
use App\Support\Nav;
use App\Support\ReviewSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ReviewSettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.reviews.settings', $this->page('review-settings') + ['config' => ReviewSettings::all()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'badges_per_card' => ['required', 'integer', 'between:0,3'],
            'youtube_url' => ['nullable', 'url:https', 'max:200', 'regex:#^https://(www\.)?youtube\.com/#'],
            'badges' => ['array:'.implode(',', array_keys(MarketplaceStats::BADGES))],
            'badges.*.min' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
            'badges.*.days' => ['sometimes', 'required', 'integer', 'min:1', 'max:365'],
            'badges.*.rating' => ['sometimes', 'required', 'numeric', 'between:1,5'],
        ], ['youtube_url.regex' => 'Use the full address of your YouTube channel.']);

        $badges = [];
        foreach (ReviewSettings::DEFAULTS['badges'] as $key => $rule) {
            $badges[$key] = ['on' => $request->boolean("badges.{$key}.on")];
            foreach (array_diff(array_keys($rule), ['on']) as $field) {
                $value = $data['badges'][$key][$field] ?? $rule[$field];
                $badges[$key][$field] = $field === 'rating' ? (float) $value : (int) $value;
            }
        }

        ReviewSettings::put([
            'auto_publish' => $request->boolean('auto_publish'),
            'count_imported' => $request->boolean('count_imported'),
            'show_testimonials' => $request->boolean('show_testimonials'),
            'show_developers' => $request->boolean('show_developers'),
            'youtube_url' => $data['youtube_url'] ?? '',
            'badges_per_card' => (int) $data['badges_per_card'],
            'badges' => $badges,
        ]);
        ReviewStats::refreshAll();
        Cache::memo()->forget(MarketplaceStats::CACHE_KEY);
        AuditLog::record('review_settings.updated', null, $request->only('auto_publish', 'count_imported', 'show_testimonials', 'show_developers'));

        return back()->with('status', 'Settings saved.');
    }

    public function sales(): View
    {
        return view('admin.reviews.sales', $this->page('sales-figures') + ['rows' => MarketplaceStats::reconciliation(), 'total' => MarketplaceStats::totalSales()]);
    }

    /** @return array<string, mixed> */
    private function page(string $active): array
    {
        return ['dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin($active)];
    }
}
