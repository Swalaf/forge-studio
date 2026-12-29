<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoChannel;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VideoTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL = 'UC_x5XG1OV2P6uZZ5FSM9Ttw';

    private const BROWSER = ['User-Agent' => 'Mozilla/5.0 (Macintosh) Chrome/140 Safari/537.36', 'Referer' => 'https://www.youtube.com/'];

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function product(): Product
    {
        return Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'SwiftDesk', 'slug' => 'swiftdesk',
            'price_cents' => 8500, 'status' => 'live', 'current_version' => '1.0.0', 'demo_url' => 'https://demo.example.com',
        ]);
    }

    private function video(array $attributes = []): Video
    {
        return Video::create($attributes + ['youtube_id' => 'dQw4w9WgXcQ', 'title' => 'Install SwiftDesk', 'published_at' => now()->subWeek()]);
    }

    private function feed(string $views = '1200'): string
    {
        return <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom">
         <title>Code Channel</title>
         <entry>
          <yt:videoId>dQw4w9WgXcQ</yt:videoId>
          <title>Install a help desk &amp; ticket script</title>
          <published>2026-11-02T09:00:00+01:00</published>
          <media:group><media:description>Step by step.</media:description><media:community><media:statistics views="{$views}"/></media:community></media:group>
         </entry>
        </feed>
        XML;
    }

    public function test_adding_a_channel_reads_its_videos_and_later_checks_keep_my_settings(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('www.youtube.com/feeds/*')->push($this->feed())->push($this->feed('1500'));

        $this->actingAs($this->admin())->post(route('admin.videos.channels.store'), ['channel' => 'https://www.youtube.com/channel/'.self::CHANNEL.'/videos'])->assertSessionHasNoErrors();
        $video = Video::sole();
        $this->assertSame(['Install a help desk & ticket script', 'Step by step.', 1200, '2026-11-02 08:00:00'], [$video->title, $video->description, $video->views, $video->published_at->toDateTimeString()]);

        $video->update(['product_id' => $this->product()->id]);
        $this->artisan('videos:sync')->assertSuccessful();
        $video->refresh();
        $this->assertSame([1500, 'SwiftDesk', 'Code Channel'], [$video->views, $video->product->title, VideoChannel::sole()->name]);
    }

    public function test_a_failed_check_is_shown_and_keeps_the_videos(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        VideoChannel::create(['youtube_id' => self::CHANNEL]);
        $this->video();

        $this->artisan('videos:sync')->assertFailed();

        $this->actingAs($this->admin())->get(route('admin.videos.index'))->assertOk()->assertSee('YouTube returned error 404')->assertSee('Install SwiftDesk');
    }

    #[DataProvider('links')]
    public function test_it_understands_youtube_links(string $link, ?string $id): void
    {
        $this->assertSame($id, Video::idFrom($link));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function links(): array
    {
        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10s', 'dQw4w9WgXcQ'],
            'list first' => ['https://www.youtube.com/watch?list=PL1&v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'share' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'dQw4w9WgXcQ'],
            'short' => ['https://youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'other site' => ['https://example.com/watch?v=dQw4w9WgXcQ', null],
            'channel' => ['https://www.youtube.com/@codechannel', null],
        ];
    }

    public function test_an_older_video_can_be_added_by_link(): void
    {
        Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'Old video'])]);

        $this->actingAs($this->admin())->post(route('admin.videos.store'), ['video' => 'https://youtu.be/dQw4w9WgXcQ'])->assertRedirect(route('admin.videos.edit', Video::sole()));
        $this->assertSame('Old video', Video::sole()->title);
    }

    public function test_the_video_link_counts_one_visit_and_its_sales(): void
    {
        $product = $this->product();
        $coupon = Coupon::create(['code' => 'TUBE10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $video = $this->video(['product_id' => $product->id, 'coupon_id' => $coupon->id]);

        $target = $this->withHeaders(self::BROWSER)->get(route('videos.go', $video))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/market/swiftdesk?', $target);
        $this->withHeaders(self::BROWSER)->get($target)->assertOk()->assertSessionHas('coupon', 'TUBE10');

        $visit = Visit::sole();
        $this->assertSame(['youtube', 'video', $video->tag(), '/market/swiftdesk'], [$visit->source, $visit->medium, $visit->content, $visit->landing_path]);

        $order = Order::create(['number' => 'FM-1', 'customer_id' => User::factory()->create()->id, 'status' => 'paid', 'subtotal_cents' => 8500, 'total_cents' => 7650, 'paid_at' => now()]);
        $order->forceFill(['traffic_source' => 'youtube', 'traffic_content' => $video->tag()])->save();

        $this->actingAs($this->admin())->get(route('admin.videos.index'))->assertOk()
            ->assertViewHas('visits', fn ($visits) => (int) $visits[$video->tag()] === 1)
            ->assertViewHas('sales', fn ($sales) => (int) $sales[$video->tag()]->cents === 7650);
    }

    public function test_the_link_and_text_drop_a_code_that_ended_and_a_script_that_is_hidden(): void
    {
        $product = $this->product();
        $coupon = Coupon::create(['code' => 'TUBE10', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'ends_at' => now()->addDay()]);
        $video = $this->video(['product_id' => $product->id, 'coupon_id' => $coupon->id]);
        $this->assertStringContainsString('TUBE10', $video->descriptionBlock());
        $this->assertStringContainsString('https://demo.example.com', $video->descriptionBlock());

        $this->travel(2)->days();
        $video = $video->fresh();
        $this->assertStringNotContainsString('TUBE10', $video->descriptionBlock().$video->targetUrl());

        $product->update(['status' => 'hidden']);
        $this->assertStringContainsString('/market?', $video->fresh()->targetUrl());
    }

    public function test_a_code_for_another_script_is_refused(): void
    {
        $video = $this->video();
        $coupon = Coupon::create(['code' => 'DESK', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'product_id' => $this->product()->id]);

        $this->actingAs($this->admin())->put(route('admin.videos.update', $video), ['coupon_id' => $coupon->id])->assertSessionHasErrors('coupon_id');
    }

    public function test_a_video_becomes_a_blog_idea_and_shows_in_the_article(): void
    {
        $video = $this->video(['product_id' => $this->product()->id]);

        $this->actingAs($this->admin())->post(route('admin.videos.article', $video), ['keyword' => 'install swiftdesk'])->assertRedirect(route('admin.articles.edit', Article::sole()));
        $article = Article::sole();
        $this->assertSame(['idea', 'SwiftDesk'], [$article->status, $article->product->title]);

        $article->forceFill(['status' => 'approved', 'publish_at' => now()->subHour(), 'body' => 'Text'])->save();
        auth()->logout();
        $this->get($article->url())->assertOk()->assertSee('data-video="dQw4w9WgXcQ"', false)->assertSee('VideoObject', false);
    }

    public function test_a_product_page_shows_a_video_only_when_chosen(): void
    {
        $video = $this->video(['product_id' => $this->product()->id]);
        $this->get(route('market.show', 'swiftdesk'))->assertDontSee('data-video', false);

        $this->actingAs($this->admin())->put(route('admin.videos.update', $video), ['product_id' => $video->product_id, 'show_on_product' => '1'])->assertSessionHasNoErrors();
        $this->get(route('market.show', 'swiftdesk'))->assertSee('data-video="dQw4w9WgXcQ"', false);
    }
}
