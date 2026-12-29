<?php

namespace App\Services\Outreach;

use App\Models\OutreachContact;
use App\Models\Product;
use App\Support\FreeTools;
use App\Support\LeadOffer;
use App\Support\Seo;

/**
 * Starts a message from real prices and commissions. It leaves marked gaps for
 * the personal part, and a message with gaps cannot be approved.
 */
class PitchWriter
{
    public const GAP = '[WRITE';

    /**
     * @return array{subject: string, body: string}
     */
    public function write(OutreachContact $contact, string $kind): array
    {
        $draft = match (true) {
            $kind === 'follow_up' => $this->followUp($contact),
            $contact->kind === 'influencer' => $this->influencer($contact),
            default => $this->website($contact),
        };
        $address = LeadOffer::postalAddress();
        $draft['body'] = "Hi {$contact->name},\n\n{$draft['body']}\n\nIf this is not for you, just tell me and I will not write again.\n\n[WRITE: your name]\n".Seo::siteName()."\n".url('/').($address ? "\n".$address : '');

        return $draft;
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function influencer(OutreachContact $contact): array
    {
        $product = $contact->product;
        $about = $product
            ? "We sell {$product->title}".($product->tagline ? ' ('.rtrim($product->tagline, '.').')' : '').': '.route('market.show', $product)
            : 'I run '.Seo::siteName().', a shop for self-hosted PHP and Laravel scripts: '.route('market.browse');
        $offer = $product && $product->affiliate_pct > 0
            ? "If you like it, you can earn {$product->affiliate_pct}% of every sale from your link. Today that is ".Product::money(intdiv($product->currentPriceCents() * $product->affiliate_pct, 100)).' per regular licence.'
            : 'If you find something you like, you can earn a commission on every sale from your link.';

        return [
            'subject' => $product ? "{$product->title} for your audience" : 'A partnership idea',
            'body' => "[WRITE: one specific thing you liked in their work, with its title]\n\n{$about}\n\nWould you like a free copy to try? There is no obligation to post about it, and an honest review is welcome either way.\n\n{$offer} The terms are here: ".route('partners')."\n\nIf you share it, please tell your audience it is a partner link.",
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function website(OutreachContact $contact): array
    {
        $tool = array_key_first(FreeTools::ALL);

        return [
            'subject' => 'A free tool your readers may find useful',
            'body' => "[WRITE: which page of theirs you read, and what was useful in it]\n\nWe made a free ".lcfirst(FreeTools::ALL[$tool]['title']).': '.route('tools.show', $tool)."\nIt needs no sign-up. [WRITE: why it helps the readers of that page, or swap in a better page from ".route('tools.index')." or your blog]\n\nIf you think it would help them, feel free to link to it. Either way, thank you for the article.",
        ];
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function followUp(OutreachContact $contact): array
    {
        $first = $contact->messages->first();

        return [
            'subject' => 'Re: '.($first?->subject ?? 'My earlier email'),
            'body' => 'I wrote to you on '.($first?->sent_at?->format('d M') ?? 'an earlier day').". I know inboxes get busy, so this is my only reminder.\n\n[WRITE: one new reason to reply, such as a new feature or result]",
        ];
    }
}
