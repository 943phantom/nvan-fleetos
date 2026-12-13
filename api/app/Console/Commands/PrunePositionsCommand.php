<?php

namespace App\Console\Commands;

use App\Services\Nvan\PositionRetentionService;
use Illuminate\Console\Command;

class PrunePositionsCommand extends Command
{
    protected $signature = 'nvan:prune-positions
        {--keep-raw=4000 : Keep latest N raw points per subject before downsampling}
        {--bucket-seconds=120 : Downsample bucket size in seconds for older points (default 120 = 2m)}
        {--completed-days=15 : Delete completed trip positions older than N days unless kept}
        {--dry-run : Report changes without deleting}';

    protected $description = 'Keep latest 4,000 raw position points per subject (1/2m for older) and delete completed trip positions after 15 days unless marked keep.';

    public function handle(PositionRetentionService $service): int
    {
        $result = $service->run(
            (int) $this->option('keep-raw'),
            (int) $this->option('bucket-seconds'),
            (int) $this->option('completed-days'),
            (bool) $this->option('dry-run'),
        );

        if (!$result['table_exists']) {
            $this->warn('positions table does not exist; skipping.');
            return self::SUCCESS;
        }

        $mode = $result['dry_run'] ? 'DRY-RUN' : 'APPLIED';
        $this->info(sprintf(
            '[%s] downsample_subjects=%d downsample_deleted=%d trips_scanned=%d trips_pruned=%d trip_points_deleted=%d unattached_deleted=%d',
            $mode,
            $result['downsample_subjects_scanned'],
            $result['downsample_deleted'],
            $result['completed_trips_scanned'],
            $result['completed_trips_pruned'],
            $result['completed_trips_deleted_points'],
            $result['unattached_deleted_points'],
        ));

        return self::SUCCESS;
    }
}
