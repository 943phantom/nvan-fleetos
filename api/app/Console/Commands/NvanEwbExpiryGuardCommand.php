<?php

namespace App\Console\Commands;

use App\Services\Nvan\EwayBillExpiryGuardService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class NvanEwbExpiryGuardCommand extends Command
{
    protected $signature = 'nvan:ewb-expiry-guard';

    protected $description = 'Scan active e-Way Bills and trigger 4h/2h expiry warnings and expired statuses';

    public function handle(EwayBillExpiryGuardService $guard): int
    {
        $result = $guard->scanExpiringBills();

        if ($result['alerts'] !== []) {
            Log::warning('[nvan:ewb-expiry-guard]', $result);
        }

        $this->info(sprintf(
            'Scanned %d e-Way Bills (4h=%d, 2h=%d, expired=%d).',
            $result['scanned'],
            $result['warning_4h'],
            $result['critical_2h'],
            $result['expired']
        ));

        return self::SUCCESS;
    }
}
