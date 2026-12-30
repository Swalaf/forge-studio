<?php

namespace Tests\Feature;

use App\Mail\ProspectEmail;
use App\Models\Coupon;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\SequenceEmail;
use App\Services\Growth\CommandCentre;
use App\Services\Prospects\ProspectSender;
use App\Services\Prospects\ProspectWriter;
use App\Support\Contact;
use App\Support\LeadOffer;
use App\Support\OutreachMailboxes;
use App\Support\ProspectSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ProspectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->useMarket('NG');
        // A Tuesday, 11:00 in Lagos.
        $this->travelTo('2027-01-05 10:00:00');
        // Tests must not depend on DNS.
        $this->app->bind(ProspectSender::class, fn ($app) => new class($app->make(ProspectWriter::class)) extends ProspectSender
        {
            protected function acceptsMail(string $domain): bool
            {
                return $domain !== 'dead.example';
            }
        });
    }

    /** Searches take turns between countries, so most tests look at one. */
    private function useMarket(string ...$codes): void
    {
        static $all;
        $all ??= config('prospects.markets');
        config(['prospects.markets' => array_intersect_key($all, array_flip($codes))]);
    }

    private function product(string $title): Product
    {
        return Product::create(['author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => $title, 'slug' => strtolower($title), 'price_cents' => 2000, 'status' => 'live', 'demo_url' => 'https://demo.example']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /** @param  list<array<string, string>>  $places */
    private function find(array $places): void
    {
        Http::fake(['*' => Http::response(['elements' => array_map(fn (array $tags, int $id) => ['type' => 'node', 'id' => $id + 1, 'tags' => $tags], $places, array_keys($places))])]);
        $this->artisan('prospects:find', ['--now' => true])->assertSuccessful();
    }

    private function shop(string $email = 'info@bright.example'): Prospect
    {
        $this->find([['name' => 'Bright Foods', 'shop' => 'supermarket', 'email' => $email]]);

        return Prospect::where('email', $email)->sole();
    }

    private function switchOn(int $limit = 10): void
    {
        config(['mail.mailers.outreach.host' => 'mail.example', 'mail.outreach_from' => 'hello@outreach.example']);
        Setting::put('postal_address', '1 Market Road, Lagos');
        LeadOffer::forget();
        $this->actingAs($this->admin())->put(route('admin.prospects.settings'), ['send_enabled' => 1, 'daily_limit' => $limit])->assertSessionHasNoErrors();
    }

    private function approve(Prospect $prospect): void
    {
        $this->actingAs($this->admin())->post(route('admin.prospects.approve'), ['messages' => $prospect->messages()->pluck('id')->all()])->assertSessionHasNoErrors();
    }

    public function test_it_drafts_one_matching_message_per_business_and_contacts_nobody(): void
    {
        $this->find([
            ['name' => 'Bright Foods', 'shop' => 'supermarket', 'email' => ' Info@Bright.example; second@bright.example', 'website' => 'javascript:alert(1)'],
            ['name' => 'Bright Foods 2', 'shop' => 'supermarket', 'contact:email' => 'info@bright.example'],
            ['name' => 'Coin Cafe', 'amenity' => 'restaurant', 'payment:bitcoin' => 'yes', 'email' => 'coin@cafe.example'],
            ['name' => 'Embassy', 'office' => 'diplomatic', 'email' => 'visa@embassy.example'],
            ['name' => 'Bad address', 'shop' => 'supermarket', 'email' => 'not-an-email'],
            ['shop' => 'supermarket', 'email' => 'noname@bright.example'],
        ]);

        $this->assertSame(['info@bright.example' => 'springhire', 'coin@cafe.example' => 'swiftaza'], Prospect::pluck('app', 'email')->all());
        $this->assertNull(Prospect::first()->website);
        $this->assertStringContainsString('Does Bright Foods ever need a driver', ProspectMessage::first()->body);
        $this->assertSame(0, ProspectMessage::whereNotNull('approved_at')->count());
        Mail::assertNothingOutgoing();
    }

    public function test_known_people_are_never_added(): void
    {
        Lead::create(['email' => 'left@example.com', 'origin' => 'unsubscribe', 'unsubscribed_at' => now()]);
        User::factory()->create(['email' => 'buyer@example.com']);
        $this->find([['name' => 'A', 'shop' => 'supermarket', 'email' => 'left@example.com'], ['name' => 'B', 'shop' => 'supermarket', 'email' => 'buyer@example.com']]);

        $this->assertSame(0, Prospect::count());
    }

    public function test_a_script_is_only_pitched_while_it_is_on_sale_and_at_its_real_price(): void
    {
        $school = ['name' => 'Hope School', 'amenity' => 'school', 'email' => 'office@hope.example'];
        $this->find([$school]);
        $this->assertSame(0, Prospect::count());

        $this->product('SwiftLms');
        $this->find([$school]);
        $this->assertStringContainsString('You pay $20 once', ProspectMessage::sole()->body);
        $this->assertStringContainsString('/market/swiftlms?utm_source=outreach', ProspectMessage::sole()->body);
    }

    public function test_the_daily_search_stays_off_until_switched_on_and_a_busy_source_is_not_an_empty_one(): void
    {
        Http::fake(['*' => Http::response(['elements' => [], 'remark' => 'runtime error'])]);
        $this->artisan('prospects:find')->assertSuccessful();
        Http::assertNothingSent();

        Setting::put(ProspectSettings::FIND, '1');
        $this->artisan('prospects:find')->assertFailed();
    }

    public function test_each_country_only_gets_the_pitches_meant_for_it(): void
    {
        $this->product('SwiftDesk');
        $this->useMarket('US');
        $this->find([
            ['name' => 'Corner Store', 'shop' => 'supermarket', 'email' => 'a@store.example'],
            ['name' => 'Smile Dental', 'amenity' => 'dentist', 'email' => 'b@dental.example'],
            ['name' => 'Chain Hotel', 'tourism' => 'hotel', 'brand' => 'Chain', 'email' => 'c@chain.example'],
            ['name' => 'Lake Inn', 'tourism' => 'hotel', 'email' => 'd@lake.example'],
            ['name' => 'Pixel Studio', 'office' => 'it', 'email' => 'e@pixel.example'],
        ]);

        $this->assertSame(['d@lake.example' => 'swiftforge-desk', 'e@pixel.example' => 'swiftforge-agency'], Prospect::where('country', 'US')->pluck('pitch', 'email')->all());
    }

    public function test_worldwide_emails_offer_the_demo_and_whatsapp(): void
    {
        Setting::put(Contact::SETTING, '2348000000000');
        Contact::forget();
        $this->product('SwiftDesk');
        $this->useMarket('IN');
        $this->find([['name' => 'Lake Inn', 'tourism' => 'hotel', 'email' => 'd@lake.example']]);

        $body = ProspectMessage::sole()->body;
        $this->assertStringContainsString('Try the live demo free: https://demo.example', $body);
        $this->assertStringContainsString('https://wa.me/2348000000000', $body);
    }

    public function test_the_discount_is_only_promised_while_it_runs(): void
    {
        $this->product('SwiftDesk');
        $this->find([['name' => 'Lake Inn', 'tourism' => 'hotel', 'email' => 'd@lake.example']]);
        $coupon = Coupon::create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10, 'first_purchase_only' => true, 'is_advertised' => true]);
        config(['mail.outreach_from' => 'hello@outreach.example']);
        $mail = fn () => new ProspectEmail(ProspectMessage::sole(), 'hello@outreach.example');

        $mail()->assertSeeInText('10% off your first script with code WELCOME10')->assertSeeInText(route('calls.create'));
        $coupon->update(['is_active' => false]);
        $mail()->assertDontSeeInText('WELCOME10');
    }

    public function test_searches_take_turns_between_countries(): void
    {
        $this->useMarket('US', 'IN');
        Http::fake(['*' => Http::response(['elements' => []])]);
        foreach (['"US-CA"', '"IN"', '"US-NY"'] as $area) {
            $this->artisan('prospects:find', ['--now' => true])->assertSuccessful();
            $this->assertStringContainsString($area, Http::recorded()->last()[0]['data']);
        }
    }

    public function test_one_kind_of_business_cannot_fill_the_list_and_the_daily_search_waits_for_the_owner(): void
    {
        config(['prospects.max_new_per_pitch' => 1, 'prospects.max_waiting' => 1]);
        $this->find([['name' => 'One', 'shop' => 'supermarket', 'email' => 'a@one.example'], ['name' => 'Two', 'shop' => 'supermarket', 'email' => 'b@two.example']]);
        $this->assertSame(1, Prospect::count());

        Setting::put(ProspectSettings::FIND, '1');
        $this->artisan('prospects:find')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_messages_go_out_in_the_office_hours_of_each_country(): void
    {
        $nigeria = $this->shop();
        $america = tap($nigeria->replicate()->fill(['email' => 'us@inn.example', 'country' => 'US']))->save();
        $america->messages()->create(['kind' => 'pitch', 'subject' => 'Hi', 'body' => 'Hi']);
        $this->useMarket('NG', 'US');
        $this->switchOn();
        $this->approve($america);
        $this->approve($nigeria);

        // 11:00 in Lagos is 04:00 in Chicago.
        $this->artisan('prospects:send');
        $this->artisan('prospects:send');
        $this->assertSame(['contacted', 'new'], [$nigeria->fresh()->status, $america->fresh()->status]);

        $this->travelTo('2027-01-05 18:00:00');
        $this->artisan('prospects:send');
        $this->assertSame('contacted', $america->fresh()->status);
    }

    public function test_without_approval_drafts_go_out_by_themselves_except_held_and_failed_ones(): void
    {
        $this->find([
            ['name' => 'Held', 'shop' => 'supermarket', 'email' => 'a@held.example'],
            ['name' => 'Failed', 'office' => 'company', 'email' => 'b@failed.example'],
            ['name' => 'Ready', 'office' => 'company', 'email' => 'c@ready.example'],
        ]);
        Prospect::where('name', 'Failed')->sole()->messages()->update(['error' => 'Refused']);
        $this->switchOn();
        $this->put(route('admin.prospects.settings'), ['send_enabled' => 1, 'auto_approve' => 1, 'daily_limit' => 10])->assertSessionHasNoErrors();
        $this->artisan('prospects:send');
        $this->artisan('prospects:send');

        Mail::assertSentCount(1);
        Mail::assertSent(ProspectEmail::class, fn (ProspectEmail $mail) => $mail->hasTo('c@ready.example'));
        $this->get(route('admin.prospects.index'))->assertOk()->assertSee('go out by themselves');
    }

    public function test_each_country_gets_its_share_of_the_day(): void
    {
        $this->find([['name' => 'One', 'office' => 'company', 'email' => 'a@one.example'], ['name' => 'Two', 'office' => 'company', 'email' => 'b@two.example']]);
        $this->useMarket('NG', 'US');
        $this->switchOn(2);
        Prospect::all()->each(fn (Prospect $prospect) => $this->approve($prospect));
        $this->artisan('prospects:send');
        $this->artisan('prospects:send');

        Mail::assertSentCount(1);
    }

    public function test_nothing_is_sent_without_approval_or_while_switched_off(): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->artisan('prospects:send');
        Mail::assertNothingOutgoing();

        $this->approve($prospect);
        Setting::put(ProspectSettings::SEND, '0');
        $this->artisan('prospects:send');
        Mail::assertNothingOutgoing();
    }

    public function test_an_approved_message_is_sent_once_with_address_and_unsubscribe(): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->approve($prospect);
        $this->artisan('prospects:send');
        $this->artisan('prospects:send');

        Mail::assertSentCount(1);
        Mail::assertSent(ProspectEmail::class, function (ProspectEmail $mail) {
            $mail->assertSeeInText('1 Market Road, Lagos')->assertSeeInText(SequenceEmail::unsubscribeUrl('info@bright.example'));

            return $mail->hasTo('info@bright.example') && $mail->hasFrom('hello@outreach.example', 'SpringHire') && $mail->mailer === 'outreach'
                && str_contains($mail->headers()->text['List-Unsubscribe'], 'unsubscribe');
        });
        $this->assertSame(['contacted', '2027-01-12'], [$prospect->fresh()->status, $prospect->fresh()->follow_up_on->toDateString()]);
    }

    public function test_sending_cannot_be_switched_on_before_the_mailbox_and_address_exist(): void
    {
        $this->actingAs($this->admin())->put(route('admin.prospects.settings'), ['send_enabled' => 1, 'daily_limit' => 10])->assertSessionHasErrors('send_enabled');
        $this->put(route('admin.prospects.settings'), ['daily_limit' => 500])->assertSessionHasErrors('daily_limit');
    }

    #[DataProvider('quietTimes')]
    public function test_it_only_sends_in_office_hours(string $time): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->approve($prospect);
        $this->travelTo($time);
        $this->artisan('prospects:send');
        Mail::assertNothingOutgoing();
    }

    /** @return array<string, array{string}> */
    public static function quietTimes(): array
    {
        return ['before nine' => ['2027-01-05 07:59:00'], 'after five' => ['2027-01-05 16:00:00'], 'Saturday' => ['2027-01-09 10:00:00']];
    }

    public function test_it_stops_at_the_daily_limit(): void
    {
        $this->find([['name' => 'One', 'shop' => 'supermarket', 'email' => 'a@one.example'], ['name' => 'Two', 'shop' => 'supermarket', 'email' => 'b@two.example']]);
        $this->switchOn(1);
        Prospect::all()->each(fn (Prospect $prospect) => $this->approve($prospect));
        $this->artisan('prospects:send');
        $this->artisan('prospects:send');
        Mail::assertSentCount(1);

        $this->travel(1)->days();
        $this->artisan('prospects:send');
        Mail::assertSentCount(2);
    }

    public function test_unsubscribing_stops_everything_and_cannot_be_undone(): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->approve($prospect);
        $this->post(SequenceEmail::unsubscribeUrl($prospect->email))->assertOk();
        $this->artisan('prospects:send');

        Mail::assertNothingOutgoing();
        $this->assertSame('do_not_contact', $prospect->fresh()->status);
        $this->put(route('admin.prospects.status', $prospect), ['status' => 'new'])->assertStatus(409);
    }

    public function test_there_is_one_reminder_and_it_needs_approval_too(): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->approve($prospect);
        $this->artisan('prospects:send');

        $this->travel(7)->days();
        $this->artisan('prospects:send');
        Mail::assertSentCount(1);
        $this->assertSame(['pitch', 'follow_up'], $prospect->messages()->orderBy('id')->pluck('kind')->all());

        $this->approve($prospect);
        $this->artisan('prospects:send');
        Mail::assertSentCount(2);
        $this->travel(7)->days();
        $this->artisan('prospects:send');
        $this->assertSame(2, $prospect->messages()->count());
    }

    public function test_a_business_that_replied_gets_no_reminder(): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->approve($prospect);
        $this->artisan('prospects:send');
        $this->put(route('admin.prospects.status', $prospect), ['status' => 'replied']);

        $this->travel(7)->days();
        $this->artisan('prospects:send');
        $this->assertSame(1, $prospect->messages()->count());
    }

    public function test_changed_text_needs_a_new_approval_and_dead_addresses_are_skipped(): void
    {
        $prospect = $this->shop('info@dead.example');
        $this->switchOn();
        $this->approve($prospect);
        $message = $prospect->messages()->sole();
        $this->put(route('admin.prospects.message', $message), ['subject' => 'New', 'body' => 'New']);
        $this->assertNull($message->fresh()->approved_at);

        $this->put(route('admin.prospects.message', $message), ['subject' => 'New', 'body' => 'New', 'approve' => 1]);
        $this->artisan('prospects:send');
        Mail::assertNothingOutgoing();
        $this->assertSame('skipped', $prospect->fresh()->status);
    }

    public function test_a_mail_error_pauses_sending(): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->approve($prospect);
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('Login refused'));
        $this->artisan('prospects:send');

        $this->assertFalse(ProspectSettings::sending());
        $this->assertNull($prospect->messages()->sole()->approved_at);
        $this->actingAs($this->admin())->get(route('admin.prospects.index'))->assertOk()->assertSee('Login refused');
    }

    private function addSecondMailbox(): void
    {
        config(['mail.mailers.outreach_2.host' => 'mail.example', 'mail.mailers.outreach_2.username' => 'team@outreach.example']);
    }

    public function test_mailboxes_take_turns_and_a_reminder_keeps_the_first_one(): void
    {
        $this->find([['name' => 'One', 'shop' => 'supermarket', 'email' => 'a@one.example'], ['name' => 'Two', 'shop' => 'supermarket', 'email' => 'b@two.example']]);
        $this->switchOn();
        $this->addSecondMailbox();
        Prospect::all()->each(fn (Prospect $prospect) => $this->approve($prospect));

        $this->artisan('prospects:send');
        $this->artisan('prospects:send');

        Mail::assertSent(ProspectEmail::class, fn (ProspectEmail $mail) => $mail->hasTo('a@one.example') && $mail->mailer === 'outreach' && $mail->hasFrom('hello@outreach.example'));
        Mail::assertSent(ProspectEmail::class, fn (ProspectEmail $mail) => $mail->hasTo('b@two.example') && $mail->mailer === 'outreach_2' && $mail->hasFrom('team@outreach.example'));

        $this->travel(7)->days();
        $this->artisan('prospects:send');
        Prospect::all()->each(fn (Prospect $prospect) => $this->approve($prospect));
        $this->artisan('prospects:send');
        $this->artisan('prospects:send');

        Mail::assertSent(ProspectEmail::class, fn (ProspectEmail $mail) => $mail->hasTo('b@two.example') && $mail->mailer === 'outreach_2' && $mail->prospectMessage->kind === 'follow_up');
    }

    /** @return array<string, array{string, bool}> */
    public static function mailboxErrors(): array
    {
        return [
            'login refused' => ['Failed to authenticate on SMTP server.', true],
            'sending limit' => ['Expected response code "250" but got code "550", with message "550 5.7.1 Limit exceeded".', true],
            'dropped connection' => ['Connection to "mail.example:465" timed out.', false],
        ];
    }

    #[DataProvider('mailboxErrors')]
    public function test_a_failing_mailbox_rests_and_only_an_unsent_message_stays_approved(string $error, bool $staysApproved): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->addSecondMailbox();
        $this->approve($prospect);
        Mail::shouldReceive('mailer')->with('outreach')->andThrow(new TransportException($error));

        $this->artisan('prospects:send')->assertSuccessful();

        $this->assertSame(['outreach_2'], OutreachMailboxes::ready());
        $this->assertTrue(ProspectSettings::sending());
        $this->assertNull(ProspectMessage::sole()->sent_at);
        $this->assertSame($staysApproved, ProspectMessage::sole()->approved_at !== null);
    }

    public function test_a_refused_address_is_skipped_without_stopping_the_others(): void
    {
        $prospect = $this->shop();
        $this->switchOn();
        $this->approve($prospect);
        Mail::shouldReceive('mailer')->andThrow(new TransportException('Expected response code "250" but got code "550", with message "550 5.1.1 User unknown".'));

        $this->artisan('prospects:send')->assertSuccessful();

        $this->assertSame('skipped', $prospect->fresh()->status);
        $this->assertNull(ProspectMessage::sole()->sent_at);
        $this->assertTrue(ProspectSettings::sending());
    }

    public function test_the_owner_is_told_when_sending_stops(): void
    {
        ProspectSettings::pause('Login refused');

        $alert = collect(app(CommandCentre::class)->alerts())->firstWhere('text', 'Lead emails have stopped. Login refused');

        $this->assertTrue($alert['urgent']);
    }

    public function test_every_list_opens_for_the_admin_only(): void
    {
        $prospect = $this->shop();
        $this->actingAs($this->admin())->get(route('admin.prospects.index'))->assertOk()->assertSee('Bright Foods');
        $this->put(route('admin.prospects.status', $prospect), ['status' => 'skipped']);
        foreach (['waiting', 'approved', 'sent', 'closed'] as $view) {
            $this->get(route('admin.prospects.index', ['view' => $view, 'app' => 'springhire', 'country' => 'NG']))->assertOk();
        }
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('admin.prospects.index'))->assertForbidden();
    }
}
