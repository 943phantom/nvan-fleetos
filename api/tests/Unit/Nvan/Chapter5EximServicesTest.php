<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\EximContainer;
use App\Models\Nvan\EximDocument;
use App\Models\Nvan\EximShipment;
use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Services\Nvan\EximContainerAndVaultService;
use App\Services\Nvan\EximVesselAndPortService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter5EximServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_exim_documents')->delete();
        DB::table('nvan_exim_containers')->delete();
        DB::table('nvan_exim_shipments')->delete();
        DB::table('nvan_fleet_trips')->delete();
        DB::table('nvan_fleet_vehicles')->delete();
    }

    public function test_ais_openseamap_berthing_milestones_demurrage_and_jit_dispatch(): void
    {
        $svc = new EximVesselAndPortService();

        $this->assertFalse($svc->isValidImo(null));
        $this->assertFalse($svc->isValidImo('123'));
        $this->assertFalse($svc->isValidImo('9321489'));
        $this->assertTrue($svc->isValidImo('IMO 9321483'));

        $this->assertFalse($svc->isValidMmsi(null));
        $this->assertFalse($svc->isValidMmsi('12345'));
        $this->assertTrue($svc->isValidMmsi('419001234'));

        $map = $svc->getOpenSeaMapConfig();
        $this->assertStringContainsString('tiles.openseamap.org', $map['seamark_tile_url']);
        $this->assertArrayHasKey('INMUN', $map['ports']);

        $shipment = EximShipment::query()->create([
            'company_uuid' => 'comp_exm_1',
            'job_number' => 'FX-2026-01',
            'shipper_name' => 'Shanghai Chem',
            'consignee_name' => 'Gujarat Petrochem',
            'vessel_name' => 'MSC OSCAR',
            'imo_number' => '9321483',
            'mmsi_number' => '419001234',
            'origin_port_code' => 'CNSHA',
            'destination_port_code' => 'INMUN',
            'free_days_allowed' => 4,
            'daily_ground_rent_inr' => 3500,
        ]);

        Http::fake([
            'ais.ok/*' => Http::response(['lat' => 21.5, 'lng' => 68.9, 'speed_knots' => 15.2, 'course_deg' => 45.0, 'current_draught_m' => 14.1], 200),
            'ais.fail/*' => function () {
                throw new \RuntimeException('timeout');
            },
        ]);

        config(['services.nvan_ais.feed_url' => 'https://ais.ok/pos']);
        $polled = $svc->pollAisPosition($shipment);
        $this->assertSame(21.5, $polled->current_lat);
        $this->assertSame(15.2, $polled->speed_knots);

        config(['services.nvan_ais.feed_url' => 'https://ais.fail/pos']);
        $svc->pollAisPosition($polled);
        config(['services.nvan_ais.feed_url' => null]);

        $svc->pollAisPosition($polled, ['lat' => 22.74, 'lng' => 69.71, 'speed_knots' => 0.5]);
        $this->assertSame(22.74, $polled->fresh()->current_lat);

        // Berthing lineup parser
        try {
            $svc->parseBerthingLineup('INVALID', 'A|B|C|D');
            $this->fail('Expected unsupported port');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unsupported', $e->getMessage());
        }

        $lineup = $svc->parseBerthingLineup('INMUN', "# comment\n\nBAD_ROW\nMSC OSCAR | 9321483 | AMCT-1 | BERTHED | 2026-12-04 10:00");
        $this->assertCount(1, $lineup);
        $this->assertSame('AMCT-1', $lineup[0]['berth_terminal']);

        // Demurrage before berth -> SAFE
        $this->assertSame('SAFE', $svc->evaluateDemurrageAlarm($polled->fresh())['risk_level']);

        // JIT blocked at high sea
        $veh = FleetVehicle::query()->create(['registration_number' => 'GJ12BW4801', 'vehicle_class' => '40FT_FLATBED']);
        $trip = FleetTrip::query()->create(['trip_number' => 'TRP-PORT-1', 'vehicle_uuid' => $veh->uuid, 'origin_hub' => 'INMUN', 'destination_hub' => 'Sanand']);
        try {
            $svc->triggerJitTrailerDispatch($polled->fresh(), $trip);
            $this->fail('Expected JIT block at high sea');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('JIT trailer dispatch blocked', $e->getMessage());
        }

        // Milestones + Customs Hold + Recovery + Demurrage Countdown
        try {
            $svc->transitionMilestone($polled->fresh(), 'UNKNOWN');
            $this->fail('Expected invalid milestone');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Invalid EXIM milestone', $e->getMessage());
        }

        try {
            $svc->transitionMilestone($polled->fresh(), 'CUSTOMS_HOLD', null, '   ');
            $this->fail('Expected hold reason error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('customs_hold_reason', $e->getMessage());
        }

        $t0 = CarbonImmutable::parse('2026-12-01T00:00:00Z');
        $svc->transitionMilestone($polled->fresh(), 'AT_ANCHORAGE', null, null, $t0);
        $svc->transitionMilestone($polled->fresh(), 'BERTHED_DISCHARGING', 'AMCT-1', null, $t0);

        try {
            $svc->transitionMilestone($polled->fresh(), 'AT_ANCHORAGE');
            $this->fail('Expected regression block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Cannot regress', $e->getMessage());
        }

        $svc->transitionMilestone($polled->fresh(), 'CUSTOMS_HOLD', null, 'RMS query', $t0->addHours(6));
        $svc->transitionMilestone($polled->fresh(), 'CUSTOMS_CLEARED', null, null, $t0->addHours(12));
        $svc->transitionMilestone($polled->fresh(), 'GROUNDED_IN_CFS', null, null, $t0->addHours(12));

        // 4 free days from t0 + 12h => deadline is Dec 5 12:00Z
        $this->assertSame('SAFE', $svc->evaluateDemurrageAlarm($polled->fresh(), $t0->addHours(24))['risk_level']);
        $this->assertSame('WARNING_48H', $svc->evaluateDemurrageAlarm($polled->fresh(), $t0->addDays(3))['risk_level']);
        $this->assertSame('CRITICAL_24H', $svc->evaluateDemurrageAlarm($polled->fresh(), $t0->addDays(4))['risk_level']);
        $overstay = $svc->evaluateDemurrageAlarm($polled->fresh(), $t0->addDays(6));
        $this->assertSame('DEMURRAGE_ACCRUING', $overstay['risk_level']);
        $this->assertSame(7000.0, $overstay['accrued_ground_rent_inr']);

        $dispatched = $svc->triggerJitTrailerDispatch($polled->fresh(), $trip);
        $this->assertSame($trip->uuid, $dispatched->jit_trailer_trip_uuid);

        $svc->transitionMilestone($dispatched, 'GATE_OUT_ON_TRAILER', null, null, $t0->addDays(6));
        $this->assertSame('SAFE', $svc->evaluateDemurrageAlarm($dispatched->fresh())['risk_level']);
    }

    public function test_containers_dual_seals_vgm_and_exim_document_vault(): void
    {
        $svc = new EximContainerAndVaultService();
        $shipment = EximShipment::query()->create([
            'company_uuid' => 'comp_exm_2',
            'job_number' => 'FX-2026-02',
            'shipper_name' => 'Exporter',
            'consignee_name' => 'Importer',
            'vessel_name' => 'MAERSK V',
            'origin_port_code' => 'AEJEA',
            'destination_port_code' => 'INNSA',
        ]);

        $this->assertFalse($svc->isValidIsoContainer(null));
        $this->assertFalse($svc->isValidIsoContainer('BAD123'));
        $this->assertTrue($svc->isValidIsoContainer('MSCU1234567'));

        try {
            $svc->registerContainer($shipment, ['container_number' => 'BAD']);
            $this->fail('Expected invalid container');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('ISO-6346', $e->getMessage());
        }

        try {
            $svc->registerContainer($shipment, ['container_number' => 'MSCU1234567', 'iso_size_type' => '99FT']);
            $this->fail('Expected invalid ISO size');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unsupported ISO container', $e->getMessage());
        }

        try {
            $svc->registerContainer($shipment, ['container_number' => 'MSCU1234567', 'tare_weight_kg' => 3800, 'vgm_weight_kg' => 1000]);
            $this->fail('Expected VGM < tare guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Verified Gross Mass', $e->getMessage());
        }

        $container = $svc->registerContainer($shipment, [
            'container_number' => 'MSCU1234567',
            'iso_size_type' => '40FT_REEFER',
            'cargo_weight_kg' => 22000,
            'reefer_temp_celsius' => -18.5,
        ]);
        $this->assertSame(25800.0, $container->vgm_weight_kg);
        $this->assertSame($shipment->id, $container->shipment->id);
        $this->assertCount(1, $shipment->containers);

        try {
            $svc->verifyDualSeals($container, '', 'RFID1');
            $this->fail('Expected blank seal guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Both bottle seal', $e->getMessage());
        }

        $tampered = $svc->verifyDualSeals($container, 'BTL1', 'RFID1', true);
        $this->assertSame('SEAL_TAMPER_HOLD', $tampered->status);

        $verified = $svc->verifyDualSeals($container->fresh(), 'BTL1', 'RFID1', false);
        $this->assertSame('SEAL_VERIFIED', $verified->status);
        $this->assertInstanceOf(EximContainer::class, $verified);

        // EXIM Digital Document Vault
        try {
            $svc->storeDocument($shipment, ['document_type' => 'UNKNOWN', 'document_number' => '1', 'file_url' => 'x']);
            $this->fail('Expected invalid doc type');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unsupported EXIM document', $e->getMessage());
        }

        $restricted = $svc->storeDocument($shipment, [
            'document_type' => 'E_SANCHIT',
            'document_number' => 'ES-99',
            'file_url' => 'r2://exim/es-99.pdf',
            'client_downloadable' => false,
        ]);

        try {
            $svc->authorizeClientDownload($restricted);
            $this->fail('Expected restricted download block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('restricted', $e->getMessage());
        }

        $bl = $svc->storeDocument($shipment, [
            'document_type' => 'BILL_OF_LADING',
            'document_number' => 'BL-001',
            'file_url' => 'r2://exim/bl-001.pdf',
            'verified_by_customs' => true,
        ]);
        $this->assertSame($shipment->id, $bl->shipment->id);
        $this->assertCount(2, $shipment->documents);
        $grant = $svc->authorizeClientDownload($bl);
        $this->assertSame('BL-001', $grant['document_number']);
        $this->assertInstanceOf(EximDocument::class, $bl);
    }
}
