<?php

namespace App\Console\Commands;

use App\Services\Nvan\FleetComplianceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class NvanFleetComplianceAlertCommand extends Command
{
    protected $signature = 'nvan:fleet-compliance-alerts {--company=}';

    protected $description = 'Audit PUC, Insurance, Fitness Certificate, National Permit, Road Tax, and Speed Governor expirations across fleet vehicles';

    public function handle(FleetComplianceService $compliance): int
    {
        $company = $this->option('company');
        $summary = $compliance->scanFleetCompliance(is_string($company) && $company !== '' ? $company : null);

        if ($summary['alerts'] !== []) {
            Log::warning('[nvan:fleet-compliance-alerts]', $summary);
        }

        $this->info(sprintf(
            'Audited %d vehicles (expired=%d, critical_7d=%d, warning_30d=%d).',
            $summary['total_vehicles'],
            $summary['expired'],
            $summary['critical_7d'],
            $summary['warning_30d']
        ));

        return self::SUCCESS;
    }
}
