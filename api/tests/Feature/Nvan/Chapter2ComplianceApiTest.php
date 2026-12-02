<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\EwayBill;
use App\Models\User;
use Carbon\CarbonImmutable;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter2ComplianceApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_trip_checklists')->delete();
        DB::table('nvan_eway_bills')->delete();
        DB::table('nvan_lorry_receipts')->delete();
        DB::table('nvan_hsn_codes')->delete();

        $user = new User(['name' => 'NVAN Dispatcher', 'email' => 'ops@nvan.in']);
        $user->setAttribute('company_uuid', 'comp_nvan_1');
        Sanctum::actingAs($user);
    }

    public function test_hsn_search_and_checklist_template_endpoints(): void
    {
        $res = $this->getJson('/int/v1/nvan/hsn/search?q=steel%20coil&limit=5');
        $res->assertStatus(200)
            ->assertJsonPath('results.0.chapter', '72')
            ->assertJsonPath('results.0.risk_profile', 'HEAVY_STEEL');

        $tpl = $this->getJson('/int/v1/nvan/hsn/checklist-template/2807');
        $tpl->assertStatus(200)
            ->assertJsonPath('risk_profile', 'HAZMAT_CHEMICALS');
    }

    public function test_lorry_receipt_crud_and_gst_validation(): void
    {
        $invalid = $this->postJson('/int/v1/nvan/lorry-receipts', [
            'lr_number' => 'LR-BAD',
            'lr_date' => '2026-12-02',
            'consignor_name' => 'Bad GST',
            'consignor_gstin' => '24AAACC1206D1ZZ',
            'consignee_name' => 'Test',
            'taxable_value' => 10000,
        ]);
        $invalid->assertStatus(422);

        $created = $this->postJson('/int/v1/nvan/lorry-receipts', [
            'lr_number' => 'LR-NH48-001',
            'lr_date' => '2026-12-02',
            'booking_branch' => 'Aslali Ahmedabad',
            'delivery_branch' => 'Bhiwandi Mumbai',
            'consignor_name' => 'Sanand Auto Stampings',
            'consignor_gstin' => '24AAACC1206D1ZM',
            'consignor_pincode' => '382427',
            'consignor_address' => 'Plot 14, Sanand GIDC-II, Ahmedabad',
            'consignee_name' => 'Bhiwandi OEM Hub',
            'consignee_gstin' => '27AABCU9603R1ZN',
            'consignee_pincode' => '421302',
            'consignee_address' => 'Gate 4, Bhiwandi Logistics Park',
            'vehicle_registration' => 'GJ-01-NV-4801',
            'hsn_code' => '8708',
            'invoice_number' => 'INV-2026-881',
            'invoice_date' => '2026-12-02',
            'declared_goods_value' => 640000,
            'packing_type' => 'PALLETS',
            'rate_basis' => 'FIXED_FTL',
            'basic_freight' => 42000,
            'hamali_charges' => 1500,
            'detention_charges' => 0,
            'fov_charges' => 1500,
            'advance_paid' => 15000,
            'gst_rate' => 5,
            'is_rcm' => true,
            'risk_type' => 'OWNERS_RISK',
        ]);

        $created->assertStatus(201)
            ->assertJsonPath('data.vehicle_registration', 'GJ01NV4801')
            ->assertJsonPath('tax_breakdown.igst_amount', 2250)
            ->assertJsonPath('tax_breakdown.balance_payable', 30000)
            ->assertJsonPath('eway_bill_required', true);

        $publicId = $created->json('data.public_id');

        $this->getJson('/int/v1/nvan/lorry-receipts')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->getJson('/int/v1/nvan/lorry-receipts/' . $publicId)->assertStatus(200);
        $this->getJson('/int/v1/nvan/lorry-receipts/lr_missing')->assertStatus(404);
    }

    public function test_eway_bill_parse_create_alerts_and_extension_endpoints(): void
    {
        $this->postJson('/int/v1/nvan/eway-bills/parse', [])->assertStatus(422);
        $this->postJson('/int/v1/nvan/eway-bills/parse', ['payload' => 'bad'])->assertStatus(422);

        $parsed = $this->postJson('/int/v1/nvan/eway-bills/parse', [
            'payload' => '341234567890|24AAACC1206D1ZM|27AABCU9603R1ZN|382427|421302|5208|185000|GJ01AB1234|01/12/2026 10:00 AM|04/12/2026 11:59 PM',
        ]);
        $parsed->assertStatus(200)
            ->assertJsonPath('parsed.ewb_number', '341234567890')
            ->assertJsonPath('hsn_classification.risk_profile', 'TEXTILES_MOISTURE');

        $parsedDescOnly = $this->postJson('/int/v1/nvan/eway-bills/parse', [
            'payload' => "e-Way Bill No: 341234567899\nItem Description: Cotton grey fabric bales",
        ]);
        $parsedDescOnly->assertStatus(200)
            ->assertJsonPath('hsn_classification.risk_profile', 'TEXTILES_MOISTURE');

        $autoValidCreated = $this->postJson('/int/v1/nvan/eway-bills', [
            'ewb_number' => '341234567898',
            'order_uuid' => 'ord_api_auto_valid',
            'generated_at' => CarbonImmutable::now()->toIso8601String(),
            'from_pincode' => '382427',
            'to_pincode' => '421302',
            'cargo_type' => 'REGULAR',
            'ingest_source' => 'MANUAL',
        ]);
        $autoValidCreated->assertStatus(201)
            ->assertJsonPath('data.part_b_updated', false);

        $expiringSoon = CarbonImmutable::now()->addMinutes(90)->toIso8601String();
        $created = $this->postJson('/int/v1/nvan/eway-bills', [
            'ewb_number' => '341234567890',
            'order_uuid' => 'ord_api_test_1',
            'from_gstin' => '24AAACC1206D1ZM',
            'from_pincode' => '382427',
            'to_gstin' => '27AABCU9603R1ZN',
            'to_pincode' => '421302',
            'valid_until' => $expiringSoon,
            'hsn_code' => '5208',
            'vehicle_number' => 'GJ01AB1234',
            'ingest_source' => 'QR',
        ]);
        $created->assertStatus(201)
            ->assertJsonPath('alert_state', 'CRITICAL_2H')
            ->assertJsonPath('data.part_b_updated', true)
            ->assertJsonPath('data.from_state_code', '24')
            ->assertJsonPath('data.to_state_code', '27');

        $this->getJson('/int/v1/nvan/eway-bills')->assertStatus(200)->assertJsonCount(2, 'data');
        $this->getJson('/int/v1/nvan/eway-bills/alerts')
            ->assertStatus(200)
            ->assertJsonPath('critical_2h', 1);

        $ewbId = $created->json('data.public_id');
        $this->postJson('/int/v1/nvan/eway-bills/ewb_missing/extend', [
            'reason' => 'BREAKDOWN',
            'remaining_distance_km' => 120,
        ])->assertStatus(404);

        $this->postJson("/int/v1/nvan/eway-bills/{$ewbId}/extend", [
            'reason' => 'BAD_REASON',
            'remaining_distance_km' => 120,
        ])->assertStatus(422);

        $this->postJson("/int/v1/nvan/eway-bills/{$ewbId}/extend", [
            'reason' => 'BREAKDOWN',
            'remaining_distance_km' => 120,
            'vehicle_number' => 'GJ01CD5678',
            'notes' => 'Transshipped near Bharuch',
        ])->assertStatus(200)->assertJsonPath('data.status', 'EXTENDED');
    }

    public function test_checklist_verification_dispatch_gate_and_middleware_enforcement(): void
    {
        Route::post('/int/v1/orders/{id}/dispatch', fn (string $id) => response()->json(['dispatched' => $id]));
        Route::patch('/int/v1/orders/dispatch', fn () => response()->json(['dispatched' => true]));
        Route::post('/int/v1/orders/bulk-dispatch', fn () => response()->json(['dispatched' => true]));

        $this->postJson('/int/v1/orders/ord_untracked/dispatch')->assertStatus(200);

        $generated = $this->postJson('/int/v1/nvan/checklists/generate', [
            'hsn_code' => '7208',
            'order_uuid' => 'ord_gate_test',
        ]);
        $generated->assertStatus(201)->assertJsonPath('data.risk_profile', 'HEAVY_STEEL');
        $chkId = $generated->json('data.public_id');

        $this->postJson('/int/v1/nvan/checklists/chk_missing/verify', ['responses' => []])->assertStatus(404);
        $this->postJson("/int/v1/nvan/checklists/{$chkId}/verify", [
            'responses' => ['axle_weight_limit' => true],
            'supervisor_name' => 'Patel',
            'authorize_gate_out' => true,
        ])->assertStatus(422);

        $this->getJson('/int/v1/nvan/orders/ord_gate_test/dispatch-gate')->assertStatus(200)->assertJsonPath('allowed', false);
        $this->postJson('/int/v1/nvan/orders/ord_gate_test/dispatch-gate/enforce')->assertStatus(422);
        $this->postJson('/int/v1/orders/ord_gate_test/dispatch')->assertStatus(422);
        $this->patchJson('/int/v1/orders/dispatch', ['order' => 'ord_gate_test'])->assertStatus(422);
        $this->postJson('/int/v1/orders/bulk-dispatch', ['ids' => ['ord_gate_test']])->assertStatus(422);

        $this->postJson("/int/v1/nvan/checklists/{$chkId}/verify", [
            'responses' => [
                'axle_weight_limit' => true,
                'wooden_chocks_bedding' => true,
                'chain_lashings' => true,
                'weighbridge_slip' => true,
            ],
            'supervisor_name' => 'Supervisor Patel',
            'authorize_gate_out' => true,
        ])->assertStatus(200)->assertJsonPath('data.gate_out_authorized', true);

        $this->postJson('/int/v1/nvan/orders/ord_gate_test/dispatch-gate/enforce')->assertStatus(200);
        $this->postJson('/int/v1/orders/ord_gate_test/dispatch')->assertStatus(200);
    }

    public function test_company_uuid_header_fallback_and_artisan_commands(): void
    {
        $userNoCompany = new User(['name' => 'No Company']);
        Sanctum::actingAs($userNoCompany);

        $this->withHeaders(['Company-Uuid' => 'comp_header_99'])
            ->getJson('/int/v1/nvan/lorry-receipts')
            ->assertStatus(200);

        $this->getJson('/int/v1/nvan/lorry-receipts')->assertStatus(200);
        $this->getJson('/int/v1/nvan/eway-bills')->assertStatus(200);

        EwayBill::query()->create([
            'company_uuid' => 'comp_header_99',
            'ewb_number' => '777777777777',
            'valid_until' => CarbonImmutable::now()->addMinutes(45),
            'status' => 'ACTIVE',
        ]);

        $this->artisan('nvan:seed-hsn')->assertExitCode(0);
        $this->artisan('nvan:ewb-expiry-guard')->assertExitCode(0);
    }
}
