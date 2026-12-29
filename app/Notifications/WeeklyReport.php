<?php

namespace App\Notifications;

use App\Models\Product;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent at once instead of queued, so it still arrives when the queue has stopped. */
class WeeklyReport extends Notification
{
    /**
     * @param  array{goal: int, earned_cents: int, last_month_cents: int, pct: float, forecast_cents: ?int, orders: int}  $goal
     * @param  list<array{label: string, now: int, before: int, money: bool}>  $week
     * @param  array<string, int>  $sources
     * @param  list<array{key: string, urgent: bool, text: string, url: ?string}>  $alerts
     * @param  list<array{count: int, label: string, url: string}>  $waiting
     */
    public function __construct(public array $goal, public array $week, public array $sources, public array $alerts, public array $waiting) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Your week: '.Product::money($this->week[3]['now']).' from '.$this->week[2]['now'].' '.str('order')->plural($this->week[2]['now']))
            ->greeting('Your week')
            ->line('This month you have earned '.Product::money($this->goal['earned_cents']).' of your $'.number_format($this->goal['goal']).' goal ('.$this->goal['pct'].'%).');

        foreach ($this->week as $row) {
            $format = fn (int $value) => $row['money'] ? Product::money($value) : number_format($value);
            $message->line("**{$row['label']}:** {$format($row['now'])} (the week before: {$format($row['before'])})");
        }
        if ($this->sources) {
            $message->line('**Sales came from:** '.collect($this->sources)->map(fn (int $cents, string $source) => $source.' '.Product::money($cents))->implode(', '));
        }
        if ($this->alerts) {
            $message->line('**Problems**')->lines(array_map(fn (array $alert) => '- '.$alert['text'], $this->alerts));
        }
        if ($this->waiting) {
            $message->line('**Waiting for you**')->lines(array_map(fn (array $item) => "- {$item['label']}: {$item['count']}", $this->waiting));
        }

        return $message->action('Open the command centre', route('admin.command.index'));
    }
}
