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
    private const LEDGER_TABLE = 'nvan_position_truncation_runs';

    /**
     * Downsample position history at most ONCE per trip (order_uuid, or subject_uuid when no order).
     * Once a trip exceeds $threshold rows, keeps the latest position inside each $bucketSeconds
     * window (default 2 min), enforces a hard cap of $maxKeep newest downsampled positions,
     * and records the trip in nvan_position_truncation_runs so it is never truncated again.
     *
     * @return array{
     *     table_exists: bool,
     *     trips_scanned: int,
     *     trips_pruned: int,
     *     skipped_already_truncated: int,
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
            'trips_scanned' => 0,
            'trips_pruned' => 0,
            'skipped_already_truncated' => 0,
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

        $hasLedger = Schema::hasTable(self::LEDGER_TABLE);
        $hasOrderUuid = Schema::hasColumn('positions', 'order_uuid');

        $alreadyTruncated = $hasLedger
            ? DB::table(self::LEDGER_TABLE)->pluck('scope_key')->flip()->all()
            : [];

        $scopes = $hasOrderUuid
            ? $this->findOrderScopedGroups($threshold)
            : $this->findSubjectScopedGroups($threshold);

        $summary['trips_scanned'] = count($scopes);

        foreach ($scopes as $scope) {
            $scopeKey = $scope['scope_key'];
            if (isset($alreadyTruncated[$scopeKey])) {
                $summary['skipped_already_truncated']++;
                continue;
            }

            $query = DB::table('positions')->select(['uuid', 'created_at']);
            if ($scope['order_uuid'] !== null) {
                $query->where('order_uuid', $scope['order_uuid']);
            } elseif ($scope['subject_uuid'] !== null) {
                if ($hasOrderUuid) {
                    $query->whereNull('order_uuid');
                }
                $query->where('subject_uuid', $scope['subject_uuid']);
            } else {
                if ($hasOrderUuid) {
                    $query->whereNull('order_uuid');
                }
                $query->whereNull('subject_uuid');
            }

            // Iterate newest first so the latest point in every 2-minute bucket is kept
            $rows = $query
                ->orderByDesc('created_at')
                ->orderByDesc('uuid')
                ->get();

            $originalCount = $rows->count();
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

            $deletedCount = count($toDelete);
            $summary['kept'] += $keptCount;
            $summary['deleted'] += $deletedCount;
            $summary['trips_pruned']++;

            if (!$dryRun) {
                foreach (array_chunk($toDelete, self::DELETE_CHUNK_SIZE) as $chunk) {
                    DB::table('positions')->whereIn('uuid', $chunk)->delete();
                }

                if ($hasLedger) {
                    $now = now();
                    DB::table(self::LEDGER_TABLE)->insert([
                        'scope_key' => $scopeKey,
                        'order_uuid' => $scope['order_uuid'],
                        'subject_uuid' => $scope['subject_uuid'],
                        'original_count' => $originalCount,
                        'kept_count' => $keptCount,
                        'deleted_count' => $deletedCount,
                        'threshold' => $threshold,
                        'bucket_seconds' => $bucketSeconds,
                        'max_keep' => $maxKeep,
                        'truncated_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        return $summary;
    }

    /**
     * @return array<int, array{scope_key: string, order_uuid: ?string, subject_uuid: ?string}>
     */
    private function findOrderScopedGroups(int $threshold): array
    {
        $scopes = [];

        $orderGroups = DB::table('positions')
            ->whereNotNull('order_uuid')
            ->selectRaw('order_uuid, COUNT(*) as total')
            ->groupBy('order_uuid')
            ->having('total', '>', $threshold)
            ->get();

        foreach ($orderGroups as $g) {
            $orderUuid = (string) $g->order_uuid;
            $scopes[] = [
                'scope_key' => 'order:' . $orderUuid,
                'order_uuid' => $orderUuid,
                'subject_uuid' => null,
            ];
        }

        $nonOrderGroups = DB::table('positions')
            ->whereNull('order_uuid')
            ->selectRaw('subject_uuid, COUNT(*) as total')
            ->groupBy('subject_uuid')
            ->having('total', '>', $threshold)
            ->get();

        foreach ($nonOrderGroups as $g) {
            $subjectUuid = $g->subject_uuid !== null ? (string) $g->subject_uuid : null;
            $scopes[] = [
                'scope_key' => 'subject:' . ($subjectUuid ?? 'unassigned'),
                'order_uuid' => null,
                'subject_uuid' => $subjectUuid,
            ];
        }

        return $scopes;
    }

    /**
     * @return array<int, array{scope_key: string, order_uuid: ?string, subject_uuid: ?string}>
     */
    private function findSubjectScopedGroups(int $threshold): array
    {
        $scopes = [];

        $groups = DB::table('positions')
            ->selectRaw('subject_uuid, COUNT(*) as total')
            ->groupBy('subject_uuid')
            ->having('total', '>', $threshold)
            ->get();

        foreach ($groups as $g) {
            $subjectUuid = $g->subject_uuid !== null ? (string) $g->subject_uuid : null;
            $scopes[] = [
                'scope_key' => 'subject:' . ($subjectUuid ?? 'unassigned'),
                'order_uuid' => null,
                'subject_uuid' => $subjectUuid,
            ];
        }

        return $scopes;
    }
}
