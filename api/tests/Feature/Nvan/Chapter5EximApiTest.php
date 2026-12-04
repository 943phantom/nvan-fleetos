<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter5EximApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_exim_documents')->delete();
        DB::table('nvan_exim_containers')->delete();
        DB::table('nvan_exim_shipments')->delete();
        DB::table('nvan_fleet_trips')->delete();
        DB::table('nvan_fleet_vehicles')->delete();

        $user = new User(['name' => 'FleetOS EXIM Ops', 'email' => 'exim@fleetos.in']);
        $user->setAttribute('company_uuid', 'comp_exm_api_1');
        Sanctum::actingAs($user);
    }

    public function test_end_to_end_exim_shipments_ais_berthing_demurrage_containers_and_vault_api(): void
    {
        // Shipment validations
        $this->postJson('/int/v1/nvan/exim/shipments', [
            'job_number' => 'FX-BAD-IMO',
            'shipper_name' => 'S',
            'consignee_name' => 'C',
            'vessel_name' => 'V',
            'imo_number' => '9321489',
            'origin_port_code' => 'CNSHA',
            'destination_port_code' => 'INMUN',
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/exim/shipments', [
            'job_number' => 'FX-BAD-MMSI',
            'shipper_name' => 'S',
            'consignee_name' => 'C',
            'vessel_name' => 'V',
            'imo_number' => '9321483',
            'mmsi_number' => '123',
            'origin_port_code' => 'CNSHA',
            'destination_port_code' => 'INMUN',
        ])->assertStatus(422);

        $shRes = $this->postJson('/int/v1/nvan/exim/shipments', [
            'job_number' => 'FX-2026-88',
            'shipper_name' => 'Shanghai Polymers',
            'consignee_name' => 'Gujarat Petrochem',
            'vessel_name' => 'MSC OSCAR',
            'imo_number' => '9321483',
            'mmsi_number' => '419001234',
            'origin_port_code' => 'CNSHA',
            'destination_port_code' => 'INMUN',
            'free_days_allowed' => 3,
        ])->assertStatus(201);
        $exmId = $shRes->json('data.public_id');

        $this->getJson('/int/v1/nvan/exim/shipments')->assertStatus(200)->assertJsonCount(1, 'data');

        // AIS poll
        $this->postJson('/int/v1/nvan/exim/shipments/exm_missing/ais-poll')->assertStatus(404);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/ais-poll", [
            'lat' => 22.74,
            'lng' => 69.71,
            'speed_knots' => 11.4,
        ])->assertStatus(200)->assertJsonPath('data.speed_knots', 11.4);

        // Berthing lineup
        $this->postJson('/int/v1/nvan/exim/ports/berthing-lineup', [
            'port_code' => 'BAD',
            'raw_lineup' => 'A|B|C|D',
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/exim/ports/berthing-lineup', [
            'port_code' => 'INMUN',
            'raw_lineup' => 'MSC OSCAR|9321483|AMCT-1|BERTHED|2026-12-04',
        ])->assertStatus(200)->assertJsonPath('count', 1);

        // Milestones & JIT Trailer
        $this->postJson('/int/v1/nvan/exim/shipments/exm_missing/milestone', ['milestone_status' => 'AT_ANCHORAGE'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/milestone", ['milestone_status' => 'BAD'])->assertStatus(422);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/milestone", [
            'milestone_status' => 'BERTHED_DISCHARGING',
            'berth_terminal' => 'AMCT-1',
        ])->assertStatus(200);

        $veh = FleetVehicle::query()->create(['registration_number' => 'GJ12BW4899', 'vehicle_class' => '40FT_FLATBED']);
        $trip = FleetTrip::query()->create(['trip_number' => 'TRP-EXIM-99', 'vehicle_uuid' => $veh->uuid, 'origin_hub' => 'INMUN', 'destination_hub' => 'Sanand']);

        $this->postJson('/int/v1/nvan/exim/shipments/exm_missing/jit-trailer', ['trip_id' => $trip->public_id])->assertStatus(404);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/jit-trailer", ['trip_id' => 'trp_missing'])->assertStatus(404);

        // Blocked while still BERTHED_DISCHARGING? Wait: BERTHED is allowed or test on AT_HIGH_SEA vs CUSTOMS_HOLD
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/milestone", [
            'milestone_status' => 'CUSTOMS_HOLD',
            'customs_hold_reason' => 'RMS check',
        ])->assertStatus(200);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/jit-trailer", ['trip_id' => $trip->public_id])->assertStatus(422);

        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/milestone", ['milestone_status' => 'GROUNDED_IN_CFS'])->assertStatus(200);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/jit-trailer", ['trip_id' => $trip->public_id])->assertStatus(200);

        // Backdate grounded_cfs_at so overview counts 1 demurrage alert
        DB::table('nvan_exim_shipments')->where('public_id', $exmId)->update([
            'grounded_cfs_at' => CarbonImmutable::now()->subDays(5),
        ]);

        $this->getJson('/int/v1/nvan/exim/shipments/exm_missing/demurrage')->assertStatus(404);
        $this->getJson("/int/v1/nvan/exim/shipments/{$exmId}/demurrage")
            ->assertStatus(200)
            ->assertJsonPath('data.risk_level', 'DEMURRAGE_ACCRUING');

        // Containers & Dual Seals
        $this->postJson('/int/v1/nvan/exim/shipments/exm_missing/containers', ['container_number' => 'MSCU1234567'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/containers", ['container_number' => 'BAD'])->assertStatus(422);
        $cntRes = $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/containers", [
            'container_number' => 'MSCU1234567',
            'iso_size_type' => '40FT_HC',
            'cargo_weight_kg' => 23500,
        ])->assertStatus(201);
        $cntId = $cntRes->json('data.public_id');

        $this->postJson('/int/v1/nvan/exim/containers/cnt_missing/verify-seals', ['bottle_seal_number' => 'B1', 'customs_rfid_seal_number' => 'R1'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/exim/containers/{$cntId}/verify-seals", [
            'bottle_seal_number' => 'BTL-88',
            'customs_rfid_seal_number' => 'RFID-99',
        ])->assertStatus(200)->assertJsonPath('data.status', 'SEAL_VERIFIED');

        // Documents Vault
        $this->postJson('/int/v1/nvan/exim/shipments/exm_missing/documents', ['document_type' => 'BILL_OF_LADING', 'document_number' => '1', 'file_url' => 'x'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/documents", ['document_type' => 'BAD', 'document_number' => '1', 'file_url' => 'x'])->assertStatus(422);
        $docRes = $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/documents", [
            'document_type' => 'BILL_OF_LADING',
            'document_number' => 'BL-MUNDRA-1',
            'file_url' => 'r2://exim/bl-1.pdf',
        ])->assertStatus(201);
        $docId = $docRes->json('data.public_id');

        $restrictedRes = $this->postJson("/int/v1/nvan/exim/shipments/{$exmId}/documents", [
            'document_type' => 'E_SANCHIT',
            'document_number' => 'ES-1',
            'file_url' => 'r2://exim/es-1.pdf',
            'client_downloadable' => false,
        ])->assertStatus(201);

        $this->getJson('/int/v1/nvan/exim/documents/exd_missing/download')->assertStatus(404);
        $this->getJson('/int/v1/nvan/exim/documents/' . $restrictedRes->json('data.public_id') . '/download')->assertStatus(422);
        $this->getJson("/int/v1/nvan/exim/documents/{$docId}/download")->assertStatus(200)->assertJsonPath('data.document_number', 'BL-MUNDRA-1');

        $this->getJson('/int/v1/nvan/exim/overview')
            ->assertStatus(200)
            ->assertJsonPath('shipments_total', 1)
            ->assertJsonPath('demurrage_alerts_total', 1);
    }

    public function test_unfiltered_exim_queries_work_without_company_uuid(): void
    {
        $userNoCompany = new User(['name' => 'Global EXIM Ops']);
        Sanctum::actingAs($userNoCompany);

        $this->getJson('/int/v1/nvan/exim/overview')->assertStatus(200);
        $this->getJson('/int/v1/nvan/exim/shipments')->assertStatus(200);
    }
}
