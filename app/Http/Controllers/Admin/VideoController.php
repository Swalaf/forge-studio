<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Video;
use App\Models\VideoChannel;
use App\Models\Visit;
use App\Services\YouTube\VideoFeed;
use App\Support\Nav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * YouTube channels, the script each video sells, and what each video earned.
 */
class VideoController extends Controller
{
    public function index(): View
    {
        $videos = Video::with(['channel', 'product'])->latest('published_at')->latest('id')->paginate(30);
        $tags = $videos->map(fn (Video $video) => $video->tag());

        return view('admin.videos', $this->page() + [
            'channels' => VideoChannel::withCount('videos')->orderBy('id')->get(),
            'videos' => $videos,
            'visits' => Visit::where('source', 'youtube')->whereIn('content', $tags)->selectRaw('content, count(*) as total')->groupBy('content')->pluck('total', 'content'),
            'sales' => $this->sales()->whereIn('traffic_content', $tags)->selectRaw('traffic_content, count(*) as orders, sum(total_cents) as cents')
                ->groupBy('traffic_content')->toBase()->get()->keyBy('traffic_content'),
            'totals' => [
                ['k' => 'Visits from YouTube', 'v' => number_format(Visit::where('source', 'youtube')->count())],
                ['k' => 'Orders from YouTube', 'v' => number_format($this->sales()->count())],
                ['k' => 'Sales from YouTube', 'v' => Product::money((int) $this->sales()->sum('total_cents'))],
                ['k' => 'Videos without a script', 'v' => number_format(Video::whereNull('product_id')->count())],
            ],
        ]);
    }

    public function storeChannel(Request $request, VideoFeed $feed): RedirectResponse
    {
        $request->validate(['channel' => ['required', 'string', 'max:300']]);
        $id = VideoChannel::idFrom($request->string('channel')->value());

        if (! $id) {
            return back()->withInput()->withErrors(['channel' => 'That is not a channel ID. It starts with UC and has 24 characters. Find it in YouTube under Settings, then Advanced settings.']);
        }

        $channel = VideoChannel::firstOrCreate(['youtube_id' => $id]);

        try {
            $new = $feed->sync($channel);
        } catch (RuntimeException $exception) {
            return back()->with('status', 'Channel added, but its videos could not be read yet. '.$exception->getMessage());
        }

        return back()->with('status', "Added {$channel->name} with {$new} new videos.");
    }

    public function destroyChannel(VideoChannel $channel): RedirectResponse
    {
        $channel->delete();

        return back()->with('status', 'Channel removed. Its videos and their links still work.');
    }

    public function store(Request $request, VideoFeed $feed): RedirectResponse
    {
        $request->validate(['video' => ['required', 'string', 'max:300'], 'title' => ['nullable', 'string', 'max:200']]);
        $id = Video::idFrom($request->string('video')->value());

        if (! $id) {
            return back()->withInput()->withErrors(['video' => 'That is not a YouTube video link.']);
        }
        if ($existing = Video::where('youtube_id', $id)->first()) {
            return redirect()->route('admin.videos.edit', $existing);
        }
        if (! $title = $request->input('title') ?: $feed->title($id)) {
            return back()->withInput()->withErrors(['title' => 'YouTube did not give the title of this video. Type it here and try again.']);
        }

        return redirect()->route('admin.videos.edit', Video::create(['youtube_id' => $id, 'title' => $title]));
    }

    public function edit(Video $video): View
    {
        return view('admin.video-edit', $this->page() + [
            'video' => $video->load(['channel', 'product', 'coupon', 'article']),
            'products' => Product::software()->live()->orderBy('title')->get(),
            'coupons' => Coupon::running()->orderBy('code')->get(),
        ]);
    }

    public function update(Request $request, Video $video): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('listing_type', 'software')],
            'coupon_id' => ['nullable', Rule::exists('coupons', 'id')],
            'transcript' => ['nullable', 'string', 'max:200000'],
        ]);
        $coupon = Coupon::find($data['coupon_id'] ?? null);

        if ($coupon?->product_id && $coupon->product_id !== (int) ($data['product_id'] ?? 0)) {
            return back()->withInput()->withErrors(['coupon_id' => 'That code is for a different script.']);
        }

        $video->update($data + ['show_on_product' => $request->boolean('show_on_product')]);

        return back()->with('status', 'Saved.');
    }

    /** Adds the video to the blog plan, where its article needs the usual approval. */
    public function createArticle(Request $request, Video $video): RedirectResponse
    {
        if ($video->article) {
            return redirect()->route('admin.articles.edit', $video->article);
        }

        $data = $request->validate(['keyword' => ['required', 'string', 'max:150']]);
        $article = Article::plan($data['keyword'], $video->product);

        if (! $article) {
            return back()->withInput()->withErrors(['keyword' => 'There is already an article for that search. Pick another one.']);
        }
        $article->video()->associate($video)->save();

        return redirect()->route('admin.articles.edit', $article)->with('status', 'Added to your ideas. The video will show at the top of the article.');
    }

    /**
     * @return array<string, mixed>
     */
    private function page(): array
    {
        return ['dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('videos')];
    }

    private function sales(): Builder
    {
        return Order::where('status', 'paid')->where('traffic_source', 'youtube');
    }
}
