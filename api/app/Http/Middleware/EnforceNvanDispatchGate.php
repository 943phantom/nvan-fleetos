<?php

namespace App\Http\Middleware;

use App\Models\Nvan\EwayBill;
use App\Models\Nvan\LorryReceipt;
use App\Models\Nvan\TripChecklist;
use App\Services\Nvan\ComplianceChecklistService;
use Closure;
use Illuminate\Http\Request;

class EnforceNvanDispatchGate
{
    public function __construct(
        private readonly ComplianceChecklistService $checklistService
    ) {
    }

    /**
     * Enforce NVAN HSN checklist + e-Way Bill validity whenever a tracked NVAN order is dispatched.
     */
    public function handle(Request $request, Closure $next)
    {
        if (!in_array($request->method(), ['POST', 'PATCH'], true)) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        $orderIds = $this->extractDispatchedOrderIds($request, $path);

        foreach ($orderIds as $orderId) {
            if (!$this->hasNvanComplianceRecord($orderId)) {
                continue;
            }

            $gate = $this->checklistService->evaluateDispatchGate($orderId);
            if (!$gate['allowed']) {
                return response()->json([
                    'error' => 'NVAN Compliance Gate-Out blocked dispatch.',
                    'order' => $orderId,
                    'reasons' => $gate['reasons'],
                    'gate' => $gate,
                ], 422);
            }
        }

        return $next($request);
    }

    /**
     * @return array<int, string>
     */
    protected function extractDispatchedOrderIds(Request $request, string $path): array
    {
        if (preg_match('#orders/([^/]+)/dispatch$#', $path, $matches) && $matches[1] !== 'bulk-dispatch') {
            return [$matches[1]];
        }

        if (preg_match('#orders/dispatch$#', $path) && is_string($request->input('order'))) {
            return [$request->input('order')];
        }

        if (preg_match('#orders/bulk-dispatch$#', $path) && is_array($request->input('ids'))) {
            return array_values(array_filter($request->input('ids'), 'is_string'));
        }

        return [];
    }

    protected function hasNvanComplianceRecord(string $orderId): bool
    {
        return TripChecklist::query()->where('order_uuid', $orderId)->exists()
            || EwayBill::query()->where('order_uuid', $orderId)->exists()
            || LorryReceipt::query()->where('order_uuid', $orderId)->exists();
    }
}
