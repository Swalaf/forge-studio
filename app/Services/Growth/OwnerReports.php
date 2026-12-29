<?php

namespace App\Services\Growth;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\UrgentAlerts;
use App\Notifications\WeeklyReport;

/** Emails to the one admin who asked for them. */
class OwnerReports
{
    public const RECIPIENT_SETTING = 'report_admin_id';

    private const SENT_ALERTS_SETTING = 'alerts_emailed';

    public function __construct(private CommandCentre $centre) {}

    public function recipient(): ?User
    {
        return User::where('role', 'admin')->find((int) Setting::get(self::RECIPIENT_SETTING));
    }

    public function sendWeekly(User $admin): void
    {
        $admin->notify(new WeeklyReport($this->centre->goal(), $this->centre->week(), $this->centre->topSources(), $this->centre->alerts(), $this->centre->waiting()));
    }

    /** Sends each urgent problem once, and again only if it comes back after being solved. */
    public function sendNewAlerts(): int
    {
        $admin = $this->recipient();

        if (! $admin) {
            return 0;
        }

        $urgent = collect($this->centre->alerts())->where('urgent', true);
        $known = json_decode((string) Setting::get(self::SENT_ALERTS_SETTING, '[]'), true) ?: [];
        $new = $urgent->whereNotIn('key', $known)->values();

        if ($new->isNotEmpty()) {
            $admin->notify(new UrgentAlerts($new->all()));
        }
        Setting::put(self::SENT_ALERTS_SETTING, $urgent->pluck('key')->toJson(), 'marketing');

        return $new->count();
    }
}
