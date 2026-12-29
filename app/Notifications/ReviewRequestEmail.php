<?php

namespace App\Notifications;

use App\Models\Review;
use App\Models\ReviewRequest;
use App\Services\Reviews\ReviewRequester;
use App\Support\LeadOffer;
use App\Support\ReviewSettings;
use App\Support\Seo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;

class ReviewRequestEmail extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  bool  $isTest  a copy for the admin, sent whatever the customer's state */
    public function __construct(public ReviewRequest $request, public int $number, public bool $isTest = false)
    {
        $this->onQueue('reviews');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Checked again when the queue gets to it: they may have reviewed or opted out meanwhile. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($this->isTest) {
            return true;
        }
        $request = $this->request->fresh();

        return $request && ! in_array($request->status, ['reviewed', 'stopped'], true) && app(ReviewRequester::class)->stopReason($request) === null;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = self::text($this->number, $this->request->name, $this->request->product->title);
        $link = $this->isTest ? route('market.show', $this->request->product) : $this->request->link();
        $unsubscribe = SequenceEmail::unsubscribeUrl($this->isTest ? $notifiable->routes['mail'] : $this->request->email);
        $message = (new MailMessage)->subject($email['subject']);

        foreach (preg_split('/\R{2,}/', trim($email['body'])) as $index => $paragraph) {
            $index === 0 && mb_strlen($paragraph) <= 60 ? $message->greeting($paragraph) : $message->line(new HtmlString(nl2br(e($paragraph), false)));
        }

        return $message->action('Rate '.$this->request->product->title, $link)
            ->line('The button opens your personal page. You do not need to sign in.')
            ->salutation(new HtmlString(e(Seo::siteName()).'<br><small>'.nl2br(e(LeadOffer::postalAddress()), false)
                .'<br><a href="'.e($unsubscribe).'">Unsubscribe</a></small>'))
            ->withSymfonyMessage(function (Email $mail) use ($unsubscribe): void {
                $mail->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsubscribe.'>');
                $mail->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    /** @return array{subject: string, body: string} */
    public static function text(int $number, ?string $name, string $product): array
    {
        $emails = ReviewSettings::get('emails');
        $email = $emails[$number] ?? end($emails);
        $first = strtok(Review::shortName($name), ' ');
        $pairs = ['{name}' => $first === 'Customer' ? 'there' : $first, '{product}' => $product];

        return ['subject' => strtr($email['subject'], $pairs), 'body' => strtr($email['body'], $pairs)];
    }
}
