<?php

namespace App\Notifications;

use App\Models\EmailStep;
use App\Models\Lead;
use App\Support\LeadOffer;
use App\Support\Seo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;

/**
 * One email of a sequence, always with a working unsubscribe link and the
 * sender's postal address.
 */
class SequenceEmail extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $values  replacements for {name}, {product} and {suggestion}
     */
    public function __construct(public string $stepKey, public string $email, public array $values, public string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Checked again when the queue gets to it, in case they unsubscribed meanwhile. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! Lead::where('email', $this->email)->whereNotNull('unsubscribed_at')->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $step = EmailStep::where('key', $this->stepKey)->firstOrFail();
        $unsubscribe = self::unsubscribeUrl($this->email);
        $link = $this->url.'?'.http_build_query(['utm_source' => 'email', 'utm_medium' => 'email', 'utm_campaign' => $step->key]);

        $message = (new MailMessage)->subject($this->fill($step->subject));

        foreach (preg_split('/\R{2,}/', trim($step->body)) as $index => $paragraph) {
            $line = new HtmlString(nl2br(e($this->fill($paragraph)), false));
            $index === 0 && mb_strlen($paragraph) <= 60 ? $message->greeting($this->fill($paragraph)) : $message->line($line);
        }

        return $message->action($this->fill($step->button), $link)
            ->salutation(new HtmlString(e(Seo::siteName()).'<br><small>'.nl2br(e(LeadOffer::postalAddress()), false)
                .'<br><a href="'.e($unsubscribe).'">Unsubscribe</a></small>'))
            ->withSymfonyMessage(function (Email $mail) use ($unsubscribe): void {
                $mail->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsubscribe.'>');
                $mail->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    public static function unsubscribeUrl(string $email): string
    {
        return URL::signedRoute('unsubscribe', ['email' => $email]);
    }

    private function fill(string $text): string
    {
        $pairs = [];
        foreach ($this->values as $key => $value) {
            $pairs['{'.$key.'}'] = $value;
        }

        return strtr($text, $pairs);
    }
}
