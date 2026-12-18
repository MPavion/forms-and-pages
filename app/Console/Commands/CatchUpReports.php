<?php

namespace App\Console\Commands;

use App\Services\Reports\ReportDesk;
use Illuminate\Console\Command;

class CatchUpReports extends Command
{
    protected $signature = 'reports:catch-up';

    protected $description = 'Email "your report is ready" links that waited for 8am, and write reports that waited for the monthly AI limit';

    public function handle(ReportDesk $desk): int
    {
        $done = $desk->catchUp();
        $this->info("{$done['emailed']} email(s) sent, {$done['written']} report(s) written.");

        return self::SUCCESS;
    }
}
