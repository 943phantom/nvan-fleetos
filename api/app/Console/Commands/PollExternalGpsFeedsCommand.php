<?php

namespace App\Console\Commands;

use App\Services\Nvan\ExternalGpsFeedService;
use Illuminate\Console\Command;

class PollExternalGpsFeedsCommand extends Command
{
    protected $signature = 'nvan:poll-external-gps';
    protected $description = 'Poll due inbound external GPS API feeds and write fixes into positions.';

    public function handle(ExternalGpsFeedService $service): int
    {
        $stats = $service->pollDueFeeds();

        $this->info(sprintf(
            'scanned=%d synced=%d succeeded=%d failed=%d',
            $stats['scanned'],
            $stats['synced'],
            $stats['succeeded'],
            $stats['failed'],
        ));

        return self::SUCCESS;
    }
}
