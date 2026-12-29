<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\LegalPage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\UrgentAlerts;
use App\Notifications\WeeklyReport;
use App\Services\Growth\CommandCentre;
use App\Services\Growth\OwnerReports;
use App\Support\LaunchChecklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CommandCentreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 12:00:00');
        Setting::put(CommandCentre::HEARTBEAT_SETTING, now()->toDateTimeString());
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function order(int $cents, string $paidAt, string $status = 'paid'): Order
    {
        return Order::create([
            'customer_id' => User::factory()->create()->id, 'type' => 'product', 'status' => $status,
            'subtotal_cents' => $cents, 'total_cents' => $cents, 'paid_at' => $paidAt, 'traffic_source' => 'youtube',
        ]);
    }

    private function visits(int $count, string $at, array $attributes = []): void
    {
        Visit::insert(array_fill(0, $count, $attributes + ['source' => 'google', 'medium' => 'organic', 'landing_path' => '/', 'created_at' => $at, 'updated_at' => $at]));
    }

    /** @return list<string> */
    private function alertKeys(): array
    {
        return array_column(app(CommandCentre::class)->alerts(), 'key');
    }

    public function test_the_goal_counts_only_paid_orders_of_this_month(): void
    {
        $this->order(100000, '2027-01-05 10:00:00');
        $this->order(50000, '2027-01-06 10:00:00', 'refunded');
        $this->order(20000, '2026-12-20 10:00:00');
        $this->actingAs($this->admin())->put(route('admin.command.update'), ['goal' => 4000])->assertSessionHasNoErrors();

        $goal = app(CommandCentre::class)->goal();

        $this->assertSame([100000, 20000, 25.0, 1], [$goal['earned_cents'], $goal['last_month_cents'], $goal['pct'], $goal['orders']]);
        $this->assertSame((int) round(100000 / 10.5 * 31), $goal['forecast_cents']);
        $this->get(route('admin.command.index'))->assertOk()->assertSee('$1,000')->assertSee('of $4,000 in January');
    }

    public function test_a_healthy_quiet_site_has_no_alerts(): void
    {
        $this->assertSame([], $this->alertKeys());
    }

    public function test_it_notices_a_stopped_scheduler_queue_and_failed_tasks(): void
    {
        config(['queue.default' => 'database']);
        $this->travel(1)->hours();
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(20)->timestamp, 'created_at' => now()->subMinutes(20)->timestamp]);
        DB::table('failed_jobs')->insert(['uuid' => 'a', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $this->assertSame(['scheduler', 'queue', 'failed_jobs'], $this->alertKeys());
    }

    public function test_it_notices_when_visits_stop_or_fall(): void
    {
        $this->visits(100, '2027-01-02 10:00:00');
        $this->visits(30, '2027-01-08 10:00:00');
        $this->assertSame(['no_visits'], $this->alertKeys());

        $this->visits(1, '2027-01-11 09:00:00');
        $this->assertSame(['visits_down'], $this->alertKeys());
    }

    public function test_it_notices_checkouts_without_any_payment(): void
    {
        $this->visits(20, '2027-01-11 09:00:00', ['checkout_started_at' => '2027-01-11 09:05:00']);
        $this->assertSame(['no_payments'], $this->alertKeys());

        $this->order(5000, '2027-01-11 10:00:00');
        $this->assertSame([], $this->alertKeys());
    }

    public function test_reports_go_only_to_the_admin_who_switched_them_on(): void
    {
        Notification::fake();
        $this->artisan('reports:owner --weekly');
        Notification::assertNothingSent();

        $admin = $this->admin();
        $other = $this->admin();
        $this->order(5000, '2027-01-10 10:00:00');
        $this->actingAs($admin)->put(route('admin.command.update'), ['goal' => 5000, 'reports' => 1]);
        $this->artisan('reports:owner --weekly');

        Notification::assertSentTo($admin, WeeklyReport::class, function (WeeklyReport $report) use ($admin): bool {
            $mail = $report->toMail($admin);

            return $mail->subject === 'Your week: $50 from 1 order' && in_array('**Sales came from:** youtube $50', $mail->introLines, true);
        });
        Notification::assertNotSentTo($other, WeeklyReport::class);

        $this->put(route('admin.command.update'), ['goal' => 5000]);
        $this->artisan('reports:owner --weekly');
        Notification::assertSentTimes(WeeklyReport::class, 1);
    }

    public function test_an_urgent_problem_is_emailed_once_until_it_returns(): void
    {
        Notification::fake();
        $admin = $this->admin();
        Setting::put(OwnerReports::RECIPIENT_SETTING, (string) $admin->id);
        $fail = fn (string $uuid) => DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $fail('a');
        $this->artisan('reports:owner');
        $fail('b');
        $this->artisan('reports:owner');
        Notification::assertSentTimes(UrgentAlerts::class, 1);

        DB::table('failed_jobs')->delete();
        $this->artisan('reports:owner');
        $fail('c');
        $this->artisan('reports:owner');
        Notification::assertSentTimes(UrgentAlerts::class, 2);
    }

    public function test_a_legal_page_is_hidden_until_every_gap_is_filled_and_it_is_published(): void
    {
        $admin = $this->admin();
        $starter = LegalPage::forSlug('refunds')->draft;
        $this->assertStringNotContainsString('{', $starter);

        $this->actingAs($admin)->put(route('admin.legal.update', 'refunds'), ['draft' => $starter, 'publish' => 1])->assertSessionHasErrors('draft');
        $this->get(route('legal.show', 'refunds'))->assertNotFound();
        $this->get(route('home'))->assertDontSee(route('legal.show', 'refunds'));

        $this->put(route('admin.legal.update', 'refunds'), ['draft' => "## Rule\n\n14 days <script>alert(1)</script>", 'publish' => 1])->assertSessionHasNoErrors();
        $this->get(route('legal.show', 'refunds'))->assertOk()->assertSee('14 days')->assertDontSee('<script>alert(1)', false);
        $this->get(route('home'))->assertSee(route('legal.show', 'refunds'));
        $this->get(route('seo.sitemap'))->assertSee(route('legal.show', 'refunds'));

        $this->put(route('admin.legal.update', 'refunds'), ['draft' => '30 days']);
        $this->get(route('legal.show', 'refunds'))->assertSee('14 days')->assertDontSee('30 days');
    }

    public function test_every_legal_draft_opens_with_its_details_filled_in(): void
    {
        $this->actingAs($this->admin());
        foreach (array_keys(LegalPage::PAGES) as $slug) {
            $this->get(route('admin.legal.edit', $slug))->assertOk()->assertDontSee('{site}')->assertDontSee('{contact}');
        }
        $this->get(route('admin.legal.edit', 'other'))->assertNotFound();
    }

    public function test_the_launch_checklist_ticks_itself(): void
    {
        $product = Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'SwiftDesk', 'slug' => 'swiftdesk',
            'price_cents' => 8500, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
        $list = fn () => collect(LaunchChecklist::product($product->fresh()))->flatten(1)->pluck('done', 'label');
        $this->assertTrue($list()['Script is live']);
        $this->assertFalse($list()['An article is about it']);

        $article = Article::plan('Best helpdesk scripts', $product);
        $article->forceFill(['status' => 'approved', 'publish_at' => now()->subHour()])->save();
        $this->assertTrue($list()['An article is about it']);

        $this->actingAs($this->admin())->get(route('admin.launch.index'))->assertOk()->assertSee('SwiftDesk');
    }

    public function test_customers_cannot_open_the_command_centre(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('admin.command.index'))->assertForbidden();
    }
}
