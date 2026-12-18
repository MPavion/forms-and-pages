<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\Forms\SiteBranding;
use App\Services\Reports\BrainClient;
use Illuminate\Console\Command;

/** Fetches each linked website's branding from its brand item in Martin's brain (nightly). */
class SyncSiteBranding extends Command
{
    protected $signature = 'sites:sync-branding';

    protected $description = 'Read each website\'s colour, fonts and logo from its brain brand item';

    public function handle(SiteBranding $branding): int
    {
        if (! BrainClient::ready()) {
            $this->info('The brain is not connected (no brain token under Settings).');

            return self::SUCCESS;
        }
        foreach (Site::whereNotNull('brain_item_id')->get() as $site) {
            $this->line($site->name.': '.($branding->refresh($site) ? 'fetched' : ($site->brain_error ?? 'nothing found')));
        }

        return self::SUCCESS;
    }
}
