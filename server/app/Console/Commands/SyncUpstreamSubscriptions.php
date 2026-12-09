<?php

namespace App\Console\Commands;

use App\Services\UpstreamSubscription\UpstreamSubscriptionImporter;
use Illuminate\Console\Command;

class SyncUpstreamSubscriptions extends Command
{
    protected $signature = 'upstream-subscriptions:sync';

    protected $description = 'Sync due upstream subscription sources into panel nodes';

    public function handle(UpstreamSubscriptionImporter $importer): int
    {
        $result = $importer->syncDue();
        $this->info("Upstream subscriptions synced: {$result['synced']}, failed: {$result['failed']}");

        return self::SUCCESS;
    }
}
