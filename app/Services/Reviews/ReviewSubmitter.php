<?php

namespace App\Services\Reviews;

use App\Models\AuditLog;
use App\Models\License;
use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewRequest;
use App\Models\User;
use App\Support\ReviewSettings;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Saves what a customer writes, whether signed in or through their personal link. */
class ReviewSubmitter
{
    public const MAX_SCREENSHOTS = 4;

    private const BLOCKED = '/\b(viagra|cialis|casino|betting|forex signals?|porn|xxx|escorts?|loan offer|crypto recovery|hack(?:er|ing) service|fuck\w*|bitch\w*|nigger\w*|cunt\w*)\b/iu';

    public function __construct(private ReviewImages $images) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
            'display_name' => ['nullable', 'string', 'max:60'],
            'country' => ['nullable', 'string', 'max:60'],
            'product_version' => ['nullable', 'string', 'max:40', 'regex:/^v?[0-9][0-9A-Za-z.\-+]*$/'],
            'avatar' => ['nullable', ...ReviewImages::RULES],
            'screenshots' => ['nullable', 'array', 'max:'.self::MAX_SCREENSHOTS],
            'screenshots.*' => ReviewImages::RULES,
            'remove_screenshots' => ['nullable', 'array'],
            'remove_screenshots.*' => ['integer'],
            'scores' => ['nullable', 'array:'.implode(',', array_keys(Review::CATEGORIES))],
            'scores.*' => ['nullable', 'integer', 'between:1,5'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'rating.required' => 'Pick a star rating.',
            'body.min' => 'Please write at least one full sentence.',
            'screenshots.max' => 'You can add up to '.self::MAX_SCREENSHOTS.' screenshots.',
            'product_version.regex' => 'Write the version as a number, such as 1.2.0.',
        ];
    }

    /** The licence that lets this customer review the script, a paid one first. */
    public static function licenceFor(?User $user, Product $product): ?License
    {
        if (! $user) {
            return null;
        }

        return $user->licenses()->where('product_id', $product->id)->where('status', '!=', 'revoked')->with('orderItem.order')->get()
            ->sortByDesc(fn (License $license) => self::isPaid($license))->first();
    }

    public static function isPaid(?License $license): bool
    {
        return $license?->orderItem?->order?->status === 'paid';
    }

    /** @param  array<string, mixed>  $data  validated against rules() */
    public function save(Request $request, Product $product, array $data, ?User $customer, ?License $license, ?ReviewRequest $invite = null): Review
    {
        $existing = $customer ? Review::where('product_id', $product->id)->where('customer_id', $customer->id)->first() : $invite?->review;
        $license ??= $invite?->license;
        $verified = self::isPaid($license);

        $values = [
            'rating' => (int) $data['rating'],
            'title' => $this->clean($data['title'] ?? null),
            'body' => trim(preg_replace("/\n{3,}/", "\n\n", strip_tags($data['body']))),
            'display_name' => $this->clean($data['display_name'] ?? null) ?? Review::shortName($customer?->name ?? $invite?->name),
            'country' => $this->clean($data['country'] ?? null),
            'product_version' => ltrim((string) ($data['product_version'] ?? ''), 'v') ?: null,
            'source' => $verified ? 'purchase' : ($license ? 'licence' : 'invite'),
            'is_verified' => $verified || ($existing?->is_verified ?? false),
            'license_id' => $license?->id,
        ];
        foreach (array_keys(Review::CATEGORIES) as $category) {
            $values['rating_'.$category] = isset($data['scores'][$category]) ? (int) $data['scores'][$category] : null;
        }

        $values['flag_reason'] = $this->suspicion($values, $existing);
        // The same rule for one star and five: the rating never decides.
        $publish = ReviewSettings::get('auto_publish') && $verified && ! $values['flag_reason'];
        $values += ['status' => $publish ? 'published' : 'pending', 'moderation_reason' => null, 'moderation_note' => null];

        $removed = [];
        $review = DB::transaction(function () use ($request, $product, $customer, $existing, $values, $data, $invite, &$removed): Review {
            $review = $existing ?? new Review(['product_id' => $product->id, 'customer_id' => $customer?->id]);
            $before = $existing ? Arr::only($existing->getAttributes(), ['rating', 'title', 'body', 'status']) : null;

            if ($request->hasFile('avatar')) {
                $removed[] = $review->avatar_path;
                $values['avatar_path'] = $this->images->avatar($request->file('avatar'));
            }
            $review->fill($values + ($existing ? ['edited_at' => now()] : []))->save();

            foreach ($review->media()->whereIn('id', $data['remove_screenshots'] ?? [])->get() as $media) {
                $removed[] = $media->path;
                $media->delete();
            }
            $room = self::MAX_SCREENSHOTS - $review->media()->count();
            foreach (array_slice(array_filter((array) $request->file('screenshots'), fn ($file) => $file instanceof UploadedFile), 0, max(0, $room)) as $file) {
                $review->media()->create(['path' => $this->images->screenshot($file)]);
            }

            ReviewRequest::where('product_id', $product->id)->whereIn('status', ['draft', 'active', 'done'])
                ->where(fn ($query) => $query->whereKey($invite?->id)->when($customer, fn ($query) => $query->orWhere('customer_id', $customer->id)))
                ->get()->each(fn (ReviewRequest $reviewRequest) => $reviewRequest->complete($review));

            AuditLog::record($before ? 'review.edited_by_customer' : 'review.submitted', $review, $before ? ['before' => $before] : ['source' => $review->source]);

            return $review;
        });

        Storage::disk('public')->delete(array_filter($removed));
        ReviewStats::refresh($product->id);

        return $review;
    }

    private function clean(?string $text): ?string
    {
        return Str::squish(strip_tags((string) $text)) ?: null;
    }

    /** Anything here holds the review for a person to look at, never rejects it. */
    private function suspicion(array $values, ?Review $existing): ?string
    {
        $text = $values['title'].' '.$values['body'].' '.$values['display_name'];

        return match (true) {
            preg_match('#https?://|www\.|\b[a-z0-9-]+\.(?:com|net|org|xyz|top|shop|ru|info)\b#i', $text) === 1 => 'Contains a link',
            preg_match(self::BLOCKED, $text) === 1 => 'Contains blocked words',
            preg_match('/[\w.+-]+@[\w-]+\.\w+|\+?\d[\d\s().-]{8,}\d/', $text) === 1 => 'May contain contact details',
            preg_match('/(.)\1{9,}/u', $text) === 1 => 'Repeated characters',
            Review::where('fingerprint', Review::fingerprintOf($values['body']))->when($existing, fn ($query) => $query->whereKeyNot($existing->id))->exists() => 'Same text as another review',
            default => null,
        };
    }
}
