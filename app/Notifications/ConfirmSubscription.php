<?php

namespace App\Notifications;

use App\Support\LeadOffer;
use App\Support\Seo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class ConfirmSubscription extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $leadId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your email for '.Seo::siteName())
            ->greeting('One click to confirm')
            ->line(LeadOffer::isEnabled() && LeadOffer::get('lead_offer_reward') !== ''
                ? 'Confirm your email to get what you asked for, plus occasional tips and offers from '.Seo::siteName().'.'
                : 'Confirm your email to get occasional tips and offers from '.Seo::siteName().'.')
            ->action('Confirm my email', URL::temporarySignedRoute('subscribe.confirm', now()->addDays(7), ['lead' => $this->leadId]))
            ->line('If you did not ask for this, ignore this email and you will not hear from us.');
    }
}
