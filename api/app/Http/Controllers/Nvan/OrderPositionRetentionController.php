<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Services\Nvan\PositionRetentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderPositionRetentionController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly PositionRetentionService $service
    ) {
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $order = $this->findOrder($request, $id);
        if ($order === null) {
            return response()->json(['error' => 'Order not found.'], 404);
        }

        $meta = $this->decodeMeta($order->meta);
        $count = $this->service->countPositionsForOrderUuid((string) $order->uuid);

        return response()->json([
            'order_uuid' => (string) $order->uuid,
            'public_id' => (string) $order->public_id,
            'keep_positions' => !empty($meta['keep_positions']),
            'positions_count' => $count,
            'positions_deleted_at' => $meta['positions_deleted_at'] ?? null,
        ]);
    }

    public function toggleKeep(Request $request, string $id): JsonResponse
    {
        $order = $this->findOrder($request, $id);
        if ($order === null) {
            return response()->json(['error' => 'Order not found.'], 404);
        }

        $meta = $this->decodeMeta($order->meta);
        $keep = $request->has('keep') ? $request->boolean('keep') : empty($meta['keep_positions']);
        $meta['keep_positions'] = $keep;

        DB::table('orders')->where('uuid', $order->uuid)->update([
            'meta' => json_encode($meta),
        ]);

        return response()->json([
            'status' => 'ok',
            'order_uuid' => (string) $order->uuid,
            'keep_positions' => $keep,
        ]);
    }

    public function destroyPositions(Request $request, string $id): JsonResponse
    {
        $order = $this->findOrder($request, $id);
        if ($order === null) {
            return response()->json(['error' => 'Order not found.'], 404);
        }

        $deleted = $this->service->deletePositionsForOrderUuid((string) $order->uuid);

        return response()->json([
            'status' => 'ok',
            'order_uuid' => (string) $order->uuid,
            'deleted' => $deleted,
        ]);
    }

    private function findOrder(Request $request, string $id): ?object
    {
        if (!Schema::hasTable('orders')) {
            return null;
        }

        $companyUuid = $this->resolveCompanyUuid($request);

        return DB::table('orders')
            ->whereNull('deleted_at')
            ->when($companyUuid !== null, static fn ($q) => $q->where('company_uuid', $companyUuid))
            ->where(static function ($q) use ($id): void {
                $q->where('public_id', $id)->orWhere('uuid', $id);
            })
            ->first(['uuid', 'public_id', 'meta']);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeMeta(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
