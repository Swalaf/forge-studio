<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\CallBooked;
use App\Notifications\OwnerCallAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class SendCallReminders extends Command
{
    protected $signature = 'calls:remind';

    protected $description = 'Remind the visitor and the owner of calls that start within the hour';

    public function handle(): int
    {
        // Someone who booked within the last hour still has the confirmation at the top of their inbox.
        $due = Booking::upcoming()->whereNull('reminded_at')->where('starts_at', '<=', now()->addHour())
            ->where('created_at', '<=', now()->subHour())->get();

        foreach ($due as $booking) {
            $booking->update(['reminded_at' => now()]);
            Notification::route('mail', $booking->email)->notify(new CallBooked($booking, reminder: true));
            Notification::send(User::where('role', 'admin')->get(), new OwnerCallAlert($booking, 'soon'));
        }

        $this->info($due->count().' reminders sent.');

        return self::SUCCESS;
    }
}
