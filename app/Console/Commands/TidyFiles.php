<?php

namespace App\Console\Commands;

use App\Services\Forms\FormDesk;
use Illuminate\Console\Command;

class TidyFiles extends Command
{
    protected $signature = 'forms:tidy-files';

    protected $description = 'Delete uploaded documents older than each form\'s keep-for period';

    public function handle(FormDesk $desk): int
    {
        $this->info($desk->deleteOldFiles().' file(s) deleted.');

        return self::SUCCESS;
    }
}
