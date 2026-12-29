<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent at once instead of queued, because a stopped queue is one of the problems it reports. */
class UrgentAlerts extends Notification
{
    /**
     * @param  list<array{key: string, urgent: bool, text: string, url: ?string}>  $alerts
     */
    public function __construct(public array $alerts) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->error()
            ->subject(count($this->alerts) === 1 ? 'A problem on your site' : count($this->alerts).' problems on your site')
            ->greeting('Your site needs attention')
            ->lines(array_column($this->alerts, 'text'))
            ->action('Open the command centre', route('admin.command.index'));
    }
}
