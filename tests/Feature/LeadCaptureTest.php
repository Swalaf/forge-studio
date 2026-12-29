<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Order;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ConfirmSubscription;
use App\Notifications\SequenceEmail;
use App\Support\LeadOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LeadCaptureTest extends TestCase
{
    use RefreshDatabase;

    private function enableOffer(): void
    {
        foreach (['lead_offer_enabled' => '1', 'lead_offer_title' => '10% off your first script', 'lead_offer_reward' => 'Your code is WELCOME10'] as $key => $value) {
            Setting::put($key, $value);
        }
        LeadOffer::forget();
        Notification::fake();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_offer_is_hidden_and_closed_until_switched_on(): void
    {
        $this->get('/')->assertDontSee('id="lead-offer"', false);

        $this->post(route('subscribe.store'), ['email' => 'ada@example.com'])->assertNotFound();
    }

    public function test_subscribing_needs_a_click_in_the_confirmation_email(): void
    {
        $this->enableOffer();
        $this->get('/?utm_source=youtube&utm_medium=video')->assertSee('10% off your first script');

        $this->postJson(route('subscribe.store'), ['email' => ' Ada@Example.com '])->assertOk();
        $this->postJson(route('subscribe.store'), ['email' => 'ada@example.com'])->assertOk();

        $lead = Lead::sole();
        $this->assertSame(['ada@example.com', 'youtube', false], [$lead->email, $lead->traffic_source, $lead->isSubscribed()]);
        Notification::assertSentOnDemandTimes(ConfirmSubscription::class, 1);

        $this->get(route('subscribe.confirm', $lead))->assertForbidden();
        $this->get(URL::temporarySignedRoute('subscribe.confirm', now()->addDay(), ['lead' => $lead->id]))->assertSee('Your code is WELCOME10');
        $this->assertTrue($lead->refresh()->isSubscribed());
    }

    public function test_form_filling_bots_are_ignored(): void
    {
        $this->enableOffer();

        $this->postJson(route('subscribe.store'), ['email' => 'bot@example.com', 'website' => 'https://spam.example'])->assertOk();

        $this->assertDatabaseCount('leads', 0);
        Notification::assertNothingSent();
    }

    public function test_unsubscribe_link_works_without_an_account_and_cannot_be_forged(): void
    {
        $url = SequenceEmail::unsubscribeUrl('ada@example.com');

        $this->get($url)->assertSee('Stop these emails?');
        $this->assertDatabaseCount('leads', 0);

        $this->post(route('unsubscribe', ['email' => 'someone@example.com']))->assertForbidden();
        $this->post($url)->assertSee('unsubscribed');
        $this->assertNotNull(Lead::sole()->unsubscribed_at);
    }

    public function test_sign_up_becomes_a_lead_and_marketing_email_is_opt_in(): void
    {
        Notification::fake();
        $form = ['name' => 'Ada', 'password' => 'long-password', 'intended_role' => 'customer', 'terms' => '1'];

        $this->post(route('register'), $form + ['email' => 'quiet@example.com']);
        Notification::assertNothingSent();
        auth()->logout();

        $this->post(route('register'), $form + ['email' => 'keen@example.com', 'marketing' => '1']);
        Notification::assertSentOnDemandTimes(ConfirmSubscription::class, 1);
        $this->assertSame(0, Lead::subscribed()->count());
        $this->assertSame(2, Lead::where('origin', 'signup')->count());
    }

    public function test_enquiry_raises_the_score(): void
    {
        $this->post(route('hire-us.store'), ['project_type' => 'custom_build', 'message' => 'Hello', 'contact_name' => 'Ada', 'contact_email' => 'ada@example.com']);

        $this->assertDatabaseHas('leads', ['email' => 'ada@example.com', 'origin' => 'enquiry', 'score' => 30]);
    }

    public function test_import_adds_existing_people_once(): void
    {
        $buyer = User::factory()->create(['role' => 'customer', 'email' => 'Buyer@example.com', 'created_at' => '2026-01-05 00:00:00']);
        Order::create(['customer_id' => $buyer->id, 'status' => 'paid', 'total_cents' => 100]);
        User::factory()->create(['role' => 'author']);
        ServiceRequest::create(['contact_email' => 'ada@example.com', 'project_type' => 'custom_build', 'message' => 'Hi']);

        $this->artisan('leads:import')->expectsOutput('Added 2 leads.');
        $this->artisan('leads:import')->expectsOutput('Added 0 leads.');

        $lead = Lead::where('email', 'buyer@example.com')->sole();
        $this->assertSame(['customer', 60, '2026-01-05'], [$lead->status, $lead->score, $lead->created_at->toDateString()]);
    }

    public function test_admin_filters_updates_and_exports_leads(): void
    {
        $lead = Lead::create(['email' => 'ada@example.com', 'name' => '=HYPERLINK("x")', 'origin' => 'offer']);
        Lead::create(['email' => 'bob@example.com', 'origin' => 'offer']);
        $this->actingAs($this->admin());

        $this->put(route('admin.leads.update', $lead), ['status' => 'qualified', 'tags' => 'YouTube, agency,', 'notes' => 'Call Monday'])->assertSessionHasNoErrors();
        $this->assertSame(['youtube', 'agency'], $lead->refresh()->tags);

        $this->get(route('admin.leads.index', ['tag' => 'agency']))->assertSee('ada@example.com')->assertDontSee('bob@example.com');
        $this->get(route('admin.leads.show', $lead))->assertSee('Call Monday');
        $this->assertStringContainsString("'=HYPERLINK", $this->get(route('admin.leads.export'))->streamedContent());
    }

    public function test_leads_are_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']));

        $this->get(route('admin.leads.export'))->assertForbidden();
        $this->get(route('admin.emails.index'))->assertForbidden();
    }
}
