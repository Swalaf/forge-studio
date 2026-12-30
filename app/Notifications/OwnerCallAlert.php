<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\CallSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerCallAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  'booked'|'cancelled'|'soon'  $event
     */
    public function __construct(public Booking $booking, public string $event) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;
        $message = (new MailMessage)->subject(match ($this->event) {
            'cancelled' => $booking->name.' cancelled their call',
            'soon' => 'Call soon with '.$booking->name,
            default => $booking->name.' booked a call',
        })
            ->line('When: '.$booking->timeFor(CallSchedule::all()['timezone']))
            ->line('About: '.Booking::TOPICS[$booking->topic].($booking->product ? ' ('.$booking->product->title.')' : ''))
            ->line('Email: '.$booking->email.($booking->phone ? ', WhatsApp: +'.$booking->phone : ''));

        if ($booking->message) {
            $message->line('They wrote: '.$booking->message);
        }

        return $message->action('Open your calls', route('admin.calls.index'));
    }
}
