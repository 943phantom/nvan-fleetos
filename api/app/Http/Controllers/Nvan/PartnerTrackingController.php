<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\PartnerTrackingToken;
use App\Services\Nvan\PartnerTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PartnerTrackingController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly PartnerTrackingService $service
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $baseUrl = rtrim((string) config('app.url', 'https://fleetos.9er.me'), '/');

        $tokens = PartnerTrackingToken::query()
            ->when($companyUuid !== null, static fn ($q) => $q->where('company_uuid', $companyUuid))
            ->orderByDesc('created_at')
            ->get()
            ->map(function (PartnerTrackingToken $token) use ($baseUrl): array {
                $secret = $this->service->decryptToken($token);
                $row = $token->toArray();
                $row['secret_token'] = $secret;
                $row['endpoints'] = $secret !== null ? [
                    'vehicles' => "{$baseUrl}/v1/partner-track/vehicles",
                    'embed' => "{$baseUrl}/v1/partner-track/embed?token={$secret}",
                ] : null;

                return $row;
            });

        return response()->json([
            'tokens' => $tokens,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'partner_name' => 'nullable|string|max:120',
            'scope_type' => 'nullable|in:VEHICLE,CONSIGNER',
            'vehicle_ids' => 'required|array|min:1',
            'vehicle_ids.*' => 'required|string|max:128',
            'expires_at' => 'nullable|date',
        ]);

        $user = $request->user();
        $created = $this->service->createToken(
            $this->resolveCompanyUuid($request),
            $validated,
            $user?->uuid ? (string) $user->uuid : null
        );

        $baseUrl = rtrim((string) config('app.url', 'https://fleetos.9er.me'), '/');

        return response()->json([
            'record' => $created['record'],
            'token' => $created['token'],
            'endpoints' => [
                'vehicles' => "{$baseUrl}/v1/partner-track/vehicles",
                'embed' => "{$baseUrl}/v1/partner-track/embed?token={$created['token']}",
            ],
        ], 201);
    }

    public function revoke(Request $request, string $id): JsonResponse
    {
        $token = $this->findToken($request, $id);
        if ($token === null) {
            return response()->json(['error' => 'Tracking token not found.'], 404);
        }

        $revoked = $this->service->revokeToken($token);

        return response()->json([
            'record' => $revoked,
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $token = $this->findToken($request, $id);
        if ($token === null) {
            return response()->json(['error' => 'Tracking token not found.'], 404);
        }

        $token->delete();

        return response()->json([
            'deleted' => true,
        ]);
    }

    private function findToken(Request $request, string $id): ?PartnerTrackingToken
    {
        $companyUuid = $this->resolveCompanyUuid($request);

        return PartnerTrackingToken::query()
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

    public function vehicles(Request $request): JsonResponse
    {
        $token = $this->authenticatePartner($request);
        if ($token === null) {
            return response()->json(['error' => 'Invalid, revoked, or expired tracking token.'], 401);
        }

        return response()->json([
            'partner' => $token->partner_name,
            'scope_type' => $token->scope_type,
            'vehicles' => $this->service->getScopedVehicles($token),
        ]);
    }

    public function showVehicle(Request $request, string $vehicleId): JsonResponse
    {
        $token = $this->authenticatePartner($request);
        if ($token === null) {
            return response()->json(['error' => 'Invalid, revoked, or expired tracking token.'], 401);
        }

        $vehicles = $this->service->getScopedVehicles($token, $vehicleId);
        if ($vehicles === []) {
            return response()->json(['error' => 'Vehicle not found or not permitted for this token.'], 404);
        }

        return response()->json([
            'vehicle' => $vehicles[0],
        ]);
    }

    public function embed(Request $request): Response
    {
        $rawToken = $this->extractToken($request);
        $token = $this->service->resolveValidToken($rawToken);
        if ($token === null) {
            return response('Invalid, revoked, or expired tracking token.', 401);
        }

        $vehicles = $this->service->getScopedVehicles($token);
        $html = $this->service->renderEmbedHtml($token, $vehicles, $rawToken);

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function authenticatePartner(Request $request): ?PartnerTrackingToken
    {
        return $this->service->resolveValidToken($this->extractToken($request));
    }

    private function extractToken(Request $request): string
    {
        $bearer = $request->bearerToken();
        if (is_string($bearer) && $bearer !== '') {
            return $bearer;
        }

        $header = $request->header('X-Tracking-Token');
        if (is_string($header) && $header !== '') {
            return $header;
        }

        return (string) $request->query('token', '');
    }
}
