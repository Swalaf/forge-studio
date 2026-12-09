<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a buyer their payment didn't go through (failed, underpaid or expired) and how to finish.
 */
class PaymentNotCompleted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Order $order, public string $reason) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $item = $this->order->items->first();
        $retryUrl = match (true) {
            $item?->kind === 'support' && $item->license_id !== null => route('account.licenses.show', $item->license_id),
            $item?->product !== null => route('market.show', $item->product),
            default => route('market.browse'),
        };

        $message = (new MailMessage)->subject(match ($this->reason) {
            'underpaid' => 'Your payment was short — '.$this->order->order_number,
            'expired' => 'Your checkout expired — '.$this->order->order_number,
            default => 'Your payment didn\'t go through — '.$this->order->order_number,
        });

        return match ($this->reason) {
            'underpaid' => $message
                ->line('We received less than the full amount for order '.$this->order->order_number.' ('.$this->order->totalFormatted().'), so it has not been completed.')
                ->line('This usually happens when a crypto network fee was taken from the amount sent. Reply to this email or open a support ticket with your transaction details and we\'ll sort it out.')
                ->action('Contact support', route('account.support.index')),
            'expired' => $message
                ->line('Your checkout for order '.$this->order->order_number.' expired before payment was completed. You have not been charged.')
                ->action('Start again', $retryUrl),
            default => $message
                ->line('Your payment for order '.$this->order->order_number.' ('.$this->order->totalFormatted().') was not successful, and you have not been charged.')
                ->line('You can try again with another card, bank transfer, mobile money or crypto.')
                ->action('Try again', $retryUrl),
        };
    }
}
