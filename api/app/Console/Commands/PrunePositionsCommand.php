<?php

namespace App\Console\Commands;

use App\Services\Nvan\PositionRetentionService;
use Illuminate\Console\Command;

class PrunePositionsCommand extends Command
{
    protected $signature = 'nvan:prune-positions
        {--threshold=2000 : Trigger 2-minute downsampling when a subject exceeds this many rows}
        {--bucket-seconds=120 : Time bucket window in seconds (default 120 = 2 minutes)}
        {--max-keep=4000 : Maximum downsampled position points to retain per subject}
        {--dry-run : Report how many positions would be deleted without deleting}';

    protected $description = 'Downsample positions above threshold to 1 point per 2 minutes (max 4,000 per subject).';

    public function handle(PositionRetentionService $service): int
    {
        $result = $service->prune(
            (int) $this->option('threshold'),
            (int) $this->option('bucket-seconds'),
            (int) $this->option('max-keep'),
            (bool) $this->option('dry-run'),
        );

        if (!$result['table_exists']) {
            $this->warn('positions table does not exist; skipping retention.');
            return self::SUCCESS;
        }

        $mode = $result['dry_run'] ? 'DRY-RUN' : 'APPLIED';
        $this->info(sprintf(
            '[%s] subjects_scanned=%d subjects_pruned=%d kept=%d deleted=%d (threshold=%d bucket=%ds max_keep=%d)',
            $mode,
            $result['subjects_scanned'],
            $result['subjects_pruned'],
            $result['kept'],
            $result['deleted'],
            $result['threshold'],
            $result['bucket_seconds'],
            $result['max_keep'],
        ));

        return self::SUCCESS;
    }
}
