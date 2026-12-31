<?php

namespace App\Console\Commands;

use App\Support\GreetingSchedule;
use Illuminate\Console\Command;

/** Sends the greetings staff scheduled on /admin/greetings, when their time comes. Runs every minute (routes/console.php). */
class EmailsGreetingDue extends Command
{
    protected $signature = 'emails:greeting-due';

    protected $description = 'Send greetings whose scheduled time has come';

    public function handle(): int
    {
        foreach (GreetingSchedule::run() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
