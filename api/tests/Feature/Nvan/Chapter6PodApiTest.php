<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\MarketBroker;
use App\Models\User;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter6PodApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_pod_submissions')->delete();
        DB::table('nvan_brokerage_indents')->delete();
        DB::table('nvan_market_brokers')->delete();

        $user = new User(['name' => 'FleetOS POD Ops', 'email' => 'pod@fleetos.in']);
        $user->setAttribute('company_uuid', 'comp_pod_api_1');
        Sanctum::actingAs($user);
    }

    public function test_pod_links_public_driver_capture_and_vision_ai_api(): void
    {
        $this->postJson('/int/v1/nvan/pods/links', [
            'consignee_name' => 'Missing Indent',
            'indent_id' => 'ind_missing',
        ])->assertStatus(404);

        $broker = MarketBroker::query()->create([
            'company_uuid' => 'comp_pod_api_1',
            'vendor_name' => 'Shreenath API POD',
            'phone' => '919825011223',
            'pan_number' => 'ABCDE1234F',
            'tds_section' => '194C_1PCT',
            'tds_rate_pct' => 1.0,
            'kyc_verified' => true,
        ]);

        $indent = BrokerageIndent::query()->create([
            'company_uuid' => 'comp_pod_api_1',
            'indent_number' => 'IND-API-POD-1',
            'broker_uuid' => $broker->uuid,
            'customer_name' => 'Tata AutoComp',
            'origin_hub' => 'Sanand',
            'destination_hub' => 'Chakan',
            'vehicle_registration' => 'GJ01MK7788',
            'customer_rate' => 55000,
            'lorry_hire_rate' => 48000,
            'net_hire_payable' => 47520,
            'balance_payable' => 12000,
        ]);

        $linkRes = $this->postJson('/int/v1/nvan/pods/links', [
            'consignee_name' => 'Tata AutoComp Gate 2',
            'indent_id' => $indent->public_id,
            'driver_phone' => '9825011223',
            'expected_lat' => 18.76,
            'expected_lng' => 73.86,
        ])->assertStatus(201);
        $token = $linkRes->json('pod.pod_token');

        $this->getJson('/int/v1/nvan/pods')->assertStatus(200)->assertJsonCount(1, 'data');

        // Public driver endpoints
        $this->getJson('/int/v1/nvan/pod/missing_token')->assertStatus(404);
        $this->getJson("/int/v1/nvan/pod/{$token}")->assertStatus(200)->assertJsonPath('data.status', 'PENDING_LINK');

        $this->postJson('/int/v1/nvan/pod/missing_token/submit', [
            'image_base64' => base64_encode('img'),
            'captured_lat' => 18.76,
            'captured_lng' => 73.86,
        ])->assertStatus(404);

        $this->postJson("/int/v1/nvan/pod/{$token}/submit", [
            'image_base64' => base64_encode('img'),
            'captured_lat' => 20.0,
            'captured_lng' => 75.0,
        ])->assertStatus(422);

        $this->postJson("/int/v1/nvan/pod/{$token}/submit", [
            'image_base64' => base64_encode('clean-pod-bytes'),
            'captured_lat' => 18.76,
            'captured_lng' => 73.86,
            'receiver_name' => 'Gate Clerk',
        ])->assertStatus(200)->assertJsonPath('data.status', 'DELIVERED');

        $this->getJson('/int/v1/nvan/pods/overview')
            ->assertStatus(200)
            ->assertJsonPath('pods_total', 1)
            ->assertJsonPath('delivered_total', 1);
    }

    public function test_unfiltered_pod_queries_work_without_company_uuid(): void
    {
        $userNoCompany = new User(['name' => 'Global POD Ops']);
        Sanctum::actingAs($userNoCompany);

        $this->getJson('/int/v1/nvan/pods/overview')->assertStatus(200);
        $this->getJson('/int/v1/nvan/pods')->assertStatus(200);
    }
}
