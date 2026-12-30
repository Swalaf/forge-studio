<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Bundle;
use App\Models\Category;
use App\Models\LegalPage;
use App\Models\Product;
use App\Support\FreeTools;
use App\Support\Seo;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Machine-readable files for search engines and AI assistants:
 * sitemap.xml and llms.txt (robots.txt is a static file in public/).
 */
class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $urls = [
            ['loc' => route('home'), 'priority' => '1.0', 'changefreq' => 'daily'],
            ['loc' => route('market.browse'), 'priority' => '0.9', 'changefreq' => 'daily'],
            ['loc' => route('demos'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('calls.create'), 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => route('acquisitions.index'), 'priority' => '0.6', 'changefreq' => 'weekly'],
            ['loc' => route('developers.licensing'), 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => route('hire-us'), 'priority' => '0.5', 'changefreq' => 'monthly'],
        ];

        foreach (Category::query()->whereHas('products', fn ($q) => $q->software()->live())->orderBy('name')->get() as $category) {
            $urls[] = ['loc' => route('market.browse', ['category' => $category->slug]), 'priority' => '0.7', 'changefreq' => 'weekly'];
        }

        foreach (Product::software()->live()->with('banner')->latest('updated_at')->get() as $product) {
            $urls[] = [
                'loc' => route('market.show', $product),
                'lastmod' => $product->updated_at?->toAtomString(),
                'priority' => '0.8',
                'changefreq' => 'weekly',
                'image' => Seo::absolute($product->banner?->url()),
                'title' => $product->title,
            ];
        }

        foreach ($this->bundles() as $bundle) {
            $urls[] = ['loc' => route('bundles.show', $bundle), 'lastmod' => $bundle->updated_at?->toAtomString(), 'priority' => '0.7', 'changefreq' => 'weekly'];
        }

        foreach (Product::acquisition()->live()->where(fn ($q) => $q->whereNull('acquisition_status')->orWhere('acquisition_status', '!=', 'sold'))->get() as $listing) {
            $urls[] = ['loc' => route('acquisitions.show', $listing), 'lastmod' => $listing->updated_at?->toAtomString(), 'priority' => '0.5', 'changefreq' => 'weekly'];
        }

        foreach (['tools.index', 'partners', ...($this->articles()->isEmpty() ? [] : ['blog.index', 'compare.index'])] as $page) {
            $urls[] = ['loc' => route($page), 'priority' => '0.6', 'changefreq' => 'weekly'];
        }
        foreach (array_keys(LegalPage::published()) as $slug) {
            $urls[] = ['loc' => route('legal.show', $slug), 'priority' => '0.3', 'changefreq' => 'yearly'];
        }
        foreach (array_keys(FreeTools::ALL) as $tool) {
            $urls[] = ['loc' => route('tools.show', $tool), 'priority' => '0.7', 'changefreq' => 'monthly'];
        }
        foreach ($this->articles() as $article) {
            $urls[] = ['loc' => $article->url(), 'lastmod' => $article->lastChangedAt()->toAtomString(), 'priority' => '0.6', 'changefreq' => 'monthly'];
        }

        return response()->view('seo.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** @return Collection<int, Bundle> */
    private function bundles(): Collection
    {
        return once(fn () => Bundle::live()->with('products')->get()->filter->isAvailable()->values());
    }

    /** @return Collection<int, Article> */
    private function articles(): Collection
    {
        return once(fn () => Article::published()->latest('publish_at')->get());
    }

    public function feed(): Response
    {
        return response()->view('seo.feed', ['articles' => $this->articles()->take(30)])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    public function llms(): Response
    {
        $site = Seo::siteName();
        $products = Product::software()->live()->with('category')->orderBy('title')->get();

        $out = ["# {$site}", '', '> '.Seo::defaultDescription(), ''];
        $out[] = "{$site} is a marketplace for self-hosted PHP and Laravel scripts. Every purchase comes with a licence key that activates the script on the buyer's domain, access to updates, ".config('support.free_months', 1).' month of free developer support, optional paid installation, and checkout by card, bank transfer or crypto. Prices are in US dollars, and buyers can be in any country.';
        $out[] = '';
        $out[] = '## Scripts for sale';
        $out[] = '';
        foreach ($products as $p) {
            $line = "- [{$p->title}](".route('market.show', $p).'): '.Seo::describe($p->tagline, $p->description).' Price: '.$p->priceFormatted().' (USD).';
            if ($p->category) {
                $line .= ' Category: '.$p->category->name.'.';
            }
            $out[] = $line;
        }
        $out[] = '';
        if ($this->bundles()->isNotEmpty()) {
            $out[] = '## Bundles';
            $out[] = '';
            foreach ($this->bundles() as $bundle) {
                $out[] = "- [{$bundle->title}](".route('bundles.show', $bundle).'): '.$bundle->products->pluck('title')->join(', ', ' and ').' for '.Product::money($bundle->price_cents).' (USD), '.Product::money($bundle->savingCents()).' less than buying them separately.';
            }
            $out[] = '';
        }
        if ($this->articles()->isNotEmpty()) {
            $out[] = '## Guides and comparisons';
            $out[] = '';
            foreach ($this->articles() as $article) {
                $out[] = "- [{$article->title}]({$article->url()}): ".Seo::describe($article->excerpt);
            }
            $out[] = '';
        }
        $out[] = '## Free tools';
        $out[] = '';
        foreach (FreeTools::ALL as $slug => $tool) {
            $out[] = "- [{$tool['title']}](".route('tools.show', $slug)."): {$tool['description']}";
        }
        $out[] = '';
        $out[] = '## Key pages';
        $out[] = '';
        $out[] = '- [Browse the marketplace]('.route('market.browse').'): all scripts, filter by category, search.';
        $out[] = '- [Live demos]('.route('demos').'): try the scripts free, with a demo login.';
        $out[] = '- [Book a free call]('.route('calls.create').'): talk to the developers, in your own time zone.';
        $out[] = '- [Projects for sale]('.route('acquisitions.index').'): whole software projects available to acquire.';
        $out[] = '- [Hire the studio]('.route('hire-us').'): custom development requests.';
        $out[] = '- [Partner programme]('.route('partners').'): commission rates and terms for people who recommend our scripts.';
        $out[] = '';
        $out[] = '## For developers';
        $out[] = '';
        $out[] = '- [Licensing integration guide]('.route('developers.licensing').'): how sellers connect their script to the licence server (activation, verification, updates).';

        return response(implode("\n", $out)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
