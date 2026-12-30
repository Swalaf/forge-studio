<?php

namespace App\Services\Prospects;

use App\Models\Product;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Support\Contact;

/** Writes the drafts the owner reads and approves. */
class ProspectWriter
{
    /** Is this pitch usable now? One about a script needs that script to be on sale. */
    public function available(string $pitch): bool
    {
        $title = config("prospects.pitches.$pitch.product");

        return $title === null || $this->product($title) !== null;
    }

    public function pitch(Prospect $prospect): ProspectMessage
    {
        $pitch = config("prospects.pitches.{$prospect->pitch}");
        $product = isset($pitch['product']) ? $this->product($pitch['product']) : null;
        $fill = fn (string $text) => strtr($text, [
            '{business}' => $prospect->name,
            '{price}' => $product ? Product::money($product->currentPriceCents()) : '',
        ]);

        return $this->draft($prospect, 'pitch', $fill($pitch['subject']), $fill($pitch['body'])
            .($product?->demo_url ? "\n\nTry the live demo free: {$product->demo_url}\nDetails and demo login: " : "\n\n")
            .$this->link($prospect, $product ? route('market.show', $product) : $pitch['url'] ?? url($pitch['path']))
            .($prospect->app === 'swiftforge' ? "\n\nIf it is close but not quite right, we can change it or build what you need." : '')
            .$this->whatsApp($prospect)
            ."\n\nI found your address on your public listing on OpenStreetMap. If you have a question, just reply to this email.");
    }

    public function followUp(Prospect $prospect): ProspectMessage
    {
        $first = $prospect->messages()->where('kind', 'pitch')->firstOrFail();

        return $this->draft($prospect, 'follow_up', 'Re: '.$first->subject,
            "I wrote to you on {$first->sent_at->format('j F')} about {$prospect->appName()}. If it is useful to you, reply and I will help you get started.{$this->whatsApp($prospect)}\n\nIf not, there is nothing to do. This is my last message.");
    }

    private function draft(Prospect $prospect, string $kind, string $subject, string $body): ProspectMessage
    {
        return $prospect->messages()->firstOrCreate(['kind' => $kind], [
            'subject' => mb_substr($subject, 0, 200),
            'body' => "Hello {$prospect->name} team,\n\n{$body}\n\nKind regards,\nThe {$prospect->appName()} team",
        ]);
    }

    private function whatsApp(Prospect $prospect): string
    {
        $number = $prospect->app === 'swiftforge' ? Contact::whatsappNumber() : null;

        return $number ? "\n\nFor a faster answer, ask me on WhatsApp: https://wa.me/$number" : '';
    }

    private function link(Prospect $prospect, string $url): string
    {
        return $url.'?'.http_build_query(['utm_source' => 'outreach', 'utm_medium' => 'email', 'utm_campaign' => $prospect->pitch]);
    }

    private function product(string $title): ?Product
    {
        return Product::software()->live()->where('title', $title)->first();
    }
}
