<?php

namespace App\Support;

use App\Models\Article;
use App\Models\EmailStep;
use App\Models\LegalPage;
use App\Models\OutreachContact;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\VideoChannel;
use App\Services\Growth\OwnerReports;
use Illuminate\Support\Facades\Storage;

/** Every line is read from the site itself, so nothing has to be ticked by hand. */
class LaunchChecklist
{
    /**
     * @return array<string, list<array{done: bool, label: string, url: string}>>
     */
    public static function site(): array
    {
        $legal = count(LegalPage::published());
        $listed = Submission::whereIn('status', ['submitted', 'listed'])->count();

        return [
            'Set up' => [
                self::item(Analytics::measurementId() !== null, 'Google Analytics connected', 'admin.settings.edit'),
                self::item(Seo::verificationCode() !== null, 'Google Search Console verified', 'admin.settings.edit'),
                self::item(Seo::bingVerificationCode() !== null, 'Bing Webmaster Tools verified (also helps some AI search tools)', 'admin.settings.edit'),
                self::item(filled(Setting::get('support_email')), 'Support email added', 'admin.settings.edit'),
                self::item($legal === count(LegalPage::PAGES), 'Legal pages published ('.$legal.' of '.count(LegalPage::PAGES).')', 'admin.legal.edit'),
                self::item(Setting::get(OwnerReports::RECIPIENT_SETTING) !== null, 'Weekly report and alerts switched on', 'admin.command.index'),
            ],
            'Collect and follow up leads' => [
                self::item(LeadOffer::isEnabled(), 'Email offer shown to visitors', 'admin.emails.index'),
                self::item(LeadOffer::postalAddress() !== '', 'Business address added for emails', 'admin.emails.index'),
                self::item(EmailStep::where('is_enabled', true)->exists(), 'Automatic emails switched on', 'admin.emails.index'),
            ],
            'Bring visitors' => [
                self::item(VideoChannel::exists(), 'YouTube channels added', 'admin.videos.index'),
                self::item(Article::published()->count() >= 5, 'Five articles published', 'admin.articles.index'),
                self::item($listed >= 5, 'Submitted to five directories ('.$listed.' so far)', 'admin.submissions.index'),
                self::item(OutreachContact::where('status', '!=', 'found')->count() >= 10, 'Ten creators or websites contacted', 'admin.outreach.index'),
            ],
        ];
    }

    /**
     * @return array<string, list<array{done: bool, label: string, url: string}>>
     */
    public static function product(Product $product): array
    {
        $edit = fn (bool $done, string $label) => self::item($done, $label, 'admin.products.edit', $product);

        return [
            'Before launch' => [
                $edit($product->isLive(), 'Script is live'),
                $edit(Storage::disk('local')->exists($product->downloadPath()), 'Download file uploaded'),
                $edit($product->currentPriceCents() > 0, 'Price set'),
                $edit($product->banner !== null, 'Banner image added'),
                $edit(filled($product->tagline), 'One-line summary written'),
                $edit(str_word_count(strip_tags((string) $product->description)) >= 150, 'Description has at least 150 words'),
                $edit(filled($product->demo_url), 'Live demo linked'),
                $edit(filled($product->documentation_url), 'Documentation linked'),
                $edit($product->affiliate_pct > 0, 'Partner commission set'),
            ],
            'After launch' => [
                self::item($product->videos()->exists(), 'A YouTube video links to it', 'admin.videos.index'),
                self::item($product->articles()->published()->exists(), 'An article is about it', 'admin.articles.index'),
                self::item($product->articles()->published()->comparisons()->exists(), 'A comparison with a known product is published', 'admin.articles.index'),
                self::item(OutreachContact::where('product_id', $product->id)->where('status', '!=', 'found')->exists(), 'Offered to a creator', 'admin.outreach.index'),
                self::item($product->reviews()->exists(), 'First review received', 'admin.products.edit', $product),
            ],
        ];
    }

    /**
     * @return array{done: bool, label: string, url: string}
     */
    private static function item(bool $done, string $label, string $route, mixed $parameters = []): array
    {
        return ['done' => $done, 'label' => $label, 'url' => route($route, $parameters)];
    }
}
