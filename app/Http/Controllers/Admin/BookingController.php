<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Setting;
use App\Support\CallSchedule;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(): View
    {
        return view('admin.calls', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('calls'),
            'upcoming' => Booking::upcoming()->with('product')->orderBy('starts_at')->get(),
            'past' => Booking::with('product')->where(fn ($q) => $q->where('status', '!=', 'booked')->orWhere('starts_at', '<=', now()))
                ->latest('starts_at')->paginate(20),
            'schedule' => CallSchedule::all(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'timezone' => ['required', 'timezone:all'],
            'days' => ['required', 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'from' => ['required', 'date_format:H:i'],
            'until' => ['required', 'date_format:H:i', 'after:from'],
            'minutes' => ['required', Rule::in([15, 30, 45, 60])],
            'notice_hours' => ['required', 'integer', 'between:0,168'],
            'days_ahead' => ['required', 'integer', 'between:1,60'],
            'meeting_url' => ['nullable', 'url:https', 'max:255'],
        ], ['days.required' => 'Pick at least one day.', 'until.after' => 'The last hour must be later than the first.']);

        Setting::put(CallSchedule::SETTING, json_encode([
            'enabled' => $request->boolean('enabled'),
            'timezone' => $data['timezone'],
            'days' => array_map(intval(...), array_values($data['days'])),
            'from' => $data['from'],
            'until' => $data['until'],
            'minutes' => (int) $data['minutes'],
            'notice_hours' => (int) $data['notice_hours'],
            'days_ahead' => (int) $data['days_ahead'],
            'meeting_url' => $data['meeting_url'] ?? null,
        ]));
        AuditLog::record('calls.settings_updated');

        return back()->with('status', $request->boolean('enabled') ? 'Saved. Visitors can book calls.' : 'Saved. Booking is switched off.');
    }

    /** The visitor is not emailed about this, so a cancelled call needs a message from you. */
    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', 'in:done,missed,cancelled']])['status'];

        $status === 'cancelled' ? $booking->cancel() : $booking->update(['status' => $status]);
        AuditLog::record('call.'.$status, $booking);

        return back()->with('status', $status === 'cancelled' ? 'Cancelled. Let '.$booking->name.' know on WhatsApp or by email.' : 'Saved.');
    }
}
