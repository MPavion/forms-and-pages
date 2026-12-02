<?php

namespace App\Console\Commands;

use App\Services\Forms\FormDesk;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'forms:remind';

    protected $description = 'Email people who stopped part way (8am to 8pm UK time only)';

    public function handle(FormDesk $desk): int
    {
        $this->info($desk->remind().' reminder(s) sent.');

        return self::SUCCESS;
    }
}
