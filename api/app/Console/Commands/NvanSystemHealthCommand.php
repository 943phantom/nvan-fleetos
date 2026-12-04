<?php

namespace App\Console\Commands;

use App\Services\Nvan\EnterpriseHardeningService;
use Illuminate\Console\Command;

class NvanSystemHealthCommand extends Command
{
    protected $signature = 'nvan:verify-system-health';

    protected $description = 'Verify FleetOS database, cache RTT, immutable audit chain, and R2 DR backup readiness.';

    public function handle(EnterpriseHardeningService $hardening): int
    {
        $diag = $hardening->runSystemDiagnostics();
        $this->line(json_encode($diag, JSON_PRETTY_PRINT));

        return $diag['status'] === 'HEALTHY' ? self::SUCCESS : self::FAILURE;
    }
}
