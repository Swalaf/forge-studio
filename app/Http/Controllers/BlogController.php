<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(): View
    {
        return view('blog.index', [
            'heading' => 'Blog',
            'intro' => 'Guides for choosing, installing and running your own scripts.',
            'articles' => Article::published()->posts()->latest('publish_at')->paginate(12),
        ]);
    }

    public function comparisons(): View
    {
        return view('blog.index', [
            'heading' => 'Comparisons',
            'intro' => 'How our scripts compare with other products, with a source for every fact.',
            'articles' => Article::published()->comparisons()->latest('publish_at')->paginate(12),
        ]);
    }

    public function show(Request $request, Article $article): View|RedirectResponse
    {
        // Admins can preview an article before it is approved.
        abort_unless($article->isPublished() || $request->user()?->role === 'admin', 404);

        if ($request->url() !== $article->url()) {
            return redirect()->to($article->url(), 301);
        }
        $article->load('product.banner', 'video');

        return view('blog.show', [
            'article' => $article,
            'more' => Article::published()->whereKeyNot($article->id)
                ->orderByRaw('case when product_id = ? then 0 else 1 end', [$article->product_id ?? 0])
                ->latest('publish_at')->take(3)->get(),
        ]);
    }
}
