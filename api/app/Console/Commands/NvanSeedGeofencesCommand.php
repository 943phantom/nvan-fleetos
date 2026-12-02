<?php

namespace App\Console\Commands;

use App\Services\Nvan\TelematicsGeofenceService;
use Illuminate\Console\Command;

class NvanSeedGeofencesCommand extends Command
{
    protected $signature = 'nvan:seed-geofences';

    protected $description = 'Idempotently seed Indian NH-48, GIDC, and Port geofence zones for real-time fleet telemetry';

    public function handle(TelematicsGeofenceService $telematics): int
    {
        $count = $telematics->ensureDefaultGeofences();
        $this->info("NVAN geofence zones ready ({$count} zones).");

        return self::SUCCESS;
    }
}
