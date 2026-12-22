<?php

namespace App\Console\Commands;

use App\Services\LateFeeService;
use Illuminate\Console\Command;

class SendRentalRemindersCommand extends Command
{
    protected $signature = 'rentals:send-reminders';

    protected $description = 'Send pickup and return-deadline reminders for active rentals';

    public function handle(LateFeeService $lateFeeService): int
    {
        $count = $lateFeeService->sendUpcomingReminders();
        $this->info("Sent {$count} rental reminder(s).");

        return self::SUCCESS;
    }
}
