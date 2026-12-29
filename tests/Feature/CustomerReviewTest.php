<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\Reviews\MarketplaceStats;
use App\Services\Reviews\ReviewStats;
use App\Support\ReviewSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerReviewTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $title = 'SwiftDesk', array $values = []): Product
    {
        return Product::create($values + [
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => $title, 'slug' => str($title)->slug(),
            'price_cents' => 8500, 'status' => 'live', 'published_at' => now()->subYear(),
        ]);
    }

    private function licence(User $customer, Product $product, ?string $orderStatus = 'paid'): License
    {
        $item = $orderStatus ? Order::create(['customer_id' => $customer->id, 'status' => $orderStatus, 'paid_at' => now(), 'total_cents' => 8500])
            ->items()->create(['product_id' => $product->id, 'kind' => 'product', 'description' => $product->title]) : null;

        return License::create(['product_id' => $product->id, 'customer_id' => $customer->id, 'order_item_id' => $item?->id, 'license_key' => 'K-'.uniqid(), 'license_type' => 'regular', 'status' => 'active']);
    }

    private function customer(string $name = 'Ada Obi'): User
    {
        return User::factory()->create(['role' => 'customer', 'name' => $name]);
    }

    private function review(Product $product, array $values = []): Review
    {
        return $product->reviews()->create($values + ['rating' => 5, 'body' => 'Works well for us '.uniqid(), 'source' => 'invite', 'status' => 'published']);
    }

    public function test_only_licence_holders_can_review_and_a_second_one_replaces_the_first(): void
    {
        $product = $this->product();
        $customer = $this->customer();
        $this->actingAs($customer);

        $this->post(route('reviews.store', $product), ['rating' => 5, 'body' => 'It works very well'])->assertForbidden();
        $this->licence($customer, $product);
        $this->post(route('reviews.store', $product), ['rating' => 5, 'body' => 'It works very well', 'scores' => ['support' => 4]])->assertSessionHasNoErrors();
        $this->post(route('reviews.store', $product), ['rating' => 2, 'body' => 'It stopped working after a week'])->assertSessionHasNoErrors();

        $review = Review::sole();
        $this->assertSame([2, 'It stopped working after a week', 'pending', 'purchase', true, 'Ada O.', null], [$review->rating, $review->body, $review->status, $review->source, $review->is_verified, $review->display_name, $review->rating_support]);
        $this->assertSame(0, $product->refresh()->rating_count);

        $review->update(['status' => 'published']);
        $this->assertSame([1, '2.00'], [$product->refresh()->rating_count, $product->rating_avg]);
        $this->get(route('market.show', $product))->assertSee('Verified purchase')->assertSee('Ada O.')->assertDontSee('Ada Obi</div>', false);
    }

    public function test_a_licence_issued_by_hand_is_not_a_verified_purchase(): void
    {
        $product = $this->product();
        $customer = $this->customer();
        $this->licence($customer, $product, null);

        $this->actingAs($customer)->post(route('reviews.store', $product), ['rating' => 5, 'body' => 'It works very well']);

        $this->assertSame([false, 'licence'], [Review::sole()->is_verified, Review::sole()->source]);
    }

    public function test_publishing_at_once_treats_every_rating_alike_but_holds_spam(): void
    {
        ReviewSettings::put(['auto_publish' => true]);
        $product = $this->product();

        foreach ([[1, 'Did not work on my server', 'published'], [5, 'Worked on my server at once', 'published'], [5, 'Buy cheap watches at www.spam.top today', 'pending']] as [$rating, $body, $status]) {
            $customer = $this->customer();
            $this->licence($customer, $product);
            $this->actingAs($customer)->postJson(route('reviews.store', $product), ['rating' => $rating, 'body' => $body])->assertOk();
            $this->assertSame($status, Review::where('body', $body)->sole()->status);
        }
    }

    public function test_bad_input_and_unsafe_files_are_refused_and_bots_are_ignored(): void
    {
        Storage::fake('public');
        $product = $this->product();
        $customer = $this->customer();
        $this->licence($customer, $product);
        $this->actingAs($customer);
        $good = ['rating' => 4, 'body' => 'Good value for the money'];

        $this->postJson(route('reviews.store', $product), ['rating' => 6] + $good)->assertJsonValidationErrors('rating');
        $this->postJson(route('reviews.store', $product), ['body' => 'Good'] + $good)->assertJsonValidationErrors('body');
        $this->postJson(route('reviews.store', $product), $good + ['screenshots' => [UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')]])->assertJsonValidationErrors('screenshots.0');
        $this->postJson(route('reviews.store', $product), $good + ['screenshots' => [UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>')]])->assertJsonValidationErrors('screenshots.0');
        $this->postJson(route('reviews.store', $product), $good + ['website' => 'spam'])->assertOk();
        $this->assertDatabaseCount('reviews', 0);

        $this->postJson(route('reviews.store', $product), $good + ['screenshots' => [UploadedFile::fake()->image('a.png', 600, 400)]])->assertOk();
        Storage::disk('public')->assertExists(Review::sole()->media()->sole()->path);
    }

    public function test_the_summary_counts_ratings_only_and_testimonials_never_change_the_score(): void
    {
        $product = $this->product();
        $this->review($product, ['rating' => 5, 'rating_support' => 5]);
        $this->review($product, ['rating' => 2, 'rating_support' => 2, 'source' => 'whatsapp']);
        $this->review($product, ['rating' => null, 'source' => 'youtube', 'body' => 'Nice video and script']);
        $this->review($product, ['rating' => 1, 'status' => 'pending']);

        $summary = ReviewStats::for($product->id);
        $this->assertSame([3.5, 2, 3, 1], [$summary['average'], $summary['ratings'], $summary['reviews'], $summary['testimonials']]);
        $this->assertSame(['count' => 1, 'pct' => 50], $summary['stars'][5]);
        $this->assertSame(3.5, $summary['categories']['support']['average']);
        $this->assertSame([5.0, 1], [$summary['site_average'], $summary['site_ratings']]);

        ReviewSettings::put(['count_imported' => false]);
        ReviewStats::refreshAll();
        $this->assertSame('5.00', $product->refresh()->rating_avg);
        $this->get(route('market.show', $product))->assertSee('From WhatsApp')->assertSee('1 testimonial has no star rating');
    }

    public function test_filters_and_paging_return_only_matching_published_reviews(): void
    {
        $product = $this->product();
        $this->review($product, ['rating' => 1, 'body' => 'The lowest one', 'is_verified' => true, 'reviewed_on' => '2025-01-01']);
        $this->review($product, ['rating' => 5, 'body' => 'The hidden one', 'status' => 'pending']);
        foreach (range(1, 7) as $number) {
            $this->review($product, ['rating' => 4, 'body' => 'Fine number '.$number]);
        }
        $list = fn (array $query) => $this->get(route('reviews.index', ['product' => $product] + $query), ['X-Requested-With' => 'XMLHttpRequest']);

        $list(['verified' => 1])->assertSee('The lowest one')->assertDontSee('Fine number');
        $list(['stars' => 4])->assertDontSee('The lowest one')->assertSee('Show more reviews (1 left)');
        $list(['sort' => 'lowest'])->assertSeeInOrder(['The lowest one', 'Fine number']);
        $list([])->assertDontSee('The hidden one');
        $list(['photos' => 1])->assertSee('No reviews match these filters.');
    }

    public function test_a_vote_counts_once_and_can_be_taken_back_and_reports_reach_the_admin(): void
    {
        $review = $this->review($this->product());

        $this->postJson(route('reviews.helpful', $review))->assertJson(['count' => 1, 'voted' => true]);
        $this->postJson(route('reviews.helpful', $review))->assertJson(['count' => 0, 'voted' => false]);
        $this->postJson(route('reviews.report', $review), ['reason' => 'spam'])->assertOk();
        $this->postJson(route('reviews.report', $review), ['reason' => 'abusive'])->assertOk();
        $this->assertSame(1, $review->refresh()->open_reports_count);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.reviews.index', ['tab' => 'reported']))->assertSee('Reported 1 time');
    }

    public function test_unrated_scripts_show_no_zero_or_stars_and_the_carousel_needs_a_published_review(): void
    {
        $product = $this->product('SwiftCart', ['demo_url' => 'https://demo.example.com']);
        $pending = $this->review($product, ['status' => 'pending', 'body' => 'Not checked yet by anyone']);

        $this->get(route('market.browse'))->assertDontSee('>0.0<', false)->assertDontSee('class="stars"', false)->assertSee('View live demo');
        $this->get(route('market.show', $product))->assertDontSee('>0.0<', false)->assertSee('Be the first to review');
        $this->get('/')->assertDontSee('What Our Customers Say')->assertDontSee('Not checked yet')
            ->assertSee('Built by Experienced Developers. Backed by Real Expertise.')->assertSee('Hire Our Team')->assertSee('Explore Our YouTube Channel');

        $pending->update(['status' => 'published']);
        $this->get('/')->assertSee('What Our Customers Say')->assertSee('Not checked yet by anyone')->assertSee('5 out of 5 stars');
    }

    public function test_customers_are_asked_in_their_account_until_they_review(): void
    {
        $product = $this->product();
        $customer = $this->customer();
        $this->licence($customer, $product);

        $this->actingAs($customer)->get(route('account.overview'))->assertSee('How do you like SwiftDesk?');
        $this->get(route('account.downloads.index'))->assertSee('How do you like SwiftDesk?');
        $this->review($product, ['customer_id' => $customer->id]);
        $this->get(route('account.overview'))->assertDontSee('How do you like');
    }

    public function test_admins_moderate_reply_and_leave_a_history_but_cannot_edit_a_customers_words(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $review = $this->review($this->product(), ['status' => 'pending', 'rating' => 1]);
        $this->actingAs($this->customer())->post(route('admin.reviews.publish', $review))->assertForbidden();
        $this->actingAs($admin);

        $this->post(route('admin.reviews.reject', $review), ['reason' => 'negative'])->assertSessionHasErrors('reason');
        $this->post(route('admin.reviews.reject', $review), ['reason' => 'spam'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $review->refresh()->status);
        $this->post(route('admin.reviews.bulk'), ['reviews' => [$review->id], 'action' => 'publish'])->assertSessionHasNoErrors();
        $this->post(route('admin.reviews.reply', $review), ['reply_body' => 'Sorry, we will help you.'])->assertSessionHasNoErrors();
        $this->post(route('admin.reviews.feature', $review));
        $this->put(route('admin.reviews.update', $review), ['body' => 'Great'])->assertForbidden();

        $this->assertSame(['published', 'Sorry, we will help you.', true], [$review->refresh()->status, $review->reply_body, $review->is_featured]);
        $this->assertSame(['review.rejected', 'review.published', 'review.replied', 'review.featured'], AuditLog::where('actor_id', $admin->id)->orderBy('id')->pluck('action')->all());
        $this->get(route('admin.reviews.show', $review))->assertOk()->assertSee('Rejected');
        $this->get(route('market.show', $review->product))->assertSee('Developer response')->assertSee('Sorry, we will help you.');
        foreach (['admin.reviews.index', 'admin.reviews.analytics', 'admin.review-settings.edit', 'admin.sales-figures.index', 'admin.review-imports.index', 'admin.review-requests.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->assertStringContainsString('Works well for us', $this->get(route('admin.reviews.export'))->streamedContent());
    }

    public function test_sales_are_paid_orders_plus_confirmed_direct_sales(): void
    {
        $product = $this->product('SwiftCart', ['direct_sales_count' => 20]);
        foreach (['paid', 'paid', 'pending', 'refunded'] as $status) {
            $this->licence($this->customer(), $product, $status);
        }

        MarketplaceStats::refresh($product);
        $this->assertSame(2, $product->refresh()->sales_count);
        $product->update(['direct_sales_confirmed_at' => now()]);
        MarketplaceStats::refresh($product);
        $this->assertSame(22, $product->refresh()->sales_count);

        $this->get('/')->assertSee('22')->assertSee('22 sales');
        $row = MarketplaceStats::reconciliation()->first();
        $this->assertSame([2, 20, 1, 1], [$row['paid'], $row['direct'], $row['unpaid'], $row['refunded']]);
    }

    public function test_badges_follow_the_rules_set_by_the_admin(): void
    {
        $first = $this->product('SwiftCart', ['sales_count' => 12, 'is_studio_original' => true]);
        $this->product('SwiftLMS', ['sales_count' => 3]);
        $labels = fn (Product $product) => array_column(MarketplaceStats::badges($product), 'label');
        $this->assertContains('Best seller', $labels($first));
        $this->assertNotContains('Top rated', $labels($first));

        $badges = collect(ReviewSettings::DEFAULTS['badges'])->map(fn (array $rule) => collect($rule)->except('on')->all() + ['on' => 1])->all();
        $badges['best_seller']['min'] = 50;
        unset($badges['studio_original']['on']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->put(route('admin.review-settings.update'), ['badges_per_card' => 1, 'badges' => $badges, 'show_testimonials' => 1])->assertSessionHasNoErrors();

        $this->assertSame([], array_intersect(['Best seller', 'Studio Original'], $labels($first)));
        $this->get('/')->assertDontSee('Built by Experienced Developers');
    }
}
