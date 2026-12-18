<?php

namespace App\Notifications;

use App\Support\Seo;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent straight away (not queued) when a sign-in email or password changes,
 * so the owner hears about it even if no queue worker is running.
 */
class AccountSecurityChanged extends Notification
{
    use Queueable;

    /** @param 'email'|'email_new'|'password' $change */
    public function __construct(public string $change, public string $name, public ?string $newEmail = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = Seo::siteName();
        $help = 'If you did not make this change, reset your password now and contact support.';

        return match ($this->change) {
            'email' => (new MailMessage)
                ->subject("Your {$site} sign-in email was changed")
                ->greeting('Hi '.$this->name.',')
                ->line("The email address for your {$site} account was changed to {$this->newEmail}. This address will no longer be used to sign in.")
                ->line($help)
                ->action('Reset password', route('password.request')),
            'email_new' => (new MailMessage)
                ->subject("This is now your {$site} sign-in email")
                ->greeting('Hi '.$this->name.',')
                ->line("From now on, sign in to {$site} with {$this->newEmail}. Order emails and licence updates will come here too.")
                ->action('Open your account', route('security.edit')),
            default => (new MailMessage)
                ->subject("Your {$site} password was changed")
                ->greeting('Hi '.$this->name.',')
                ->line("The password for your {$site} account was just changed, and other devices were signed out.")
                ->line($help)
                ->action('Reset password', route('password.request')),
        };
    }
}
