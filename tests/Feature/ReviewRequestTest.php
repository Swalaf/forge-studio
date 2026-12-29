<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewCampaign;
use App\Models\ReviewRequest;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ReviewRequestEmail;
use App\Support\LeadOffer;
use App\Support\ReviewSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReviewRequestTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-01 09:00:00');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.example.com']);
        Notification::fake();
        $this->product = Product::create(['author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'SwiftDesk', 'slug' => 'swiftdesk', 'price_cents' => 8500, 'status' => 'live']);
        Setting::put('postal_address', '1 Broad Street, Lagos', 'marketing');
        LeadOffer::forget();
    }

    private function buyer(string $email = 'ada@example.com'): User
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Ada Obi', 'email' => $email]);
        $item = Order::create(['customer_id' => $customer->id, 'status' => 'paid', 'paid_at' => now(), 'total_cents' => 8500])->items()->create(['product_id' => $this->product->id, 'kind' => 'product', 'description' => 'SwiftDesk']);
        License::create(['product_id' => $this->product->id, 'customer_id' => $customer->id, 'order_item_id' => $item->id, 'license_key' => 'K-'.$customer->id, 'license_type' => 'regular', 'status' => 'active']);

        return $customer;
    }

    private function switchOn(): void
    {
        ReviewSettings::put(['requests_enabled' => true, 'requests_enabled_at' => now()->toDateTimeString()]);
    }

    private function runOnDay(int $day): int
    {
        $this->travelTo(now()->parse('2027-01-01 09:30:00')->addDays($day));
        $this->artisan('reviews:request')->assertSuccessful();

        return Notification::sentNotifications() ? count(Notification::sent(Notification::route('mail', 'ada@example.com'), ReviewRequestEmail::class)) : 0;
    }

    public function test_customers_are_asked_after_3_7_and_14_days_and_then_never_again(): void
    {
        $this->buyer('early@example.com');
        $this->travel(1)->minutes();
        $this->switchOn();
        $this->buyer();

        $this->assertSame([0, 0, 1, 1, 2, 2, 3, 3], array_map($this->runOnDay(...), [0, 2, 3, 6, 7, 13, 14, 60]));
        // The customer from before the switch-on is left for a campaign.
        $this->assertSame(['done', 3], [ReviewRequest::sole()->status, ReviewRequest::sole()->sent_count]);
    }

    public function test_nothing_is_sent_while_switched_off(): void
    {
        $this->buyer();
        $this->assertSame(0, $this->runOnDay(5));
        $this->assertDatabaseCount('review_requests', 0);
    }

    public function test_reminders_stop_after_a_review_an_opt_out_or_a_refund(): void
    {
        $this->switchOn();
        $reviewer = $this->buyer('a@example.com');
        $this->buyer('b@example.com');
        $this->buyer('c@example.com');
        $quiet = $this->buyer('d@example.com');
        $this->runOnDay(3);
        Notification::assertSentTimes(ReviewRequestEmail::class, 4);

        $this->actingAs($reviewer)->postJson(route('reviews.store', $this->product), ['rating' => 1, 'body' => 'It did not suit our team'])->assertOk();
        Lead::create(['email' => 'b@example.com', 'origin' => 'unsubscribe', 'unsubscribed_at' => now()]);
        Order::whereHas('customer', fn ($query) => $query->where('email', 'c@example.com'))->update(['status' => 'refunded']);
        $this->actingAs($quiet)->put(route('account.settings.update'), ['name' => 'Ada Obi'])->assertSessionHasNoErrors();
        $this->runOnDay(7);

        Notification::assertSentTimes(ReviewRequestEmail::class, 4);
        $this->assertSame(['reviewed', 'stopped', 'stopped', 'stopped'], ReviewRequest::orderBy('email')->pluck('status')->all());
    }

    public function test_the_personal_link_works_without_signing_in_and_only_when_signed(): void
    {
        $customer = $this->buyer();
        $this->switchOn();
        $request = ReviewRequest::create(['product_id' => $this->product->id, 'customer_id' => $customer->id, 'license_id' => License::sole()->id, 'email' => 'ada@example.com', 'name' => 'Ada Obi', 'status' => 'active']);

        $this->get(route('reviews.invite', $request))->assertForbidden();
        $this->get($request->link())->assertOk()->assertSee('How is SwiftDesk?')->assertSee('noindex');
        $this->postJson($request->link(), ['rating' => 4, 'body' => 'Good, but the setup took a while'])->assertOk();
        $this->postJson($request->link(), ['rating' => 3, 'body' => 'Changed my mind after a week'])->assertOk();

        $review = Review::sole();
        $this->assertSame([3, true, $customer->id, 'pending'], [$review->rating, $review->is_verified, $review->customer_id, $review->status]);
        $this->assertSame('reviewed', $request->refresh()->status);
    }

    public function test_the_email_has_the_link_the_address_and_an_unsubscribe_header(): void
    {
        $request = ReviewRequest::create(['product_id' => $this->product->id, 'email' => 'ada@example.com', 'name' => 'Ada Obi', 'status' => 'active']);
        $mail = (new ReviewRequestEmail($request, 0))->toMail($request);

        $this->assertSame(['How is SwiftDesk working for you?', 'Hi Ada,', $request->link()], [$mail->subject, $mail->greeting, $mail->actionUrl]);
        $this->assertStringContainsString('1 Broad Street, Lagos', (string) $mail->salutation);
        $this->assertStringContainsString('unsubscribe', (string) $mail->salutation);
        $this->assertStringContainsString('SwiftDesk', (string) $mail->render());
    }

    public function test_a_campaign_shows_the_list_first_and_sends_only_after_start(): void
    {
        $this->buyer();
        $this->buyer('gone@example.com')->update(['wants_review_emails' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('admin.review-requests.campaigns.store'), ['name' => 'Old buyers', 'audience' => 'buyers'])->assertSessionHasNoErrors();
        $campaign = ReviewCampaign::sole();
        $this->get(route('admin.review-requests.campaign', $campaign))->assertOk()->assertSee('ada@example.com')->assertDontSee('gone@example.com')->assertSee('Nothing has been sent');
        $this->artisan('reviews:request');
        Notification::assertNothingSent();

        $this->post(route('admin.review-requests.campaigns.start', $campaign))->assertSessionHasNoErrors();
        $this->artisan('reviews:request');
        $this->artisan('reviews:request');
        Notification::assertSentTimes(ReviewRequestEmail::class, 1);
        $this->assertSame('2027-01-05', ReviewRequest::sole()->next_send_at->toDateString());
    }

    public function test_contacts_without_an_email_get_a_whatsapp_link_and_are_not_verified(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = UploadedFile::fake()->createWithContent('c.csv', "Name,WhatsApp,Product\nMusa Bello,+234 803 123 4567,Swift Desk\nNo Code,0803 123 4567,SwiftDesk\nMusa Bello,2348031234567,SwiftDesk\n");
        $form = ['name' => 'WhatsApp', 'audience' => 'contacts', 'file' => $file];
        $this->post(route('admin.review-requests.campaigns.store'), $form)->assertSessionHasErrors('real_customers');
        $this->post(route('admin.review-requests.campaigns.store'), $form + ['real_customers' => 1])->assertSessionHasNoErrors();

        $request = ReviewRequest::sole();
        $this->get(route('admin.review-requests.campaign', $request->campaign))->assertOk()->assertSee('WhatsApp only');
        $this->post(route('admin.review-requests.campaigns.start', $request->campaign))->assertSessionHasNoErrors();
        $this->assertStringStartsWith('https://wa.me/2348031234567?text=Hi%20Musa', $this->post(route('admin.review-requests.whatsapp', $request))->headers->get('Location'));
        $this->artisan('reviews:request');
        Notification::assertNothingSent();

        auth()->logout();
        $this->get($request->link())->assertOk();
        $this->postJson($request->link(), ['rating' => 5, 'body' => 'We use it every day at work'])->assertOk();
        $this->assertSame([false, 'invite'], [Review::sole()->is_verified, Review::sole()->source]);
    }

    public function test_requests_cannot_be_switched_on_before_email_works(): void
    {
        config(['mail.mailers.smtp.host' => 'smtp.your-provider.com']);
        $emails = ReviewSettings::DEFAULTS['emails'];
        $form = ['requests_enabled' => 1, 'request_trigger' => 'purchase', 'days' => [3, 7, 14], 'emails' => $emails];
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->put(route('admin.review-requests.update'), $form)->assertSessionHasErrors('requests_enabled');

        config(['mail.mailers.smtp.host' => 'mail.example.com']);
        $this->put(route('admin.review-requests.update'), ['days' => [7, 3, 14]] + $form)->assertSessionHasErrors();
        $this->put(route('admin.review-requests.update'), ['days' => [2, 5, '']] + $form)->assertSessionHasNoErrors();
        $this->assertSame([true, [2, 5]], [ReviewSettings::get('requests_enabled'), ReviewSettings::get('request_days')]);
    }
}
