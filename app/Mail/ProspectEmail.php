<?php

namespace App\Mail;

use App\Models\ProspectMessage;
use App\Notifications\SequenceEmail;
use App\Support\LeadOffer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** A plain-text message to one business, from the separate outreach mailbox. */
class ProspectEmail extends Mailable
{
    public function __construct(public ProspectMessage $prospectMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.outreach_from'), $this->prospectMessage->prospect->appName()), subject: $this->prospectMessage->subject);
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
            'app' => $this->prospectMessage->prospect->appName(),
            'address' => LeadOffer::postalAddress(),
            'unsubscribe' => $this->unsubscribeUrl(),
        ]);
    }

    private function unsubscribeUrl(): string
    {
        return SequenceEmail::unsubscribeUrl($this->prospectMessage->prospect->email);
    }
}
