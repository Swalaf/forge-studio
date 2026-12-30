<?php

namespace App\Mail;

use App\Models\Coupon;
use App\Models\ProspectMessage;
use App\Notifications\SequenceEmail;
use App\Support\CallSchedule;
use App\Support\LeadOffer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** A plain-text message to one business, from a separate outreach mailbox. */
class ProspectEmail extends Mailable
{
    public function __construct(public ProspectMessage $prospectMessage, public string $sender) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address($this->sender, $this->prospectMessage->prospect->appName()), subject: $this->prospectMessage->subject);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.prospect', with: [
            'body' => $this->prospectMessage->body,
            'extras' => $this->extras(),
            'app' => $this->prospectMessage->prospect->appName(),
            'address' => LeadOffer::postalAddress(),
            'unsubscribe' => $this->unsubscribeUrl(),
        ]);
    }

    /**
     * Added when it is sent, so a draft never promises a discount that has ended.
     *
     * @return list<string>
     */
    private function extras(): array
    {
        if ($this->prospectMessage->prospect->app !== 'swiftforge' || $this->prospectMessage->kind !== 'pitch') {
            return [];
        }

        $coupon = Coupon::siteWide(null);

        return array_values(array_filter([
            $coupon ? 'P.S. '.$coupon->label().($coupon->first_purchase_only ? ' your first script' : ' every script').' with code '.$coupon->code.'.' : null,
            CallSchedule::isOpen() ? 'Prefer to talk first? Book a free call: '.route('calls.create') : null,
        ]));
    }

    private function unsubscribeUrl(): string
    {
        return SequenceEmail::unsubscribeUrl($this->prospectMessage->prospect->email);
    }
}
