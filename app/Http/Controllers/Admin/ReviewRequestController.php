<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EmailStep;
use App\Models\Lead;
use App\Models\License;
use App\Models\Product;
use App\Models\ReviewCampaign;
use App\Models\ReviewRequest;
use App\Notifications\ReviewRequestEmail;
use App\Services\Reviews\Import\FeedbackReader;
use App\Services\Reviews\Import\SpreadsheetReader;
use App\Services\Reviews\ReviewRequester;
use App\Support\LeadOffer;
use App\Support\Nav;
use App\Support\ReviewSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** Automatic review requests, and one-off campaigns to earlier customers. */
class ReviewRequestController extends Controller
{
    public function index(Request $request, ReviewRequester $requester): View
    {
        $status = array_key_exists((string) $request->query('status'), ReviewRequest::STATUSES) ? $request->query('status') : null;

        return view('admin.reviews.requests', $this->page() + [
            'config' => ReviewSettings::all(),
            'blocker' => self::blocker(),
            'overlap' => EmailStep::where('key', 'post-purchase-1')->where('is_enabled', true)->exists(),
            'eligible' => $requester->eligible()->count(),
            'campaigns' => ReviewCampaign::withCount(['requests', 'requests as sent_count' => fn ($query) => $query->where('sent_count', '>', 0), 'requests as reviewed_count' => fn ($query) => $query->where('status', 'reviewed')])->latest('id')->limit(20)->get(),
            'requests' => ReviewRequest::with('product', 'campaign')->when($status, fn ($query) => $query->where('status', $status), fn ($query) => $query->where('status', '!=', 'draft'))->latest('updated_at')->paginate(25)->withQueryString(),
            'status' => $status,
            'products' => Product::software()->live()->orderBy('title')->pluck('title', 'id'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'request_trigger' => ['required', Rule::in(['purchase', 'activation'])],
            'days' => ['required', 'array', 'size:3'],
            'days.0' => ['required', 'integer', 'min:1', 'max:90'],
            'days.1' => ['nullable', 'integer', 'gt:days.0', 'max:180'],
            'days.2' => ['nullable', 'integer', 'gt:days.0', 'max:365'],
            'emails' => ['required', 'array', 'size:3'],
            'emails.*.subject' => ['required', 'string', 'max:150'],
            'emails.*.body' => ['required', 'string', 'max:3000'],
        ], ['days.*.gt' => 'Each reminder must come later than the first email.']);
        $days = array_values(array_filter(array_map(intval(...), $data['days'])));
        if ($days !== array_unique($days) || $days !== collect($days)->sort()->values()->all()) {
            return back()->withInput()->withErrors(['days' => 'Put the days in order, each later than the one before.']);
        }

        $enable = $request->boolean('requests_enabled');
        if ($enable && $blocker = self::blocker()) {
            return back()->withInput()->withErrors(['requests_enabled' => $blocker]);
        }

        ReviewSettings::put([
            'requests_enabled' => $enable,
            // Only customers from now on are asked automatically; earlier ones go through a campaign.
            'requests_enabled_at' => $enable ? (ReviewSettings::get('requests_enabled') ? ReviewSettings::get('requests_enabled_at') : now()->toDateTimeString()) : null,
            'request_trigger' => $data['request_trigger'],
            'request_days' => $days,
            'emails' => array_values(array_map(fn (array $email) => ['subject' => $email['subject'], 'body' => str_replace("\r\n", "\n", $email['body'])], $data['emails'])),
        ]);
        AuditLog::record('review_requests.settings_updated', null, ['enabled' => $enable, 'days' => $days, 'trigger' => $data['request_trigger']]);

        return back()->with('status', $enable ? 'Saved. New customers will be asked for a review.' : 'Saved. Automatic requests are off.');
    }

    /** Sends the saved version to the signed-in admin only. */
    public function test(Request $request): RedirectResponse
    {
        $number = $request->validate(['number' => ['required', 'integer', 'between:0,2']])['number'];
        $product = Product::software()->live()->orderByDesc('sales_count')->first() ?? abort(422, 'Publish a script first.');
        $example = (new ReviewRequest(['name' => $request->user()->name, 'email' => $request->user()->email]))->setRelation('product', $product);

        try {
            Notification::route('mail', $request->user()->email)->notifyNow(new ReviewRequestEmail($example, (int) $number, true));
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['number' => 'The test could not be sent. Check the mail server settings in the .env file.']);
        }

        return back()->with('status', 'Test sent to '.$request->user()->email.'.');
    }

    /** Collects the people first. Nothing is sent before the admin has seen the list and started it. */
    public function storeCampaign(Request $request, ReviewRequester $requester): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'audience' => ['required', Rule::in(['buyers', 'contacts'])],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('listing_type', 'software')->where('status', 'live')],
            'file' => ['nullable', 'required_if:audience,contacts', 'file', 'max:5120', 'extensions:csv,txt,xlsx'],
            'real_customers' => ['exclude_unless:audience,contacts', 'accepted'],
        ], ['file.required_if' => 'Choose the file with your customers.', 'real_customers.accepted' => 'Confirm that these people are your customers and may be contacted.']);

        $contacts = [];
        if ($data['audience'] === 'contacts') {
            try {
                $contacts = (new SpreadsheetReader)->rows($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
            } catch (RuntimeException $exception) {
                return back()->withInput()->withErrors(['file' => $exception->getMessage()]);
            }
        }

        $campaign = ReviewCampaign::create(['admin_id' => $request->user()->id, 'name' => $data['name'], 'audience' => $data['audience']]);
        $values = ['review_campaign_id' => $campaign->id, 'status' => 'draft'];
        $skipped = 0;

        if ($data['audience'] === 'buyers') {
            $requester->eligible(isset($data['product_id']) ? (int) $data['product_id'] : null)
                ->eachById(function (License $license) use ($requester, $values, &$skipped): void {
                    $skipped += $requester->add($license, $values) ? 0 : 1;
                }, 200);
        } else {
            $skipped = $this->addContacts($campaign, $contacts, isset($data['product_id']) ? (int) $data['product_id'] : null);
        }

        if (! $campaign->requests()->exists()) {
            $campaign->delete();

            return back()->withInput()->withErrors(['name' => 'Nobody to ask: everyone has reviewed, was asked before, opted out, or could not be matched to a script.']);
        }
        AuditLog::record('review_campaign.created', $campaign, ['people' => $campaign->requests()->count(), 'left_out' => $skipped]);

        return redirect()->route('admin.review-requests.campaign', $campaign)->with('status', 'Check the list below. Nothing has been sent.'.($skipped ? ' '.$skipped.' left out.' : ''));
    }

    public function campaign(ReviewCampaign $campaign): View
    {
        $requests = $campaign->requests()->with('product')->orderBy('id')->paginate(50);
        $example = $requests->first();

        return view('admin.reviews.campaign', $this->page() + [
            'campaign' => $campaign, 'requests' => $requests,
            'withEmail' => $campaign->requests()->whereNotNull('email')->count(),
            'total' => $campaign->requests()->count(),
            'emails' => $example ? collect(array_keys(ReviewSettings::get('request_days')))->map(fn (int $number) => ReviewRequestEmail::text($number, $example->name, $example->product->title)) : collect(),
            'days' => ReviewSettings::get('request_days'),
            'blocker' => self::blocker(),
        ]);
    }

    public function startCampaign(ReviewCampaign $campaign, ReviewRequester $requester): RedirectResponse
    {
        abort_if($campaign->started_at !== null, 422, 'This campaign has already started.');
        if ($campaign->requests()->whereNotNull('email')->exists() && $blocker = self::blocker()) {
            return back()->withErrors(['start' => $blocker]);
        }
        $people = $requester->start($campaign);
        AuditLog::record('review_campaign.started', $campaign, ['people' => $people]);

        return back()->with('status', 'Started for '.$people.' '.str('customer')->plural($people).'. Emails go out over the next minutes, at most one a day per person.');
    }

    public function destroyCampaign(ReviewCampaign $campaign): RedirectResponse
    {
        abort_if($campaign->started_at !== null, 422, 'A started campaign is kept as a record. Stop people one by one instead.');
        AuditLog::record('review_campaign.deleted', $campaign, ['name' => $campaign->name]);
        $campaign->delete();

        return redirect()->route('admin.review-requests.index')->with('status', 'Campaign deleted. Nothing was sent.');
    }

    public function stop(ReviewRequest $reviewRequest): RedirectResponse
    {
        if ($reviewRequest->status === 'draft') {
            $reviewRequest->delete();

            return back()->with('status', 'Taken off the list.');
        }
        $reviewRequest->stop('Stopped by an admin');
        AuditLog::record('review_request.stopped', $reviewRequest);

        return back()->with('status', 'This customer will not be asked again.');
    }

    /** Opens WhatsApp with the message ready. The admin presses send there. */
    public function whatsapp(ReviewRequest $reviewRequest, ReviewRequester $requester): RedirectResponse
    {
        if ($reason = $requester->stopReason($reviewRequest)) {
            $reviewRequest->stop($reason);

            return back()->withErrors(['whatsapp' => 'Not opened: '.Str::lower($reason).'.']);
        }
        abort_unless($reviewRequest->phone && in_array($reviewRequest->status, ['active', 'done'], true), 422);
        $reviewRequest->update(['whatsapp_opened_at' => now()]);
        $first = ReviewRequestEmail::text(0, $reviewRequest->name, $reviewRequest->product->title);
        $text = Str::before($first['body'], "\n\n")."\n\nCould you spare a minute to rate ".$reviewRequest->product->title."? Your honest opinion, good or bad, helps other buyers. No sign-in needed:\n".$reviewRequest->link()."\n\nIf you'd rather not get messages like this, just say so.";

        return redirect()->away('https://wa.me/'.preg_replace('/\D/', '', $reviewRequest->phone).'?text='.rawurlencode($text));
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function addContacts(ReviewCampaign $campaign, array $rows, ?int $productId): int
    {
        $reader = app(FeedbackReader::class);
        $pick = function (array $row, array $names): string {
            foreach ($names as $name) {
                if (($row[$name] ?? '') !== '') {
                    return $row[$name];
                }
            }

            return '';
        };
        $skipped = 0;
        $phones = ReviewRequest::whereNotNull('phone')->get(['phone', 'product_id'])->mapWithKeys(fn (ReviewRequest $request) => [$request->phone.'|'.$request->product_id => true])->all();

        foreach ($rows as $row) {
            $email = Lead::normalizeEmail($pick($row, ['email', 'email address']));
            $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
            $phone = preg_replace('/\D/', '', $pick($row, ['phone', 'whatsapp', 'phone number', 'whatsapp number', 'contact']));
            // Without a country code WhatsApp would open the wrong person or nobody.
            $phone = preg_match('/^[1-9]\d{9,14}$/', $phone) ? $phone : null;
            $product = $reader->product($pick($row, ['product', 'script', 'product name']))?->id ?? $productId;

            if (! $product || (! $email && ! $phone) || isset($phones[$phone.'|'.$product])
                || ! Product::whereKey($product)->software()->live()->exists()
                || ($email && (Lead::where('email', $email)->whereNotNull('unsubscribed_at')->exists() || ReviewRequest::where('email', $email)->where('product_id', $product)->exists()))) {
                $skipped++;

                continue;
            }
            $campaign->requests()->create(['product_id' => $product, 'email' => $email, 'phone' => $phone, 'name' => Str::limit($pick($row, ['name', 'customer', 'customer name', 'full name']), 120, '') ?: null]);
            if ($phone) {
                $phones[$phone.'|'.$product] = true;
            }
        }

        return $skipped;
    }

    private static function blocker(): ?string
    {
        return match (true) {
            ! LeadOffer::postalAddress() => 'Add your business postal address in Email marketing first. These emails must show one by law in many countries.',
            in_array(config('mail.default'), ['log', 'array'], true), str_contains((string) config('mail.mailers.smtp.host'), 'your-provider') => 'Email is not set up on the server yet, so nothing can be sent. Add your mail provider\'s SMTP details to the .env file.',
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function page(): array
    {
        return ['dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('review-requests')];
    }
}
