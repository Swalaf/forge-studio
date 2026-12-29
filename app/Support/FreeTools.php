<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * Free calculators on the public site. They run in the visitor's browser,
 * so nothing typed into them is sent to us.
 */
class FreeTools
{
    /** "match" lists words in the names of scripts worth mentioning beside the tool. */
    public const ALL = [
        'sms-length-calculator' => [
            'title' => 'SMS length and cost calculator',
            'description' => 'See how many SMS parts a message uses, which characters make it longer, and what it costs to send to a list.',
            'match' => ['sms'],
            'faqs' => [
                ['question' => 'How many characters fit in one SMS?', 'answer' => '160 when every character is in the basic SMS alphabet (GSM-7). If even one character is outside it, such as an emoji or a curly quote, the limit drops to 70 for the whole message.'],
                ['question' => 'Why does a 161-character message count as two?', 'answer' => 'Longer messages are split into parts. Each part needs some room to say how it joins the others, so it holds 153 basic characters, or 67 when the message uses special characters. Providers charge for each part.'],
                ['question' => 'Which characters count twice?', 'answer' => 'In the basic alphabet these take two places each: ^ { } [ ] ~ \\ | and the euro sign.'],
            ],
        ],
        'spf-dmarc-generator' => [
            'title' => 'SPF and DMARC record generator',
            'description' => 'Create the two DNS records that tell inboxes which servers may send email for your domain.',
            'match' => ['mail', 'smtp', 'bulksend'],
            'faqs' => [
                ['question' => 'Can I have two SPF records?', 'answer' => 'No. A domain must have only one SPF record, or checks fail. Put every sending service into the same record.'],
                ['question' => 'Which DMARC policy should I start with?', 'answer' => 'Start with "none". It only sends you reports, so you can find every service that sends for you. Move to "quarantine" and then "reject" once the reports show your real email passes.'],
                ['question' => 'Do I still need DKIM?', 'answer' => 'Yes. DKIM signs each email, and your sending service or server creates that key for you. DMARC passes when SPF or DKIM passes for your own domain.'],
            ],
        ],
        'email-warmup-planner' => [
            'title' => 'Email warm-up planner',
            'description' => 'Plan how many emails to send each day from a new domain or IP address until you reach your normal volume.',
            'match' => ['mail', 'smtp', 'bulksend'],
            'faqs' => [
                ['question' => 'Why warm up a new domain or IP address?', 'answer' => 'Inbox providers do not know a new sender. A sudden large volume looks like spam, so sending is usually increased step by step while people open and reply.'],
                ['question' => 'Who should get the first emails?', 'answer' => 'The people most likely to open them, such as recent customers and new subscribers who asked to hear from you. Never use a bought list.'],
                ['question' => 'What if emails start bouncing or landing in spam?', 'answer' => 'Stop increasing. Go back to the last volume that worked, remove addresses that bounce, and continue once results are steady.'],
            ],
        ],
    ];

    /** A live script related to the tool, if we sell one. */
    public static function product(string $slug): ?Product
    {
        return Product::software()->live()->with('banner')->where(function (Builder $query) use ($slug): void {
            foreach (self::ALL[$slug]['match'] as $word) {
                $query->orWhere('title', 'like', "%{$word}%");
            }
        })->orderByDesc('sales_count')->first();
    }
}
