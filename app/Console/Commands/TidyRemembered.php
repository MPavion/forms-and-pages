<?php

namespace App\Console\Commands;

use App\Models\RememberedPerson;
use Illuminate\Console\Command;

class TidyRemembered extends Command
{
    protected $signature = 'forms:tidy-remembered';

    protected $description = 'Delete "Remember me" details that have run out or that the person asked us to forget';

    public function handle(): int
    {
        $n = RememberedPerson::where('expires_at', '<=', now())->orWhereNotNull('forgotten_at')->delete();
        $this->info($n.' remembered person(s) deleted.');

        return self::SUCCESS;
    }
}
