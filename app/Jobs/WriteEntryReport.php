<?php

namespace App\Jobs;

use App\Models\EntryReport;
use App\Services\Reports\ReportDesk;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Writes one AI report in the background, so finishing a form is never slowed down by the AI. */
class WriteEntryReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // ReportDesk keeps failures on the report; reports:catch-up picks up anything left waiting.

    public int $timeout = 900;

    public function __construct(public int $reportId, public bool $again = false) {}

    public function handle(ReportDesk $desk): void
    {
        if ($report = EntryReport::with('entry.form', 'guide')->find($this->reportId)) {
            $desk->write($report, $this->again);
        }
    }
}
