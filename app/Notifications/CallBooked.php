<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\Seo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the visitor: once when they book, and once more shortly before the call. */
class CallBooked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Booking $booking, public bool $reminder = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** A cancelled or finished call needs no email, even when one was already waiting. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->booking->canBeCancelled();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $time = $this->booking->timeFor($this->booking->timezone);

        return (new MailMessage)
            ->subject(($this->reminder ? 'Your call is soon' : 'Your call is booked').' with '.Seo::siteName())
            ->greeting('Hi '.$this->booking->name.',')
            ->line($this->reminder ? 'This is a reminder of our call.' : 'Thanks for booking a call. It is free, and there is nothing to prepare.')
            ->line('When: '.$time)
            ->line('How: '.$this->booking->howItHappens())
            ->action('See or cancel your booking', $this->booking->link())
            ->attachData($this->booking->calendarFile(), 'call.ics', ['mime' => 'text/calendar']);
    }
}
