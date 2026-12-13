<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Services\Nvan\DriverLoginLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DriverLoginLinkController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly DriverLoginLinkService $service
    ) {
    }

    public function create(Request $request, string $driverUuid): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $userUuid = $request->user()?->uuid ? (string) $request->user()->uuid : null;
        $baseOrigin = $this->resolvePublicApiOrigin($request);

        try {
            $result = $this->service->createLink($companyUuid, $driverUuid, $baseOrigin, $userUuid);
        } catch (HttpException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return response()->json(['status' => 'ok', 'data' => $result], 201);
    }

    public function consume(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:128'],
            'device_uid' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $result = $this->service->consumeLink(
                (string) $validated['token'],
                isset($validated['device_uid']) ? (string) $validated['device_uid'] : null
            );
        } catch (HttpException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return response()->json($result);
    }

    public function redirectPage(Request $request, string $token): Response
    {
        $active = $this->service->findActiveLink($token);
        if ($active === null) {
            $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<title>Link Expired or Used — NVAN Navigator</title>'
                . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#09090b;color:#f4f4f5;font-family:system-ui,-apple-system,sans-serif;padding:24px}'
                . '.card{max-width:420px;background:#18181b;border:1px solid #27272a;border-radius:12px;padding:24px;text-align:center}'
                . 'h1{font-size:18px;margin:0 0 8px}p{font-size:14px;color:#a1a1aa;margin:0}</style></head>'
                . '<body><div class="card"><h1>Link Already Used or Expired</h1>'
                . '<p>This one-time driver login link is no longer valid. Please request a fresh link from Fleet Office.</p></div></body></html>';

            return response($html, 410)->header('Content-Type', 'text/html; charset=UTF-8');
        }

        $origin = $this->resolvePublicApiOrigin($request);
        $deepLink = 'flbnavigator://login?host=' . rawurlencode($origin) . '&token=' . rawurlencode($token);
        $safeDeepLink = htmlspecialchars($deepLink, ENT_QUOTES, 'UTF-8');
        $jsDeepLink = json_encode($deepLink, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Opening NVAN Navigator…</title>'
            . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#09090b;color:#f4f4f5;font-family:system-ui,-apple-system,sans-serif;padding:24px}'
            . '.card{max-width:420px;width:100%;background:#18181b;border:1px solid #27272a;border-radius:12px;padding:24px;text-align:center}'
            . 'h1{font-size:18px;margin:0 0 8px}p{font-size:14px;color:#a1a1aa;margin:0 0 20px}'
            . '.btn{display:inline-block;background:#10b981;color:#052e16;font-weight:600;text-decoration:none;padding:12px 20px;border-radius:8px;font-size:15px}</style></head>'
            . '<body><div class="card"><h1>Opening NVAN Navigator…</h1>'
            . '<p>Tap below if the app does not open automatically. This one-time link will log you in and enable GPS tracking.</p>'
            . '<a class="btn" href="' . $safeDeepLink . '">Open NVAN Navigator</a></div>'
            . '<script>window.location.href=' . $jsDeepLink . ';</script></body></html>';

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function resolvePublicApiOrigin(Request $request): string
    {
        $origin = rtrim($request->getSchemeAndHttpHost() ?: (string) config('app.url', 'https://api-fleetos.9er.me'), '/');
        if (strcasecmp($origin, 'https://fleetos.9er.me') === 0 || strcasecmp($origin, 'http://fleetos.9er.me') === 0) {
            return 'https://api-fleetos.9er.me';
        }

        return $origin;
    }
}
