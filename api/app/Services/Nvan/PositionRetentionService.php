<?php

namespace App\Services\Nvan;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PositionRetentionService
{
    public const RAW_KEEP_LATEST = 4000;
    public const BUCKET_SECONDS = 120;
    public const COMPLETED_TRIP_RETENTION_DAYS = 15;
    private const DELETE_CHUNK_SIZE = 500;

    /**
     * Run both automatic retention policies:
     * 1. Delete position points belonging to completed trips older than $completedRetentionDays
     *    unless `orders.meta.keep_positions === true`.
     * 2. Keep latest $rawKeepLatest raw position points per subject; downsample all older points
     *    to 1 point per $bucketSeconds (preserving any point inside a kept trip).
     *
     * @return array{
     *     table_exists: bool,
     *     dry_run: bool,
     *     downsample_subjects_scanned: int,
     *     downsample_deleted: int,
     *     completed_trips_scanned: int,
     *     completed_trips_pruned: int,
     *     completed_trips_deleted_points: int,
     *     unattached_deleted_points: int
     * }
     */
    public function run(
        int $rawKeepLatest = self::RAW_KEEP_LATEST,
        int $bucketSeconds = self::BUCKET_SECONDS,
        int $completedRetentionDays = self::COMPLETED_TRIP_RETENTION_DAYS,
        bool $dryRun = false,
    ): array {
        $rawKeepLatest = max(1, $rawKeepLatest);
        $bucketSeconds = max(1, $bucketSeconds);
        $completedRetentionDays = max(1, $completedRetentionDays);

        $summary = [
            'table_exists' => false,
            'dry_run' => $dryRun,
            'downsample_subjects_scanned' => 0,
            'downsample_deleted' => 0,
            'completed_trips_scanned' => 0,
            'completed_trips_pruned' => 0,
            'completed_trips_deleted_points' => 0,
            'unattached_deleted_points' => 0,
        ];

        if (!Schema::hasTable('positions')) {
            return $summary;
        }

        $summary['table_exists'] = true;

        $protectedWindows = $this->getProtectedWindows();
        $hasSoftDeletes = Schema::hasColumn('positions', 'deleted_at');
        $cutoff = now()->subDays($completedRetentionDays);

        // 1. Delete completed trips' positions after 15 days (unless kept)
        if (Schema::hasTable('orders')) {
            $orders = DB::table('orders')
                ->where('status', 'completed')
                ->whereNull('deleted_at')
                ->get([
                    'uuid',
                    'company_uuid',
                    'status',
                    'driver_assigned_uuid',
                    'vehicle_assigned_uuid',
                    'started_at',
                    'dispatched_at',
                    'driver_assigned_at',
                    'created_at',
                    'updated_at',
                    'meta',
                ]);

            foreach ($orders as $order) {
                $meta = $this->decodeMeta($order->meta);

                if (!empty($meta['keep_positions']) || !empty($meta['positions_deleted_at'])) {
                    continue;
                }

                $completedAt = $this->resolveCompletedAt($order, $meta);
                if (!$completedAt || $completedAt->gt($cutoff)) {
                    continue;
                }

                $summary['completed_trips_scanned']++;
                $deleted = $this->deletePositionsForOrderRow($order, $meta, $dryRun);
                $summary['completed_trips_deleted_points'] += $deleted;
                $summary['completed_trips_pruned']++;

                if (!$dryRun) {
                    $meta['positions_deleted_at'] = now()->toIso8601String();
                    $meta['positions_deleted_count'] = $deleted;
                    DB::table('orders')
                        ->where('uuid', $order->uuid)
                        ->update(['meta' => json_encode($meta)]);
                }
            }
        }

        // 2. Delete unattached driver/vehicle positions older than 15 days (unless inside a kept trip window)
        $unattachedQuery = DB::table('positions')
            ->select(['uuid', 'subject_uuid', 'order_uuid', 'created_at'])
            ->whereNull('order_uuid')
            ->where('created_at', '<', $cutoff->toDateTimeString());
        if ($hasSoftDeletes) {
            $unattachedQuery->whereNull('deleted_at');
        }
        $unattachedRows = $unattachedQuery->get();
        $unattachedToDelete = [];
        foreach ($unattachedRows as $row) {
            if ($this->isProtectedRow($row->subject_uuid, $row->order_uuid, (string) $row->created_at, $protectedWindows)) {
                continue;
            }
            $unattachedToDelete[] = (string) $row->uuid;
        }
        $summary['unattached_deleted_points'] = count($unattachedToDelete);
        if (!$dryRun && !empty($unattachedToDelete)) {
            foreach (array_chunk($unattachedToDelete, self::DELETE_CHUNK_SIZE) as $chunk) {
                DB::table('positions')->whereIn('uuid', $chunk)->delete();
            }
        }

        // 3. Keep latest 4,000 raw points per subject; downsample everything older to 1 per 2 min
        $subjectsQuery = DB::table('positions')
            ->selectRaw('subject_uuid, COUNT(*) as total')
            ->groupBy('subject_uuid')
            ->having('total', '>', $rawKeepLatest);
        if ($hasSoftDeletes) {
            $subjectsQuery->whereNull('deleted_at');
        }
        $subjects = $subjectsQuery->get();

        $summary['downsample_subjects_scanned'] = $subjects->count();

        foreach ($subjects as $subject) {
            $query = DB::table('positions')->select(['uuid', 'order_uuid', 'created_at']);
            if ($hasSoftDeletes) {
                $query->whereNull('deleted_at');
            }

            if ($subject->subject_uuid === null) {
                $query->whereNull('subject_uuid');
            } else {
                $query->where('subject_uuid', $subject->subject_uuid);
            }

            // Skip the newest $rawKeepLatest raw points completely
            $olderRows = $query
                ->orderByDesc('created_at')
                ->orderByDesc('uuid')
                ->offset($rawKeepLatest)
                ->limit(1000000)
                ->get();

            $seenBuckets = [];
            $toDelete = [];

            foreach ($olderRows as $row) {
                if ($this->isProtectedRow($subject->subject_uuid, $row->order_uuid, (string) $row->created_at, $protectedWindows)) {
                    continue;
                }

                $ts = Carbon::parse((string) $row->created_at)->getTimestamp();
                $bucket = (int) floor($ts / $bucketSeconds);

                if (isset($seenBuckets[$bucket])) {
                    $toDelete[] = (string) $row->uuid;
                    continue;
                }

                $seenBuckets[$bucket] = true;
            }

            $summary['downsample_deleted'] += count($toDelete);

            if (!$dryRun && !empty($toDelete)) {
                foreach (array_chunk($toDelete, self::DELETE_CHUNK_SIZE) as $chunk) {
                    DB::table('positions')->whereIn('uuid', $chunk)->delete();
                }
            }
        }

        return $summary;
    }

    /**
     * Delete all positions linked to a specific order (used by both the manual button and 15-day job).
     */
    public function deletePositionsForOrderUuid(string $orderUuid, bool $dryRun = false): int
    {
        if (!Schema::hasTable('positions') || !Schema::hasTable('orders')) {
            return 0;
        }

        $order = DB::table('orders')
            ->where('uuid', $orderUuid)
            ->whereNull('deleted_at')
            ->first([
                'uuid',
                'company_uuid',
                'status',
                'driver_assigned_uuid',
                'vehicle_assigned_uuid',
                'started_at',
                'dispatched_at',
                'driver_assigned_at',
                'created_at',
                'updated_at',
                'meta',
            ]);

        if (!$order) {
            return 0;
        }

        $meta = $this->decodeMeta($order->meta);
        $deleted = $this->deletePositionsForOrderRow($order, $meta, $dryRun);

        if (!$dryRun) {
            $meta['positions_deleted_at'] = now()->toIso8601String();
            $meta['positions_deleted_count'] = ($meta['positions_deleted_count'] ?? 0) + $deleted;
            DB::table('orders')
                ->where('uuid', $order->uuid)
                ->update(['meta' => json_encode($meta)]);
        }

        return $deleted;
    }

    /**
     * Count how many positions currently match an order.
     */
    public function countPositionsForOrderUuid(string $orderUuid): int
    {
        if (!Schema::hasTable('positions') || !Schema::hasTable('orders')) {
            return 0;
        }

        $order = DB::table('orders')
            ->where('uuid', $orderUuid)
            ->whereNull('deleted_at')
            ->first([
                'uuid',
                'status',
                'driver_assigned_uuid',
                'vehicle_assigned_uuid',
                'started_at',
                'dispatched_at',
                'driver_assigned_at',
                'created_at',
                'updated_at',
                'meta',
            ]);

        if (!$order) {
            return 0;
        }

        $meta = $this->decodeMeta($order->meta);
        $query = $this->buildOrderPositionsQuery($order, $meta);

        return $query->count();
    }

    private function deletePositionsForOrderRow(object $order, array $meta, bool $dryRun): int
    {
        $query = $this->buildOrderPositionsQuery($order, $meta);

        if ($dryRun) {
            return $query->count();
        }

        $uuids = $query->pluck('uuid')->all();
        foreach (array_chunk($uuids, self::DELETE_CHUNK_SIZE) as $chunk) {
            DB::table('positions')->whereIn('uuid', $chunk)->delete();
        }

        return count($uuids);
    }

    private function buildOrderPositionsQuery(object $order, array $meta)
    {
        $subjects = array_values(array_filter([
            $order->driver_assigned_uuid ?? null,
            $order->vehicle_assigned_uuid ?? null,
        ]));

        $startRaw = $order->started_at ?? $order->dispatched_at ?? $order->driver_assigned_at ?? $order->created_at ?? null;
        $isCompleted = ($order->status ?? '') === 'completed';
        $endRaw = data_get($meta, 'driver_pay.finished_at') ?? ($isCompleted ? ($order->updated_at ?? null) : null);

        $hasWindow = !empty($subjects) && !empty($startRaw) && (!$isCompleted || !empty($endRaw));

        $start = $startRaw ? Carbon::parse((string) $startRaw)->utc() : null;
        $end = $endRaw ? Carbon::parse((string) $endRaw)->utc() : now()->utc();

        $query = DB::table('positions');
        if (Schema::hasColumn('positions', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query->where(function ($q) use ($order, $hasWindow, $subjects, $start, $end) {
            $q->where('order_uuid', $order->uuid);
            if ($hasWindow && $start) {
                $q->orWhere(function ($sub) use ($subjects, $start, $end) {
                    $sub->whereIn('subject_uuid', $subjects)
                        ->whereBetween('created_at', [$start->toDateTimeString(), $end->toDateTimeString()]);
                });
            }
        });
    }

    /**
     * @return array{orders: array<string, bool>, windows: array<string, array<int, array{0: int, 1: int}>>}
     */
    private function getProtectedWindows(): array
    {
        if (!Schema::hasTable('orders')) {
            return ['orders' => [], 'windows' => []];
        }

        $keptOrders = DB::table('orders')
            ->whereNull('deleted_at')
            ->where('meta', 'like', '%"keep_positions"%')
            ->get([
                'uuid',
                'status',
                'driver_assigned_uuid',
                'vehicle_assigned_uuid',
                'started_at',
                'dispatched_at',
                'driver_assigned_at',
                'created_at',
                'updated_at',
                'meta',
            ]);

        $orderUuids = [];
        $windows = [];

        foreach ($keptOrders as $order) {
            $meta = $this->decodeMeta($order->meta);
            if (empty($meta['keep_positions'])) {
                continue;
            }

            $orderUuids[$order->uuid] = true;

            $startRaw = $order->started_at ?? $order->dispatched_at ?? $order->driver_assigned_at ?? $order->created_at ?? null;
            $endRaw = data_get($meta, 'driver_pay.finished_at') ?? $order->updated_at ?? null;
            if (!$startRaw || !$endRaw) {
                continue;
            }

            $startTs = Carbon::parse((string) $startRaw)->getTimestamp();
            $endTs = Carbon::parse((string) $endRaw)->getTimestamp();

            foreach (array_filter([$order->driver_assigned_uuid ?? null, $order->vehicle_assigned_uuid ?? null]) as $subj) {
                $windows[$subj][] = [$startTs, $endTs];
            }
        }

        return ['orders' => $orderUuids, 'windows' => $windows];
    }

    /**
     * @param  array{orders: array<string, bool>, windows: array<string, array<int, array{0: int, 1: int}>>}  $protected
     */
    private function isProtectedRow(?string $subjectUuid, ?string $orderUuid, string $createdAt, array $protected): bool
    {
        if ($orderUuid !== null && isset($protected['orders'][$orderUuid])) {
            return true;
        }

        if ($subjectUuid !== null && !empty($protected['windows'][$subjectUuid])) {
            $ts = Carbon::parse($createdAt)->getTimestamp();
            foreach ($protected['windows'][$subjectUuid] as [$startTs, $endTs]) {
                if ($ts >= $startTs && $ts <= $endTs) {
                    return true;
                }
            }
        }

        return false;
    }

    private function resolveCompletedAt(object $order, array $meta): ?Carbon
    {
        $finished = data_get($meta, 'driver_pay.finished_at');
        if (is_string($finished) && trim($finished) !== '') {
            try {
                return Carbon::parse($finished)->utc();
            } catch (Throwable) {
                // fallback below
            }
        }

        return $order->updated_at ? Carbon::parse((string) $order->updated_at)->utc() : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeMeta(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
