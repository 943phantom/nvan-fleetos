<?php

namespace App\Console\Commands;

use App\Services\Nvan\HsnMatcherService;
use Illuminate\Console\Command;

class NvanSeedHsnCommand extends Command
{
    protected $signature = 'nvan:seed-hsn';

    protected $description = 'Seed the local Indian CBIC HSN catalog and cargo risk profiles';

    public function handle(HsnMatcherService $matcher): int
    {
        $count = $matcher->ensureSeeded();
        $this->info("NVAN HSN catalog ready ({$count} codes).");

        return self::SUCCESS;
    }
}
