<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CallBooked;
use App\Notifications\OwnerCallAlert;
use App\Support\CallSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday, 08:00 in Lagos. With the default hours the first free time is 11:00 there, 10:00 UTC.
        $this->travelTo('2027-01-04 07:00:00');
        Notification::fake();
    }

    private function form(array $changes = []): array
    {
        return array_replace([
            'starts_at' => '2027-01-04 10:00', 'timezone' => 'Asia/Calcutta', 'name' => 'Ada',
            'email' => 'ada@example.com', 'phone' => '+1 (555) 010-9999', 'topic' => 'question',
        ], $changes);
    }

    private function schedule(array $changes): void
    {
        Setting::put(CallSchedule::SETTING, json_encode($changes));
    }

    public function test_a_visitor_books_a_call_and_both_sides_are_told(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->post(route('calls.store'), $this->form());

        $booking = Booking::sole();
        $response->assertRedirect($booking->link());
        $this->assertSame(['2027-01-04 10:00', '15550109999', 30], [$booking->starts_at->format('Y-m-d H:i'), $booking->phone, $booking->minutes]);
        $this->get($booking->link())->assertSee('Monday 4 January 2027, 3:30 PM (Asia/Kolkata time)')->assertSee('+15550109999');
        $this->get($booking->link('calls.calendar'))->assertOk()->assertSee('DTSTART:20270104T100000Z');
        Notification::assertSentOnDemandTimes(CallBooked::class, 1);
        Notification::assertSentTo($admin, OwnerCallAlert::class);
        $this->assertSame(['call', 30], [Lead::sole()->origin, Lead::sole()->score]);
    }

    public function test_an_old_or_unknown_time_zone_never_blocks_a_booking(): void
    {
        $zones = ['Asia/Calcutta' => 'Asia/Kolkata', 'Europe/Kiev' => 'Europe/Kyiv', 'America/New_York' => 'America/New_York', 'Mars/Base' => 'UTC', '' => 'UTC'];

        foreach ($zones as $sent => $used) {
            $this->assertSame($used, CallSchedule::visitorZone($sent));
        }

        $this->post(route('calls.store'), $this->form(['timezone' => 'Mars/Base']))->assertSessionHasNoErrors();
        $this->assertSame('UTC', Booking::sole()->timezone);
    }

    public function test_only_free_times_within_the_hours_can_be_booked(): void
    {
        $times = array_map(fn ($slot) => $slot->format('Y-m-d H:i'), CallSchedule::slots());
        $this->assertSame('2027-01-04 10:00', $times[0]);
        $this->assertContains('2027-01-04 19:30', $times);
        $this->assertNotContains('2027-01-04 20:00', $times);
        $this->assertEmpty(preg_grep('/^2027-01-10/', $times), 'Sunday is a day off');

        foreach (['2027-01-04 09:30', '2027-01-04 10:10', '2027-01-10 12:00', '2027-06-07 12:00'] as $time) {
            $this->post(route('calls.store'), $this->form(['starts_at' => $time]))->assertSessionHasErrors('starts_at');
        }
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_a_time_is_booked_once_and_is_free_again_after_cancelling(): void
    {
        $this->post(route('calls.store'), $this->form());
        $this->post(route('calls.store'), $this->form(['email' => 'bob@example.com']))->assertSessionHasErrors('starts_at');

        $booking = Booking::sole();
        $this->post(route('calls.cancel', $booking))->assertForbidden();
        $this->post($booking->link('calls.cancel'))->assertRedirect($booking->link());
        $this->get($booking->link())->assertSee('This call is cancelled');

        $this->post(route('calls.store'), $this->form(['email' => 'bob@example.com']))->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::upcoming()->count());
    }

    public function test_a_longer_call_length_does_not_overlap_an_earlier_booking(): void
    {
        $this->post(route('calls.store'), $this->form(['starts_at' => '2027-01-04 11:30']));

        $this->schedule(['minutes' => 60]);

        $times = array_map(fn ($slot) => $slot->format('Y-m-d H:i'), CallSchedule::slots());
        $this->assertNotContains('2027-01-04 11:00', $times);
        $this->assertContains('2027-01-04 12:00', $times);
    }

    public function test_one_person_cannot_fill_the_calendar(): void
    {
        $this->post(route('calls.store'), $this->form());
        $this->post(route('calls.store'), $this->form(['starts_at' => '2027-01-04 11:00']));
        $this->post(route('calls.store'), $this->form(['starts_at' => '2027-01-04 12:00']))->assertSessionHasErrors('email');

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_the_number_needs_a_country_code_unless_there_is_a_meeting_link(): void
    {
        $this->post(route('calls.store'), $this->form(['phone' => '0803 123 4567']))->assertSessionHasErrors('phone');
        $this->post(route('calls.store'), $this->form(['phone' => '']))->assertSessionHasErrors('phone');

        $this->schedule(['meeting_url' => 'https://meet.google.com/abc']);

        $this->post(route('calls.store'), $this->form(['phone' => '']))->assertSessionHasNoErrors();
        $this->get(Booking::sole()->link())->assertSee('https://meet.google.com/abc');
    }

    public function test_bots_and_a_closed_calendar_book_nothing(): void
    {
        $this->post(route('calls.store'), $this->form(['website' => 'https://spam.example']))->assertRedirect(route('home'));

        $this->schedule(['enabled' => false]);
        $this->get(route('calls.create'))->assertOk()->assertSee('There are no free times right now');
        $this->post(route('calls.store'), $this->form())->assertNotFound();

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_a_booking_cannot_be_opened_without_its_personal_link(): void
    {
        $this->post(route('calls.store'), $this->form());

        $this->get(route('calls.show', Booking::sole()))->assertForbidden();
        $this->get(route('calls.calendar', Booking::sole()))->assertForbidden();
    }

    public function test_each_call_gets_one_reminder(): void
    {
        $this->post(route('calls.store'), $this->form());
        $this->artisan('calls:remind')->expectsOutput('0 reminders sent.');

        $this->travelTo('2027-01-04 09:05:00');
        $this->artisan('calls:remind')->expectsOutput('1 reminders sent.');
        $this->artisan('calls:remind')->expectsOutput('0 reminders sent.');

        Notification::assertSentOnDemand(CallBooked::class, fn (CallBooked $email) => $email->reminder);
    }

    public function test_admin_sets_the_hours_and_closes_calls(): void
    {
        $this->post(route('calls.store'), $this->form());
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $hours = ['enabled' => '1', 'timezone' => 'Europe/London', 'days' => ['2'], 'from' => '09:00', 'until' => '10:00', 'minutes' => 60, 'notice_hours' => 0, 'days_ahead' => 7];

        $this->put(route('admin.calls.settings'), ['until' => '08:00'] + $hours)->assertSessionHasErrors('until');
        $this->put(route('admin.calls.settings'), $hours)->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-05 09:00'], array_map(fn ($slot) => $slot->format('Y-m-d H:i'), CallSchedule::slots()));

        $this->get(route('admin.calls.index'))->assertOk()->assertSee('ada@example.com');
        $this->put(route('admin.calls.update', Booking::sole()), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', null], [Booking::sole()->status, Booking::sole()->slot_key]);
    }

    public function test_calls_are_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('admin.calls.index'))->assertForbidden();
    }
}
