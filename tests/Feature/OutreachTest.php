<?php

namespace Tests\Feature;

use App\Models\Backlink;
use App\Models\OutreachContact;
use App\Models\OutreachMessage;
use App\Models\Product;
use App\Models\User;
use App\Services\Outreach\BacklinkChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OutreachTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://shop.example']);
        Http::preventStrayRequests();
        // Tests must not depend on DNS.
        $this->app->bind(BacklinkChecker::class, fn () => new class extends BacklinkChecker
        {
            protected function resolve(string $host): array
            {
                return $host === 'inside.example' ? ['10.0.0.5'] : ['93.184.216.34'];
            }
        });
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function product(): Product
    {
        return Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'SwiftDesk', 'slug' => 'swiftdesk',
            'price_cents' => 8500, 'affiliate_pct' => 20, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
    }

    private function contact(array $attributes = []): OutreachContact
    {
        return OutreachContact::create($attributes + ['kind' => 'influencer', 'name' => 'Ada', 'url' => 'https://ada.example', 'email' => 'ada@example.com']);
    }

    private function message(OutreachContact $contact, array $state = []): OutreachMessage
    {
        $message = $contact->messages()->create(['kind' => 'pitch', 'subject' => 'Hello', 'body' => 'I liked your video.']);
        $message->forceFill($state)->save();

        return $message;
    }

    public function test_a_pitch_uses_real_numbers_and_needs_the_personal_part_before_approval(): void
    {
        $contact = $this->contact(['product_id' => $this->product()->id]);
        $this->actingAs($this->admin())->post(route('admin.outreach.draft', $contact))->assertSessionHasNoErrors();
        $message = OutreachMessage::sole();
        $this->assertStringContainsString('20% of every sale', $message->body);
        $this->assertStringContainsString('$17 per regular licence', $message->body);

        $this->put(route('admin.outreach.message', $message), ['subject' => $message->subject, 'body' => $message->body, 'approve' => 1])->assertSessionHasErrors('message');
        $this->assertNull($message->fresh()->approved_at);

        $this->put(route('admin.outreach.message', $message), ['subject' => 'Hi & hello', 'body' => "Line one\nLine two", 'approve' => 1])->assertSessionHasNoErrors();
        $this->get(route('admin.outreach.show', $contact))->assertOk()->assertSee('mailto:ada%40example.com?subject=Hi%20%26%20hello&amp;body=Line%20one%0D%0ALine%20two', false);
    }

    public function test_the_site_never_sends_outreach_itself(): void
    {
        Mail::fake();
        Notification::fake();
        $message = $this->message($this->contact(), ['approved_at' => now()]);

        $this->actingAs($this->admin())->post(route('admin.outreach.sent', $message))->assertSessionHasNoErrors();

        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        $this->assertSame(['contacted', today()->addDays(7)->toDateString()], [$message->contact->fresh()->status, $message->contact->fresh()->follow_up_on->toDateString()]);
    }

    public function test_an_unapproved_message_cannot_be_marked_sent_and_edits_need_a_new_approval(): void
    {
        $message = $this->message($this->contact());
        $this->actingAs($this->admin())->post(route('admin.outreach.sent', $message))->assertStatus(409);

        $message->forceFill(['approved_at' => now()])->save();
        $this->put(route('admin.outreach.message', $message), ['subject' => 'Changed', 'body' => 'Changed']);
        $this->assertNull($message->fresh()->approved_at);
    }

    public function test_everyone_gets_one_message_and_at_most_one_reminder(): void
    {
        $contact = $this->contact(['status' => 'contacted']);
        $this->message($contact, ['sent_at' => now()->subWeek()]);
        $this->actingAs($this->admin())->post(route('admin.outreach.draft', $contact))->assertSessionHasNoErrors();
        $this->assertSame('follow_up', $contact->messages()->latest('id')->value('kind'));

        $contact->messages()->update(['sent_at' => now()]);
        $this->post(route('admin.outreach.draft', $contact))->assertSessionHasErrors('message');
    }

    public function test_people_who_said_no_are_left_alone(): void
    {
        $contact = $this->contact(['status' => 'do_not_contact']);
        $message = $this->message($contact);
        $this->actingAs($this->admin())->put(route('admin.outreach.message', $message), ['subject' => 'Hello', 'body' => 'Hi', 'approve' => 1])->assertSessionHasErrors('message');
        $this->delete(route('admin.outreach.destroy', $contact))->assertSessionHasErrors('status');
        $this->post(route('admin.outreach.store'), ['kind' => 'influencer', 'name' => 'Ada', 'url' => 'https://ada.example', 'email' => ' ADA@example.com'])->assertSessionHasErrors('email');
        $this->assertSame(1, OutreachContact::count());
    }

    public function test_approvals_stop_at_the_daily_limit(): void
    {
        $contact = $this->contact();
        foreach (range(1, 20) as $i) {
            $this->message($contact, ['approved_at' => now()]);
        }
        $message = $this->message($contact);

        $this->actingAs($this->admin())->put(route('admin.outreach.message', $message), ['subject' => 'Hello', 'body' => 'Hi', 'approve' => 1])->assertSessionHasErrors('message');
    }

    /**
     * @param  array{string, ?bool, ?string}  $expected
     */
    #[DataProvider('pages')]
    public function test_it_finds_links_and_tells_if_they_are_followed(string $html, array $expected): void
    {
        Http::fake(['*' => Http::response($html)]);
        $backlink = Backlink::track('https://blog.example/post');
        app(BacklinkChecker::class)->check($backlink);

        $this->assertSame($expected, [$backlink->status, $backlink->is_followed, $backlink->anchor]);
    }

    /**
     * @return array<string, array{string, array{string, ?bool, ?string}}>
     */
    public static function pages(): array
    {
        return [
            'followed' => ['<p><a href="https://www.shop.example/tools">Café tool</a></p>', ['live', true, 'Café tool']],
            'nofollow' => ['<a rel="noopener NoFollow" href="https://shop.example/">Shop</a>', ['live', false, 'Shop']],
            'sponsored' => ['<a rel="sponsored" href="https://shop.example/">Shop</a>', ['live', false, 'Shop']],
            'page nofollow' => ['<meta name="ROBOTS" content="index, nofollow"><a href="https://shop.example/">Shop</a>', ['live', false, 'Shop']],
            'best of two' => ['<a rel="ugc" href="https://shop.example/">One</a><a href="https://shop.example/a">Two</a>', ['live', true, 'Two']],
            'look-alike' => ['<a href="https://shop.example.evil.test/">Shop</a><a href="https://other.test/?u=shop.example">x</a>', ['waiting', null, null]],
        ];
    }

    public function test_a_removed_link_is_lost_but_an_unreachable_site_is_not(): void
    {
        Http::fakeSequence()->push('<a href="https://shop.example/">Shop</a>')->push('', 503)->push('<p>No link</p>');
        $backlink = Backlink::track('https://blog.example/post');

        $this->artisan('backlinks:check');
        $this->assertSame('live', $backlink->fresh()->status);
        $this->travel(7)->days();
        $this->artisan('backlinks:check');
        $this->assertSame(['unknown', null], [$backlink->fresh()->status, $backlink->fresh()->lost_at]);
        $this->travel(7)->days();
        $this->artisan('backlinks:check');
        $this->assertSame('lost', $backlink->fresh()->status);
    }

    #[DataProvider('privateAddresses')]
    public function test_it_never_opens_private_addresses(string $url): void
    {
        Http::fake(['https://jump.example/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest'])]);
        $this->actingAs($this->admin())->post(route('admin.backlinks.store'), ['page_url' => $url]);

        $this->assertSame('This address is not on the public internet.', Backlink::sole()->check_error);
        Http::assertNotSent(fn ($request) => ! str_starts_with($request->url(), 'https://jump.example/'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function privateAddresses(): array
    {
        return ['loopback' => ['http://127.0.0.1/admin'], 'private name' => ['http://inside.example/'], 'redirect' => ['https://jump.example/x']];
    }

    public function test_a_listing_marked_as_listed_is_tracked_as_a_backlink(): void
    {
        $this->product();
        $this->actingAs($this->admin())->get(route('admin.submissions.index'))->assertOk()->assertSee('SwiftDesk')->assertSee('$17 per regular licence')->assertSee('AlternativeTo');

        $this->put(route('admin.submissions.update', 'alternativeto'), ['status' => 'listed', 'listing_url' => 'https://alternativeto.net/software/swiftdesk/'])->assertSessionHasNoErrors();
        $this->put(route('admin.submissions.update', 'nowhere'), ['status' => 'listed'])->assertNotFound();

        $this->assertSame('https://alternativeto.net/software/swiftdesk/', Backlink::sole()->page_url);
    }

    public function test_the_partner_page_shows_real_rates_to_everyone(): void
    {
        $this->product();
        $this->get(route('partners'))->assertOk()->assertSee('SwiftDesk')->assertSee('20%')->assertSee('$17');
        foreach (['customer', 'author', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('partners'))->assertOk();
        }
    }

    public function test_customers_cannot_open_outreach(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('admin.outreach.index'))->assertForbidden();
    }
}
