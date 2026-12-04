<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\User;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter4BrokerageApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_parcel_bookings')->delete();
        DB::table('nvan_brokerage_settlements')->delete();
        DB::table('nvan_brokerage_indents')->delete();
        DB::table('nvan_market_brokers')->delete();
        DB::table('nvan_fleet_trips')->delete();
        DB::table('nvan_fleet_vehicles')->delete();

        $user = new User(['name' => 'FleetOS Brokerage Ops', 'email' => 'brokerage@fleetos.in']);
        $user->setAttribute('company_uuid', 'comp_brk_api_1');
        Sanctum::actingAs($user);
    }

    public function test_end_to_end_brokerage_indents_lhc_pod_lock_and_ltl_parcels_api(): void
    {
        // Broker validation errors (PAN & IFSC)
        $this->postJson('/int/v1/nvan/brokerage/brokers', [
            'vendor_name' => 'Bad PAN',
            'phone' => '9825011223',
            'pan_number' => 'INVALID',
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/brokerage/brokers', [
            'vendor_name' => 'Bad IFSC',
            'phone' => '9825011223',
            'pan_number' => 'ABCDE1234F',
            'bank_ifsc' => 'BADIFSC',
        ])->assertStatus(422);

        $brkRes = $this->postJson('/int/v1/nvan/brokerage/brokers', [
            'vendor_name' => 'Shreenath Cargo Movers',
            'phone' => '9825011223',
            'pan_number' => 'ABCDE1234F',
            'bank_ifsc' => 'HDFC0001234',
            'tds_section' => '194C_2PCT',
        ]);
        $brkRes->assertStatus(201)->assertJsonPath('data.tds_rate_pct', 2);
        $brokerId = $brkRes->json('data.public_id');

        $this->getJson('/int/v1/nvan/brokerage/brokers')->assertStatus(200)->assertJsonCount(1, 'data');

        // Indents: missing broker 404, invalid truck 422, valid two-leg margin lock 201
        $this->postJson('/int/v1/nvan/brokerage/indents', [
            'indent_number' => 'IND-404',
            'broker_id' => 'brk_missing',
            'customer_name' => 'C',
            'origin_hub' => 'A',
            'destination_hub' => 'B',
            'vehicle_registration' => 'GJ01AB1234',
            'customer_rate' => 55000,
            'lorry_hire_rate' => 48000,
        ])->assertStatus(404);

        $this->postJson('/int/v1/nvan/brokerage/indents', [
            'indent_number' => 'IND-422',
            'broker_id' => $brokerId,
            'customer_name' => 'C',
            'origin_hub' => 'A',
            'destination_hub' => 'B',
            'vehicle_registration' => 'XX',
            'customer_rate' => 55000,
            'lorry_hire_rate' => 48000,
        ])->assertStatus(422);

        $indRes = $this->postJson('/int/v1/nvan/brokerage/indents', [
            'indent_number' => 'IND-2026-88',
            'broker_id' => $brokerId,
            'customer_name' => 'Reliance Silvassa',
            'origin_hub' => 'Aslali Hub',
            'destination_hub' => 'Bhiwandi Park',
            'vehicle_registration' => 'GJ01MK7788',
            'customer_rate' => 60000,
            'lorry_hire_rate' => 50000,
        ]);
        $indRes->assertStatus(201)
            ->assertJsonPath('data.gross_margin_amount', 10000)
            ->assertJsonPath('data.net_hire_payable', 49000);
        $indentId = $indRes->json('data.public_id');

        $this->getJson('/int/v1/nvan/brokerage/indents')->assertStatus(200)->assertJsonCount(1, 'data');

        // LHC JSON + HTML + 404
        $this->postJson('/int/v1/nvan/brokerage/indents/ind_missing/lhc')->assertStatus(404);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indentId}/lhc")->assertStatus(200);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indentId}/lhc?format=html")->assertStatus(200);

        // Settlements & POD lock
        $this->postJson('/int/v1/nvan/brokerage/indents/ind_missing/settlements', [
            'settlement_stage' => 'ADVANCE',
            'amount' => 1000,
        ])->assertStatus(404);

        $this->postJson("/int/v1/nvan/brokerage/indents/{$indentId}/settlements", [
            'settlement_stage' => 'BALANCE',
            'amount' => 49000,
        ])->assertStatus(422);

        $this->postJson("/int/v1/nvan/brokerage/indents/{$indentId}/settlements", [
            'settlement_stage' => 'ADVANCE',
            'payment_mode' => 'UPI',
            'amount' => 35000,
            'utr_reference' => 'UPI-7711',
        ])->assertStatus(201);

        $this->postJson('/int/v1/nvan/brokerage/indents/ind_missing/approve-pod', ['approved_by' => 'Ops'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indentId}/approve-pod", ['approved_by' => '   '])->assertStatus(422);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indentId}/approve-pod", [
            'approved_by' => 'Auditor Patel',
            'pod_reference_url' => 'r2://pod/ind_88.jpg',
        ])->assertStatus(200)->assertJsonPath('data.pod_approved', true);

        $this->postJson("/int/v1/nvan/brokerage/indents/{$indentId}/settlements", [
            'settlement_stage' => 'BALANCE',
            'payment_mode' => 'IMPS',
            'amount' => 14000,
        ])->assertStatus(201)->assertJsonPath('indent.status', 'SETTLED');

        // LTL Parcel counter booking, cross-dock bin sort, and interline onto FleetTrip
        $pclRes = $this->postJson('/int/v1/nvan/parcels', [
            'booking_hub' => 'ASLALI_HUB',
            'destination_hub' => 'SURAT_HUB',
            'consignor_name' => 'Patel Pharma',
            'consignee_name' => 'Surat Medical',
            'actual_weight_kg' => 35,
        ]);
        $pclRes->assertStatus(201);
        $parcelId = $pclRes->json('data.public_id');

        $this->getJson('/int/v1/nvan/parcels')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->postJson('/int/v1/nvan/parcels/pcl_missing/sort', ['cross_dock_bin' => 'B1'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/parcels/{$parcelId}/sort", ['cross_dock_bin' => 'ASL-BIN-04'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'SORTED_IN_BIN');

        $veh = FleetVehicle::query()->create(['registration_number' => 'GJ01NV4899', 'vehicle_class' => '32FT_MXL']);
        $trip = FleetTrip::query()->create([
            'trip_number' => 'TRP-LTL-99',
            'vehicle_uuid' => $veh->uuid,
            'origin_hub' => 'ASLALI_HUB',
            'destination_hub' => 'SURAT_HUB',
        ]);

        $this->postJson('/int/v1/nvan/parcels/interline', [
            'parcel_ids' => [$parcelId],
            'trip_id' => 'trp_missing',
        ])->assertStatus(404);

        $this->postJson('/int/v1/nvan/parcels/interline', [
            'parcel_ids' => ['pcl_missing'],
            'trip_id' => $trip->public_id,
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/parcels/interline', [
            'parcel_ids' => [$parcelId],
            'trip_id' => $trip->public_id,
        ])->assertStatus(200)->assertJsonPath('parcels_count', 1);

        $this->getJson('/int/v1/nvan/brokerage/overview')
            ->assertStatus(200)
            ->assertJsonPath('brokers_total', 1)
            ->assertJsonPath('parcels_total', 1);
    }

    public function test_contingency_endpoints_spot_no_pan_suspend_swap_dispute_cancel_and_parcel_exceptions(): void
    {
        // Spot no-PAN override -> Section 206AA 20% TDS
        $spotBrokerRes = $this->postJson('/int/v1/nvan/brokerage/brokers', [
            'vendor_name' => 'Spot No PAN Operator',
            'phone' => '9825011999',
            'spot_no_pan_override' => true,
        ]);
        $spotBrokerRes->assertStatus(201)
            ->assertJsonPath('data.pan_number', 'PANNOTAVBL')
            ->assertJsonPath('data.tds_section', '206AA_20PCT')
            ->assertJsonPath('data.tds_rate_pct', 20);
        $spotBrokerId = $spotBrokerRes->json('data.public_id');

        // Broker status suspend/reactivate + 404 + missing reason 422
        $this->postJson('/int/v1/nvan/brokerage/brokers/brk_missing/status', ['status' => 'SUSPENDED', 'blacklist_reason' => 'x'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/brokerage/brokers/{$spotBrokerId}/status", ['status' => 'SUSPENDED'])->assertStatus(422);
        $this->postJson("/int/v1/nvan/brokerage/brokers/{$spotBrokerId}/status", [
            'status' => 'SUSPENDED',
            'blacklist_reason' => 'Pending shortage dispute',
        ])->assertStatus(200)->assertJsonPath('data.status', 'SUSPENDED');

        // Suspended broker cannot accept indents
        $this->postJson('/int/v1/nvan/brokerage/indents', [
            'indent_number' => 'IND-BLK-1',
            'broker_id' => $spotBrokerId,
            'customer_name' => 'Cust',
            'origin_hub' => 'A',
            'destination_hub' => 'B',
            'vehicle_registration' => 'GJ01AB1234',
            'customer_rate' => 50000,
            'lorry_hire_rate' => 40000,
        ])->assertStatus(422);

        $this->postJson("/int/v1/nvan/brokerage/brokers/{$spotBrokerId}/status", ['status' => 'ACTIVE'])->assertStatus(200);

        // Loss-leader 422 then allowed with allow_loss_leader
        $this->postJson('/int/v1/nvan/brokerage/indents', [
            'indent_number' => 'IND-CONT-API',
            'broker_id' => $spotBrokerId,
            'customer_name' => 'Cust',
            'origin_hub' => 'A',
            'destination_hub' => 'B',
            'vehicle_registration' => 'GJ01AB1234',
            'customer_rate' => 40000,
            'lorry_hire_rate' => 45000,
        ])->assertStatus(422);

        $indRes = $this->postJson('/int/v1/nvan/brokerage/indents', [
            'indent_number' => 'IND-CONT-API',
            'broker_id' => $spotBrokerId,
            'customer_name' => 'Cust',
            'origin_hub' => 'A',
            'destination_hub' => 'B',
            'vehicle_registration' => 'GJ01AB1234',
            'customer_rate' => 40000,
            'lorry_hire_rate' => 45000,
            'allow_loss_leader' => true,
        ])->assertStatus(201);
        $indId = $indRes->json('data.public_id');

        // Swap vehicle 404, 422, 200
        $this->postJson('/int/v1/nvan/brokerage/indents/ind_missing/swap-vehicle', ['vehicle_registration' => 'RJ14TC1122', 'reason' => 'x'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/swap-vehicle", ['vehicle_registration' => 'BAD', 'reason' => 'Breakdown'])->assertStatus(422);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/swap-vehicle", [
            'vehicle_registration' => 'RJ14TC1122',
            'reason' => 'Axle breakdown',
        ])->assertStatus(200)->assertJsonPath('data.original_vehicle_registration', 'GJ01AB1234');

        // Dispute POD 404, 200 & Claim Deduction 201 & Cancel 404, 200
        $this->postJson('/int/v1/nvan/brokerage/indents/ind_missing/dispute-pod', ['notes' => 'Damaged'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/dispute-pod", ['notes' => '1 drum leaking'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'POD_DISPUTED');

        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/settlements", [
            'settlement_stage' => 'CLAIM_DEDUCTION',
            'amount' => 1000,
            'notes' => 'Drum leakage recovery',
        ])->assertStatus(201);

        $this->postJson('/int/v1/nvan/brokerage/indents/ind_missing/cancel', ['reason' => 'x'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/cancel", ['reason' => 'Order aborted'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'CANCELLED');

        // Cancelled indent triggers 422 on swap, lhc, dispute-pod, approve-pod, duplicate cancel
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/lhc")->assertStatus(422);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/dispute-pod", ['notes' => 'Too late'])->assertStatus(422);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/approve-pod", ['approved_by' => 'Ops'])->assertStatus(422);
        $this->postJson("/int/v1/nvan/brokerage/indents/{$indId}/cancel", ['reason' => 'Again'])->assertStatus(422);

        // Parcel contingencies: uninterline, exception, deliver (404, 422, 200)
        $pclRes = $this->postJson('/int/v1/nvan/parcels', [
            'booking_hub' => 'ASLALI_HUB',
            'destination_hub' => 'RAJKOT_HUB',
            'consignor_name' => 'A',
            'consignee_name' => 'B',
            'actual_weight_kg' => 5,
            'min_chargeable_weight_kg' => 20,
            'freight_amount' => 500,
            'payment_mode' => 'TOPAY',
        ])->assertStatus(201)->assertJsonPath('data.chargeable_weight_kg', 20);
        $pclId = $pclRes->json('data.public_id');

        $this->postJson('/int/v1/nvan/parcels/pcl_missing/uninterline')->assertStatus(404);
        $this->postJson('/int/v1/nvan/parcels/pcl_missing/exception', ['status' => 'DAMAGED', 'notes' => 'Wet'])->assertStatus(404);
        $this->postJson('/int/v1/nvan/parcels/pcl_missing/deliver', ['receiver_name' => 'R'])->assertStatus(404);

        $this->postJson("/int/v1/nvan/parcels/{$pclId}/uninterline", ['notes' => 'Re-routed'])->assertStatus(200);
        $this->postJson("/int/v1/nvan/parcels/{$pclId}/exception", ['status' => 'ON_HOLD', 'notes' => 'Invoice check'])->assertStatus(200);
        $this->postJson("/int/v1/nvan/parcels/{$pclId}/deliver", ['receiver_name' => 'Rajkot Buyer', 'cod_collected_amount' => 100])->assertStatus(422);
        $this->postJson("/int/v1/nvan/parcels/{$pclId}/deliver", ['receiver_name' => 'Rajkot Buyer', 'cod_collected_amount' => 500])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'DELIVERED');
        $this->postJson("/int/v1/nvan/parcels/{$pclId}/uninterline")->assertStatus(422);
        $this->postJson("/int/v1/nvan/parcels/{$pclId}/exception", ['status' => 'DAMAGED', 'notes' => 'Post-delivery note'])->assertStatus(422);
    }

    public function test_unfiltered_company_queries_work_without_company_uuid(): void
    {
        $userNoCompany = new User(['name' => 'Global Ops']);
        Sanctum::actingAs($userNoCompany);

        $this->getJson('/int/v1/nvan/brokerage/overview')->assertStatus(200);
        $this->getJson('/int/v1/nvan/brokerage/brokers')->assertStatus(200);
        $this->getJson('/int/v1/nvan/brokerage/indents')->assertStatus(200);
        $this->getJson('/int/v1/nvan/parcels')->assertStatus(200);
    }
}
