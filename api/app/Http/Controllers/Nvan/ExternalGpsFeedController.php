<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\ExternalGpsFeed;
use App\Services\Nvan\ExternalGpsFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ExternalGpsFeedController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly ExternalGpsFeedService $service
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);

        $feeds = ExternalGpsFeed::query()
            ->when($companyUuid !== null, static fn ($q) => $q->where('company_uuid', $companyUuid))
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['feeds' => $feeds]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'target_id' => 'required|string|max:128',
            'endpoint_url' => 'required|string|max:500',
            'auth_type' => 'nullable|in:BEARER,HEADER,QUERY,NONE',
            'auth_param_name' => 'nullable|string|max:64',
            'api_key' => 'nullable|string|max:500',
            'format_type' => 'nullable|in:FLEETOS_PARTNER,GENERIC_JSON',
            'lat_path' => 'nullable|string|max:120',
            'lng_path' => 'nullable|string|max:120',
            'speed_path' => 'nullable|string|max:120',
            'heading_path' => 'nullable|string|max:120',
            'match_vehicle_id' => 'nullable|string|max:128',
            'poll_interval_minutes' => 'nullable|integer|min:1|max:60',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            $user = $request->user();
            $feed = $this->service->createFeed(
                $this->resolveCompanyUuid($request),
                $validated,
                $user?->uuid ? (string) $user->uuid : null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['feed' => $feed], 201);
    }

    public function sync(Request $request, string $id): JsonResponse
    {
        $feed = $this->findFeed($request, $id);
        if ($feed === null) {
            return response()->json(['error' => 'External GPS feed not found.'], 404);
        }

        $result = $this->service->syncFeed($feed);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function toggle(Request $request, string $id): JsonResponse
    {
        $feed = $this->findFeed($request, $id);
        if ($feed === null) {
            return response()->json(['error' => 'External GPS feed not found.'], 404);
        }

        $feed->is_active = $request->has('is_active') ? $request->boolean('is_active') : !$feed->is_active;
        $feed->save();

        return response()->json(['feed' => $feed->fresh()]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $feed = $this->findFeed($request, $id);
        if ($feed === null) {
            return response()->json(['error' => 'External GPS feed not found.'], 404);
        }

        $feed->delete();

        return response()->json(['deleted' => true]);
    }

    private function findFeed(Request $request, string $id): ?ExternalGpsFeed
    {
        $companyUuid = $this->resolveCompanyUuid($request);

        return ExternalGpsFeed::query()
            ->when($companyUuid !== null, static fn ($q) => $q->where('company_uuid', $companyUuid))
            ->where(static function ($q) use ($id): void {
                if (ctype_digit($id)) {
                    $q->where('id', (int) $id);
                } else {
                    $q->where('uuid', $id);
                }
            })
            ->first();
    }
}
