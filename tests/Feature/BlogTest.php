<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Services\Blog\DraftWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'SwiftDesk', 'slug' => 'swiftdesk',
            'price_cents' => 8500, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
    }

    /** Text without repeated phrases, so only deliberate copies count as copies. */
    private function text(string $seed, int $words = 700): string
    {
        return collect(range(1, $words))->map(fn (int $i) => $seed.strtr((string) $i, '0123456789', 'abcdefghij'))->implode(' ');
    }

    private function draft(string $keyword = 'help desk script', array $attributes = []): Article
    {
        $article = Article::plan($keyword);
        $article->fill($attributes + ['excerpt' => 'How to choose a help desk.', 'body' => $this->text('word')]);
        $article->forceFill(['status' => 'draft'])->save();

        return $article;
    }

    private function publish(Article $article): Article
    {
        $article->forceFill(['status' => 'approved', 'publish_at' => now()->subHour(), 'approved_at' => now()])->save();

        return $article;
    }

    public function test_an_article_is_hidden_until_an_admin_approves_it(): void
    {
        $article = $this->draft();
        $this->get('/blog/help-desk-script')->assertNotFound();
        $this->get(route('blog.index'))->assertDontSee('Help desk script')->assertSee('noindex', false);

        $this->actingAs($this->admin())->post(route('admin.articles.approve', $article))->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/blog/help-desk-script')->assertOk()->assertSee('BlogPosting', false);
        $this->get(route('blog.index'))->assertSee('Help desk script')->assertDontSee('noindex', false);
        $this->get(route('seo.sitemap'))->assertSee('/blog/help-desk-script');
        $this->get(route('seo.feed'))->assertSee('/blog/help-desk-script');
        $this->get(route('seo.llms'))->assertSee('/blog/help-desk-script');
    }

    public function test_a_scheduled_article_appears_when_its_time_comes(): void
    {
        $article = $this->draft();
        $this->actingAs($this->admin())->post(route('admin.articles.approve', $article), ['publish_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/blog/help-desk-script')->assertNotFound();
        $this->get(route('seo.sitemap'))->assertDontSee('help-desk-script');
        $this->travel(3)->days();
        $this->get('/blog/help-desk-script')->assertOk();
    }

    /**
     * @param  array<string, string>  $attributes
     */
    #[DataProvider('unfinishedDrafts')]
    public function test_unfinished_drafts_cannot_be_approved(array $attributes): void
    {
        $article = $this->draft(attributes: $attributes);

        $this->actingAs($this->admin())->post(route('admin.articles.approve', $article))->assertSessionHasErrors('approve');
        $this->assertSame('draft', $article->fresh()->status);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function unfinishedDrafts(): array
    {
        return [
            'too short' => [['body' => 'Only a few words.']],
            'no summary' => [['excerpt' => '']],
            'unchecked fact' => [['faqs' => "Q: Price?\nA: It costs $10 [CHECK: price]."]],
        ];
    }

    public function test_copied_text_cannot_be_approved(): void
    {
        $this->draft('first article');
        $copy = $this->draft('second article', ['body' => $this->text('word', 400).' '.$this->text('other', 300)]);

        $this->actingAs($this->admin())->post(route('admin.articles.approve', $copy))->assertSessionHasErrors('approve');
    }

    public function test_a_comparison_needs_sources_and_a_recent_check(): void
    {
        $admin = $this->admin();
        $rows = collect(['Price', 'Hosting', 'Users', 'Updates'])->map(fn (string $name) => "{$name} | yes | no | https://example.com/".strtolower($name));
        $article = $this->draft('swiftdesk vs zendesk', [
            'product_id' => $this->product()->id, 'competitor' => 'Zendesk',
            'comparison' => $rows->implode("\n")."\nSupport | yes | no", 'checked_on' => today(),
        ]);

        $this->actingAs($admin)->post(route('admin.articles.approve', $article))->assertSessionHasErrors('approve');

        $article->update(['comparison' => $rows->implode("\n"), 'checked_on' => today()->subYear()]);
        $this->post(route('admin.articles.approve', $article))->assertSessionHasErrors('approve');

        $article->update(['checked_on' => today()]);
        $this->post(route('admin.articles.approve', $article))->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/compare/swiftdesk-vs-zendesk')->assertOk()->assertSee('https://example.com/price')->assertSee('Zendesk');
        $this->get('/blog/swiftdesk-vs-zendesk')->assertRedirect('/compare/swiftdesk-vs-zendesk');
        $this->get(route('market.show', 'swiftdesk'))->assertSee('/compare/swiftdesk-vs-zendesk');
    }

    public function test_article_text_cannot_add_scripts_and_questions_are_marked_up(): void
    {
        $this->publish($this->draft(attributes: [
            'body' => "## Setup\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(2))",
            'faqs' => "Q: Is it hosted?\nA: No. </script><b>You</b> host it.\n\nQ: Any fees?\nA: None.",
        ]));

        $this->get('/blog/help-desk-script')->assertOk()
            ->assertSee('<h2>Setup</h2>', false)->assertSee('FAQPage', false)->assertSee('Any fees?')
            ->assertDontSee('<script>alert(1)', false)->assertDontSee('javascript:alert(2)', false)->assertDontSee('</script><b>', false);
    }

    public function test_keywords_are_planned_once_and_sorted_into_page_types(): void
    {
        $this->actingAs($this->admin())->post(route('admin.articles.keywords'), ['keywords' => "Bulk email script\nbulk email script\n\nMailchimp alternative\nswiftdesk vs zendesk"])->assertSessionHasNoErrors();

        $this->assertSame(['bulk email script' => 'post', 'mailchimp alternative' => 'alternative', 'swiftdesk vs zendesk' => 'versus'], Article::orderBy('id')->pluck('type', 'keyword')->all());
    }

    public function test_a_live_article_keeps_its_address_and_cannot_be_saved_in_a_bad_state(): void
    {
        $article = $this->publish($this->draft());
        $input = ['keyword' => $article->keyword, 'title' => 'New title', 'excerpt' => 'Short.', 'body' => $article->body, 'slug' => 'moved', 'type' => 'versus'];

        $this->actingAs($this->admin())->put(route('admin.articles.update', $article), $input)->assertSessionHasNoErrors();
        $this->assertSame(['New title', 'help-desk-script', 'post'], array_values($article->fresh()->only('title', 'slug', 'type')));

        $this->put(route('admin.articles.update', $article), ['body' => 'Too short.'] + $input)->assertSessionHasErrors('body');
        $this->assertNotSame('Too short.', $article->fresh()->body);
    }

    public function test_admin_sees_visits_and_sales_each_article_started(): void
    {
        $this->publish($this->draft());
        $visit = Visit::create(['source' => 'google', 'medium' => 'organic', 'landing_path' => '/blog/help-desk-script']);
        $order = Order::create(['number' => 'FM-1', 'customer_id' => User::factory()->create()->id, 'status' => 'paid', 'subtotal_cents' => 8500, 'total_cents' => 8500, 'paid_at' => now()]);
        $order->forceFill(['visit_id' => $visit->id])->save();

        $this->actingAs($this->admin())->get(route('admin.articles.index'))->assertOk()
            ->assertViewHas('results', fn (array $results) => array_values($results) === [['visits' => 1, 'orders' => 1, 'cents' => 8500]]);
    }

    public function test_customers_cannot_manage_articles(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))->post(route('admin.articles.approve', $this->draft()))->assertForbidden();
    }

    private function fakeWriter(mixed $response): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => $response]);
    }

    public function test_an_ai_draft_waits_for_approval(): void
    {
        $this->fakeWriter(Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [
            ['thought' => true, 'text' => 'planning'],
            ['text' => json_encode(['title' => 'Choosing a help desk', 'summary' => 'What to look for.', 'body_markdown' => 'Start here.', 'faqs' => [['question' => 'Free?', 'answer' => 'No.']]])],
        ]]]]]));
        $article = Article::plan('choose a help desk', $this->product(['description' => 'Ticket software you host yourself.']));

        $this->artisan('blog:write-draft');
        Http::assertNothingSent();

        $this->actingAs($this->admin())->post(route('admin.articles.draft', $article));
        $this->artisan('blog:write-draft')->assertSuccessful();

        $article->refresh();
        $this->assertSame(['draft', 'Choosing a help desk', 'Start here.'], [$article->status, $article->title, $article->body]);
        $this->assertSame([['question' => 'Free?', 'answer' => 'No.']], $article->faqList());
        $this->assertFalse($article->isPublished());
        Http::assertSent(fn ($request) => str_contains($request->body(), 'Ticket software you host yourself.') && $request->hasHeader('x-goog-api-key', 'test-key'));
    }

    public function test_automatic_drafts_respect_the_weekly_number_and_skip_comparisons(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Article::plan('mailchimp alternative');
        $first = Article::plan('first idea');
        $writer = app(DraftWriter::class);
        $this->assertNull($writer->next());

        Setting::put(DraftWriter::WEEKLY_SETTING, '1');
        $this->assertTrue($first->is($writer->next()));

        $first->forceFill(['status' => 'draft', 'ai_drafted_at' => now()])->save();
        Article::plan('second idea');
        $this->assertNull($writer->next());
        $this->travel(8)->days();
        $this->assertSame('second idea', $writer->next()?->keyword);
    }

    public function test_reaching_the_free_limit_pauses_and_keeps_the_request(): void
    {
        $this->fakeWriter(Http::response(['error' => ['message' => 'quota']], 429));
        $article = Article::plan('first idea');
        $article->forceFill(['draft_requested_at' => now()])->save();

        $this->artisan('blog:write-draft')->assertFailed();
        $this->artisan('blog:write-draft')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertNotNull($article->fresh()->draft_requested_at);

        $this->travel(7)->hours();
        $this->assertTrue($article->is(app(DraftWriter::class)->next()));
    }

    public function test_a_cut_off_answer_is_not_saved(): void
    {
        $this->fakeWriter(Http::response(['candidates' => [['finishReason' => 'MAX_TOKENS', 'content' => ['parts' => [['text' => '{"title":"Half']]]]]]));
        $article = Article::plan('first idea');
        $article->forceFill(['draft_requested_at' => now()])->save();

        $this->artisan('blog:write-draft')->assertFailed();

        $article->refresh();
        $this->assertSame(['idea', null], [$article->status, $article->body]);
        $this->assertStringContainsString('MAX_TOKENS', $article->draft_error);
    }

    /** @return array<string, array{string, string}> */
    public static function autopilotDrafts(): array
    {
        return ['passes the checks' => ['', 'approved'], 'has an unconfirmed fact' => [' [CHECK: the limit]', 'draft']];
    }

    #[DataProvider('autopilotDrafts')]
    public function test_the_autopilot_publishes_only_drafts_that_pass_the_checks(string $mark, string $status): void
    {
        Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'SwiftDesk: AI Chatbot Script',
            'slug' => 'swiftdesk', 'price_cents' => 8500, 'status' => 'live',
        ]);
        config(['services.gemini.key' => 'test-key', 'services.indexnow.key' => 'abc123']);
        Setting::put(DraftWriter::WEEKLY_SETTING, '3');
        Setting::put(DraftWriter::AUTO_SETTING, '1');
        $draft = ['title' => 'Automatic replies', 'summary' => 'How to reply.', 'body_markdown' => implode(' ', array_map(fn (int $i) => "word$i", range(1, 700))).$mark, 'faqs' => []];
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($draft)]]]]]]),
            'api.indexnow.org/*' => Http::response(),
        ]);

        $this->artisan('blog:write-draft')->assertSuccessful();
        $this->artisan('blog:write-draft')->assertSuccessful();

        $article = Article::whereNotNull('ai_drafted_at')->sole();
        $this->assertSame('how to reply to whatsapp customers automatically', $article->keyword);
        $this->assertSame($status, $article->status);
        Http::assertSentCount($status === 'approved' ? 2 : 1);
    }

    public function test_free_tools_open_and_mention_a_matching_script(): void
    {
        $this->product(['title' => 'swiftsms', 'slug' => 'swiftsms']);

        $this->get(route('tools.index'))->assertOk()->assertSee('SMS length');
        $this->get(route('tools.show', 'sms-length-calculator'))->assertOk()->assertSee('/market/swiftsms')->assertSee('Link to this page');
        $this->get(route('tools.show', 'spf-dmarc-generator'))->assertOk()->assertDontSee('/market/swiftsms');
        $this->get(route('tools.show', 'email-warmup-planner'))->assertOk();
        $this->get('/tools/unknown')->assertNotFound();
        $this->get(route('seo.sitemap'))->assertSee('/tools/sms-length-calculator');
    }
}
