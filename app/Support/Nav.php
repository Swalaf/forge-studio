<?php

namespace App\Support;

use App\Models\AcquisitionBid;
use App\Models\AcquisitionOffer;
use App\Models\Article;
use App\Models\Booking;
use App\Models\Product;
use App\Models\ProductVersion;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Builds the sidebar nav-group arrays for the three dashboards. Mirrors the
 * `navGroups`/`navItems` arrays hardcoded in the Forge Admin/Author/Customer
 * mockups, but with real counts pulled from the database.
 */
class Nav
{
    public static function admin(string $active): array
    {
        $reviewCount = ProductVersion::where('status', 'pending')->count();
        $requestCount = ServiceRequest::where('status', 'open')->count();
        $ticketCount = Ticket::whereIn('status', ['open', 'breaching'])->count();
        $acquisitionCount = Product::acquisition()->whereIn('acquisition_status', ['available', 'pending_transfer'])->count();

        return [
            [
                'group' => 'Marketplace',
                'items' => [
                    self::item('overview', 'Overview', 'admin.overview', '◎', $active),
                    self::item('command', 'Command centre', 'admin.command.index', '⚑', $active),
                    self::item('launch', 'Launch checklist', 'admin.launch.index', '☑', $active),
                    self::item('growth', 'Growth & traffic', 'admin.growth.index', '↗', $active),
                    self::item('calls', 'Calls', 'admin.calls.index', '☏', $active, Booking::upcoming()->count() ?: null),
                    self::item('leads', 'Leads', 'admin.leads.index', '☻', $active),
                    self::item('emails', 'Email marketing', 'admin.emails.index', '✉', $active),
                    self::item('blog', 'Blog & keywords', 'admin.articles.index', '✎', $active, Article::where('status', 'draft')->count() ?: null),
                    self::item('videos', 'YouTube', 'admin.videos.index', '▶', $active),
                    self::item('prospects', 'Business leads', 'admin.prospects.index', '⌕', $active),
                    self::item('outreach', 'Outreach', 'admin.outreach.index', '✦', $active),
                    self::item('backlinks', 'Backlinks', 'admin.backlinks.index', '∞', $active),
                    self::item('submissions', 'Listings', 'admin.submissions.index', '☰', $active),
                    self::item('review', 'Review queue', 'admin.review.index', '✓', $active, $reviewCount ?: null),
                    self::item('products', 'Products', 'admin.products.index', '▤', $active),
                    self::item('pricing', 'Countdown pricing', 'admin.pricing.edit', '⏱', $active),
                    self::item('coupons', 'Coupons', 'admin.coupons.index', '✂', $active),
                    self::item('bundles', 'Bundles', 'admin.bundles.index', '⧉', $active),
                    self::item('acquisitions', 'Project sales', 'admin.acquisitions.index', '⬡', $active, $acquisitionCount ?: null),
                    self::item('authors', 'Authors', 'admin.authors.index', '◈', $active),
                    self::item('customers', 'Customers', 'admin.customers.index', '◫', $active),
                ],
            ],
            [
                'group' => 'Reviews & Ratings',
                'items' => [
                    self::item('reviews', 'All reviews', 'admin.reviews.index', '★', $active, Review::where('status', 'pending')->orWhere('open_reports_count', '>', 0)->count() ?: null),
                    self::item('historical', 'Historical testimonials', 'admin.reviews.index', '❝', $active, null, ['tab' => 'imported']),
                    self::item('review-imports', 'Import feedback', 'admin.review-imports.index', '⇪', $active),
                    self::item('review-requests', 'Review requests', 'admin.review-requests.index', '✉', $active),
                    self::item('review-analytics', 'Analytics', 'admin.reviews.analytics', '▥', $active),
                    self::item('sales-figures', 'Sales figures', 'admin.sales-figures.index', 'Σ', $active),
                    self::item('review-settings', 'Settings & badges', 'admin.review-settings.edit', '⚙', $active),
                ],
            ],
            [
                'group' => 'Commerce',
                'items' => [
                    self::item('orders', 'Orders & refunds', 'admin.orders.index', '▦', $active),
                    self::item('licenses', 'Licenses & support', 'admin.licenses.index', '⌸', $active),
                    self::item('payouts', 'Payouts & finance', 'admin.payouts.index', '◇', $active),
                    self::item('affiliates', 'Affiliate commissions', 'admin.affiliates.index', '%', $active),
                    self::item('installations', 'Installation requests', 'admin.installations.index', '⚙', $active),
                ],
            ],
            [
                'group' => 'Studio services',
                'items' => [
                    self::item('requests', 'Service pipeline', 'admin.requests.index', '⇄', $active, $requestCount ?: null),
                    self::item('projects', 'Delivery projects', 'admin.projects.index', '▥', $active),
                ],
            ],
            [
                'group' => 'Operations',
                'items' => [
                    self::item('tickets', 'Support', 'admin.tickets.index', '✉', $active, $ticketCount ?: null),
                    self::item('content', 'Content', 'admin.content.edit', '▧', $active),
                    self::item('legal', 'Legal pages', 'admin.legal.edit', '§', $active),
                    self::item('audit', 'Audit log', 'admin.audit.index', '≡', $active),
                    self::item('settings', 'Settings', 'admin.settings.edit', '⚙', $active),
                    self::item('security', 'Login & security', 'security.edit', '⚿', $active),
                ],
            ],
        ];
    }

    public static function author(string $active): array
    {
        /** @var User $user */
        $user = Auth::user();
        $productCount = Product::where('author_id', $user->id)->software()->count();
        $acquisitionCount = Product::where('author_id', $user->id)->acquisition()->count();
        $submissionCount = ProductVersion::whereHas('product', fn ($q) => $q->where('author_id', $user->id))
            ->whereIn('status', ['pending', 'changes_requested'])->count();
        $reviewCount = Review::whereHas('product', fn ($q) => $q->where('author_id', $user->id))
            ->published()->whereNull('reply_body')->count();
        $ticketCount = Ticket::whereHas('product', fn ($q) => $q->where('author_id', $user->id))
            ->whereIn('status', ['open', 'breaching'])->count();

        $items = [
            self::item('overview', 'Overview', 'author.overview', '◎', $active),
            self::item('products', 'Products', 'author.products.index', '▤', $active, $productCount ?: null),
            self::item('acquisitions', 'Project sales', 'author.acquisitions.index', '⬡', $active, $acquisitionCount ?: null),
            self::item('submissions', 'Submissions', 'author.submissions.index', '✓', $active, $submissionCount ?: null),
            self::item('sales', 'Sales', 'author.sales.index', '▦', $active),
            self::item('payouts', 'Earnings', 'author.payouts.index', '◈', $active),
            self::item('installations', 'Installations', 'author.installations.index', '⚙', $active),
            self::item('affiliate', 'Affiliate', 'author.affiliate.index', '%', $active),
            self::item('reviews', 'Reviews', 'author.reviews.index', '★', $active, $reviewCount ?: null),
            self::item('support', 'Buyer support', 'author.support.index', '✉', $active, $ticketCount ?: null),
            self::item('analytics', 'Analytics', 'author.analytics.index', '▥', $active),
            self::item('settings', 'Settings', 'author.settings.edit', '⚙', $active),
            self::item('security', 'Login & security', 'security.edit', '⚿', $active),
            self::item('licensing', 'Licensing guide', 'developers.licensing', '⚿', $active),
        ];

        return [['group' => null, 'items' => $items]];
    }

    public static function account(string $active): array
    {
        /** @var User $user */
        $user = Auth::user();
        $purchaseCount = $user->orders()->count();
        $licenseCount = $user->licenses()->where('status', 'active')->count();
        $ticketCount = $user->openedTickets()->whereIn('status', ['open', 'waiting', 'breaching'])->count();
        $savedCount = $user->savedItems()->count();
        $serviceCount = $user->serviceProjects()->count();
        $acquisitionCount = AcquisitionOffer::where('buyer_id', $user->id)->count()
            + AcquisitionBid::where('bidder_id', $user->id)->count()
            + Product::where('sold_to_user_id', $user->id)->count();

        $items = [
            self::item('overview', 'Overview', 'account.overview', '◎', $active),
            self::item('purchases', 'Purchases', 'account.purchases.index', '▤', $active, $purchaseCount ?: null),
            self::item('acquisitions', 'Project deals', 'account.acquisitions.index', '⬡', $active, $acquisitionCount ?: null),
            self::item('downloads', 'Downloads', 'account.downloads.index', '↓', $active),
            self::item('licenses', 'Licenses', 'account.licenses.index', '⌸', $active, $licenseCount ?: null),
            self::item('services', 'Service orders', 'account.services.index', '⇄', $active, $serviceCount ?: null),
            self::item('invoices', 'Invoices', 'account.invoices.index', '▦', $active),
            self::item('support', 'Support', 'account.support.index', '✉', $active, $ticketCount ?: null),
            self::item('saved', 'Saved items', 'account.saved.index', '✦', $active, $savedCount ?: null),
            self::item('installations', 'Installations', 'account.installations.index', '⚙', $active),
            self::item('affiliate', 'Affiliate', 'account.affiliate.index', '%', $active),
            self::item('settings', 'Settings', 'account.settings.edit', '⚙', $active),
            self::item('security', 'Login & security', 'security.edit', '⚿', $active),
        ];

        return [['group' => null, 'items' => $items]];
    }

    private static function item(string $key, string $label, string $route, string $mark, string $active, ?int $badge = null, array $query = []): array
    {
        return [
            'label' => $label,
            'route' => $route,
            'query' => $query,
            'mark' => $mark,
            'badge' => $badge,
            'active' => $active === $key,
        ];
    }
}
