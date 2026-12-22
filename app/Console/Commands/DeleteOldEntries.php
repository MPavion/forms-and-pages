<?php

namespace App\Console\Commands;

use App\Services\Forms\EntryRetention;
use Illuminate\Console\Command;

class DeleteOldEntries extends Command
{
    protected $signature = 'forms:delete-old-entries';

    protected $description = 'Give notice of, then delete, private forms\' entries whose time is up';

    public function handle(EntryRetention $retention): int
    {
        $r = $retention->run();
        $this->info("{$r['noticed']} given notice, {$r['deleted']} deleted, {$r['failed']} failed.");

        return $r['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
