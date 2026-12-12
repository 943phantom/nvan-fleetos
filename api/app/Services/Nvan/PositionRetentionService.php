<?php

namespace App\Services\Nvan;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PositionRetentionService
{
    public const DEFAULT_THRESHOLD = 2000;
    public const DEFAULT_BUCKET_SECONDS = 120;
    public const DEFAULT_MAX_KEEP = 4000;
    private const DELETE_CHUNK_SIZE = 500;

    /**
     * Downsample position history per subject once it exceeds $threshold rows.
     * Keeps the latest position inside each $bucketSeconds window (default 2 min),
     * and enforces a hard cap of $maxKeep newest downsampled positions.
     *
     * @return array{
     *     table_exists: bool,
     *     subjects_scanned: int,
     *     subjects_pruned: int,
     *     kept: int,
     *     deleted: int,
     *     dry_run: bool,
     *     threshold: int,
     *     bucket_seconds: int,
     *     max_keep: int
     * }
     */
    public function prune(
        int $threshold = self::DEFAULT_THRESHOLD,
        int $bucketSeconds = self::DEFAULT_BUCKET_SECONDS,
        int $maxKeep = self::DEFAULT_MAX_KEEP,
        bool $dryRun = false,
    ): array {
        $threshold = max(1, $threshold);
        $bucketSeconds = max(1, $bucketSeconds);
        $maxKeep = max(1, $maxKeep);

        $summary = [
            'table_exists' => false,
            'subjects_scanned' => 0,
            'subjects_pruned' => 0,
            'kept' => 0,
            'deleted' => 0,
            'dry_run' => $dryRun,
            'threshold' => $threshold,
            'bucket_seconds' => $bucketSeconds,
            'max_keep' => $maxKeep,
        ];

        if (!Schema::hasTable('positions')) {
            return $summary;
        }

        $summary['table_exists'] = true;

        $subjects = DB::table('positions')
            ->selectRaw('subject_uuid, COUNT(*) as total')
            ->groupBy('subject_uuid')
            ->having('total', '>', $threshold)
            ->get();

        $summary['subjects_scanned'] = $subjects->count();

        foreach ($subjects as $subject) {
            $query = DB::table('positions')
                ->select(['uuid', 'created_at']);

            if ($subject->subject_uuid === null) {
                $query->whereNull('subject_uuid');
            } else {
                $query->where('subject_uuid', $subject->subject_uuid);
            }

            // Iterate newest first so the latest point in every 2-minute bucket is kept
            $rows = $query
                ->orderByDesc('created_at')
                ->orderByDesc('uuid')
                ->get();

            $seenBuckets = [];
            $keptCount = 0;
            $toDelete = [];

            foreach ($rows as $row) {
                $ts = Carbon::parse((string) $row->created_at)->getTimestamp();
                $bucket = (int) floor($ts / $bucketSeconds);

                if (isset($seenBuckets[$bucket]) || $keptCount >= $maxKeep) {
                    $toDelete[] = (string) $row->uuid;
                    continue;
                }

                $seenBuckets[$bucket] = true;
                $keptCount++;
            }

            $summary['kept'] += $keptCount;
            $summary['deleted'] += count($toDelete);

            if (!empty($toDelete)) {
                $summary['subjects_pruned']++;
                if (!$dryRun) {
                    foreach (array_chunk($toDelete, self::DELETE_CHUNK_SIZE) as $chunk) {
                        DB::table('positions')->whereIn('uuid', $chunk)->delete();
                    }
                }
            }
        }

        return $summary;
    }
}
