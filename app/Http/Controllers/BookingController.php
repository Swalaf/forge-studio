<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Product;
use App\Models\User;
use App\Notifications\CallBooked;
use App\Notifications\OwnerCallAlert;
use App\Services\Leads\LeadRecorder;
use App\Support\CallSchedule;
use App\Support\TrafficSource;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookingController extends Controller
{
    /** Keeps one person from filling the calendar. */
    private const MAX_UPCOMING = 2;

    private const SLOT_GONE = 'That time has just been taken. Please pick another one.';

    public function create(Request $request): View
    {
        return view('calls.create', [
            'open' => CallSchedule::isOpen(),
            'slots' => CallSchedule::slots(),
            'schedule' => CallSchedule::all(),
            'products' => Product::software()->live()->orderBy('title')->get(['id', 'title', 'slug']),
            'selected' => $request->string('script')->value(),
            'topic' => $request->string('topic')->value(),
        ]);
    }

    public function store(Request $request, LeadRecorder $leads): RedirectResponse
    {
        $schedule = CallSchedule::all();
        abort_unless($schedule['enabled'], 404);
        $request->merge(['phone' => preg_replace('/[^\d+]+/', '', (string) $request->input('phone')) ?: null]);

        $data = $request->validate([
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => [Rule::requiredIf(blank($schedule['meeting_url'])), 'nullable', 'regex:/^\+?[1-9]\d{7,14}$/'],
            'topic' => ['required', Rule::in(array_keys(Booking::TOPICS))],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('status', 'live')],
            'message' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string'],
        ], [
            'starts_at.required' => 'Pick a day and time for the call.',
            'phone.required' => 'Add your WhatsApp number, so we can call you.',
            'phone.regex' => 'Write your number with its country code, such as +1 555 010 9999.',
        ]);

        // People never see the "website" box; only form-filling bots complete it.
        if (filled($data['website'] ?? null)) {
            return redirect()->route('home');
        }

        $startsAt = Carbon::createFromFormat('Y-m-d H:i', $data['starts_at'], 'UTC')->startOfMinute();

        if (! collect(CallSchedule::slots())->contains(fn (Carbon $slot) => $slot->equalTo($startsAt))) {
            return back()->withInput()->withErrors(['starts_at' => self::SLOT_GONE]);
        }

        if (Booking::upcoming()->where('email', $data['email'])->count() >= self::MAX_UPCOMING) {
            return back()->withInput()->withErrors(['email' => 'You already have '.self::MAX_UPCOMING.' calls booked. Cancel one first, using the link in its email.']);
        }

        try {
            $booking = Booking::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => isset($data['phone']) ? ltrim($data['phone'], '+') : null,
                'topic' => $data['topic'],
                'product_id' => $data['product_id'] ?? null,
                'message' => $data['message'] ?? null,
                'starts_at' => $startsAt,
                'minutes' => $schedule['minutes'],
                'timezone' => CallSchedule::visitorZone($data['timezone'] ?? ''),
                'meeting_url' => $schedule['meeting_url'],
                'slot_key' => Booking::slotKey($startsAt),
            ] + TrafficSource::attributes($request));
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['starts_at' => self::SLOT_GONE]);
        }

        // The call is booked whether or not the emails go out.
        rescue(function () use ($booking): void {
            Notification::route('mail', $booking->email)->notify(new CallBooked($booking));
            Notification::send(User::where('role', 'admin')->get(), new OwnerCallAlert($booking, 'booked'));
        });
        $leads->recordSafely($booking->email, 'call', $booking->name, $request->user(), TrafficSource::attributes($request));

        return redirect($booking->link())->with('ga_event', ['generate_lead', ['lead_type' => 'call']]);
    }

    public function show(Booking $booking): View
    {
        return view('calls.show', ['booking' => $booking->load('product')]);
    }

    public function calendar(Booking $booking): Response
    {
        return response($booking->calendarFile(), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="call.ics"',
        ]);
    }

    public function cancel(Booking $booking): RedirectResponse
    {
        if ($booking->canBeCancelled()) {
            $booking->cancel();
            rescue(fn () => Notification::send(User::where('role', 'admin')->get(), new OwnerCallAlert($booking, 'cancelled')));
        }

        return redirect($booking->link());
    }
}
