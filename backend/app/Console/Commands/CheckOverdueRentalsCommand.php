<?php

namespace App\Console\Commands;

use App\Services\LateFeeService;
use Illuminate\Console\Command;

class CheckOverdueRentalsCommand extends Command
{
    protected $signature = 'rentals:check-overdue';

    protected $description = 'Detect overdue rentals, update booking status, and generate late-return charges';

    public function handle(LateFeeService $lateFeeService): int
    {
        $count = $lateFeeService->processOverdueBookings();
        $this->info("Processed {$count} overdue rental(s).");

        return self::SUCCESS;
    }
}
