<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\Driver;
use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\Geofence;
use App\Models\Nvan\TelemetryPing;
use App\Models\Nvan\TripLedgerEntry;
use App\Services\Nvan\DriverRosterService;
use App\Services\Nvan\FleetComplianceService;
use App\Services\Nvan\TelematicsGeofenceService;
use App\Services\Nvan\TripFinancialLedgerService;
use Carbon\CarbonImmutable;
use Fleetbase\Support\SocketCluster\SocketSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter3FleetServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_trip_ledgers')->delete();
        DB::table('nvan_fleet_trips')->delete();
        DB::table('nvan_telemetry_pings')->delete();
        DB::table('nvan_geofences')->delete();
        DB::table('nvan_drivers')->delete();
        DB::table('nvan_fleet_vehicles')->delete();
    }

    public function test_fleet_compliance_service_evaluates_all_6_statutory_documents_and_classes(): void
    {
        $compliance = new FleetComplianceService();
        $now = CarbonImmutable::parse('2026-12-03', 'Asia/Kolkata');

        $mxl = $compliance->specsForClass('40FT_TRAILER');
        $this->assertSame(4, $mxl['axle_count']);
        $this->assertSame(28.0, $mxl['payload_mt']);
        $this->assertSame(4.0, $compliance->specsForClass('UNKNOWN_CLASS')['expected_kmpl']);

        $expiredTruck = FleetVehicle::query()->create([
            'company_uuid' => 'comp_f1',
            'registration_number' => 'GJ01NV4801',
            'vehicle_class' => '32FT_MXL',
            'puc_valid_until' => $now->subDays(2),
            'insurance_valid_until' => $now->addDays(45),
        ]);

        $criticalTruck = FleetVehicle::query()->create([
            'company_uuid' => 'comp_f1',
            'registration_number' => 'GJ01NV4802',
            'vehicle_class' => '40FT_TRAILER',
            'puc_valid_until' => $now->addDays(4),
            'insurance_valid_until' => $now->addDays(90),
            'fitness_valid_until' => $now->addDays(90),
            'national_permit_valid_until' => $now->addDays(90),
            'road_tax_valid_until' => $now->addDays(90),
            'speed_governor_valid_until' => $now->addDays(90),
        ]);

        $warningTruck = FleetVehicle::query()->create([
            'company_uuid' => 'comp_f1',
            'registration_number' => 'GJ01NV4803',
            'vehicle_class' => '20FT_FLATBED',
            'puc_valid_until' => $now->addDays(20),
            'insurance_valid_until' => $now->addDays(90),
            'fitness_valid_until' => $now->addDays(90),
            'national_permit_valid_until' => $now->addDays(90),
            'road_tax_valid_until' => $now->addDays(90),
            'speed_governor_valid_until' => $now->addDays(90),
        ]);

        $compliantTruck = FleetVehicle::query()->create([
            'company_uuid' => 'comp_f1',
            'registration_number' => 'GJ01NV4804',
            'vehicle_class' => 'LCV_14FT',
            'puc_valid_until' => $now->addDays(90),
            'insurance_valid_until' => $now->addDays(90),
            'fitness_valid_until' => $now->addDays(90),
            'national_permit_valid_until' => $now->addDays(90),
            'road_tax_valid_until' => $now->addDays(90),
            'speed_governor_valid_until' => $now->addDays(90),
        ]);

        $evalExpired = $compliance->evaluateVehicleCompliance($expiredTruck, $now);
        $this->assertSame('EXPIRED', $evalExpired['overall_status']);
        $this->assertCount(1, $evalExpired['alerts']);
        $this->assertInstanceOf(FleetVehicle::class, $expiredTruck->fresh());

        $scan = $compliance->scanFleetCompliance('comp_f1', $now);
        $this->assertSame(4, $scan['total_vehicles']);
        $this->assertSame(1, $scan['expired']);
        $this->assertSame(1, $scan['critical_7d']);
        $this->assertSame(1, $scan['warning_30d']);
        $this->assertSame(1, $scan['compliant']);
        $this->assertCount(3, $scan['alerts']);
    }

    public function test_driver_roster_dl_validation_safety_score_and_vernacular_dispatch(): void
    {
        $roster = new DriverRosterService();

        $this->assertNull($roster->normalizeDrivingLicense(null));
        $this->assertNull($roster->normalizeDrivingLicense('---'));
        $this->assertFalse($roster->isValidDrivingLicense(null));
        $this->assertFalse($roster->isValidDrivingLicense('INVALID-DL'));
        $this->assertTrue($roster->isValidDrivingLicense('GJ-01-2018-0012345'));

        $this->assertNull($roster->normalizeIndianPhone(null));
        $this->assertSame('919825012345', $roster->normalizeIndianPhone('+91 98250-12345'));
        $this->assertSame('919825012345', $roster->normalizeIndianPhone('9825012345'));
        $this->assertSame('02612223334', $roster->normalizeIndianPhone('02612223334'));

        $vehicle = FleetVehicle::query()->create([
            'company_uuid' => 'comp_f1',
            'registration_number' => 'GJ01NV4801',
            'vehicle_class' => '32FT_MXL',
        ]);

        $driver = Driver::query()->create([
            'company_uuid' => 'comp_f1',
            'full_name' => 'Rameshbhai Patel',
            'phone' => '919825012345',
            'preferred_language' => 'gu',
            'license_number' => 'GJ0120180012345',
            'safety_score' => 98.0,
        ]);

        $roster->applyTelemetryBehavior($driver, true, true);
        $this->assertSame(94.0, $driver->fresh()->safety_score);
        $this->assertSame(1, $driver->fresh()->overspeed_count);
        $this->assertSame(1, $driver->fresh()->harsh_brake_count);

        $roster->recordCompletedTrip($driver->fresh(), true);
        $this->assertSame(95.0, $driver->fresh()->safety_score);
        $this->assertSame(1, $driver->fresh()->total_trips);

        $trip = FleetTrip::query()->create([
            'company_uuid' => 'comp_f1',
            'trip_number' => 'TRP-NH48-901',
            'vehicle_uuid' => $vehicle->uuid,
            'driver_uuid' => $driver->uuid,
            'origin_hub' => 'Sanand GIDC-II',
            'destination_hub' => 'Bhiwandi Park',
            'planned_distance_km' => 535,
        ]);

        Http::fake([
            'hooks.nvan.test/*' => Http::sequence()
                ->push(['ok' => true], 200),
            'hooks.fail.test/*' => function () {
                throw new \RuntimeException('timeout');
            },
        ]);

        config(['services.nvan_whatsapp.webhook_url' => 'https://hooks.nvan.test/wa']);

        $guDispatch = $roster->generateDispatchMessage($driver, $trip, 'GJ01NV4801', null, ['lat' => 19.2813, 'lng' => 73.0483]);
        $this->assertSame('gu', $guDispatch['language']);
        $this->assertStringContainsString('wa.me/919825012345', $guDispatch['whatsapp_deep_link']);
        $this->assertTrue($guDispatch['webhook_dispatched']);

        config(['services.nvan_whatsapp.webhook_url' => 'https://hooks.fail.test/wa']);
        $enFallback = $roster->generateDispatchMessage($driver, $trip, 'GJ01NV4801', 'invalid_lang', null);
        $this->assertSame('en', $enFallback['language']);
        $this->assertFalse($enFallback['webhook_dispatched']);

        $driver->whatsapp_number = null;
        $driver->phone = '';
        $noPhoneMsg = $roster->generateDispatchMessage($driver, $trip, 'GJ01NV4801', 'hi', null);
        $this->assertNull($noPhoneMsg['whatsapp_deep_link']);

        config(['services.nvan_whatsapp.webhook_url' => null]);
    }

    public function test_telematics_geofence_transitions_gps_distance_and_socket_broadcast(): void
    {
        $telematics = new TelematicsGeofenceService();
        $ledger = new TripFinancialLedgerService();

        $this->assertSame(8, $telematics->ensureDefaultGeofences());
        $this->assertSame(8, $telematics->ensureDefaultGeofences());
        $this->assertInstanceOf(Geofence::class, Geofence::query()->first());

        $vehicle = FleetVehicle::query()->create([
            'company_uuid' => 'comp_f1',
            'registration_number' => 'GJ01NV4805',
            'vehicle_class' => '32FT_MXL',
        ]);

        $driver = Driver::query()->create([
            'company_uuid' => 'comp_f1',
            'full_name' => 'Mahesh Rathod',
            'phone' => '919825099887',
            'license_number' => 'GJ0520170044556',
            'safety_score' => 100.0,
        ]);

        $trip = $ledger->createTrip($vehicle, $driver, [
            'trip_number' => 'TRP-TEL-01',
            'origin_hub' => 'Sanand GIDC-II',
            'destination_hub' => 'JNPT Port',
            'planned_distance_km' => 560,
            'start_odometer_km' => 12000,
        ]);

        try {
            $telematics->ingestPing($vehicle, ['lat' => 999, 'lng' => 72.3]);
            $this->fail('Expected InvalidArgumentException on invalid coordinates');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Invalid GPS', $e->getMessage());
        }

        // Ping 1: enters SANAND_GIDC within 45 km/h limit (Socket disabled -> returns false)
        $ping1 = $telematics->ingestPing($vehicle, [
            'lat' => 22.9868,
            'lng' => 72.3792,
            'speed_kmh' => 35,
            'odometer_km' => 12001,
        ]);
        $this->assertSame('ENTERED', $ping1['geofence_event']);
        $this->assertSame('SANAND_GIDC', $ping1['event_zone_code']);
        $this->assertFalse($ping1['overspeed_flag']);
        $this->assertFalse($ping1['socket_broadcasted']);

        // Enable signed HTTP SocketCluster publish and mock transport
        Cache::forget(SocketSettings::CACHE_KEY);
        config([
            'broadcasting.connections.socketcluster.auth_key' => str_repeat('a', 32),
            'broadcasting.connections.socketcluster.auth_enabled' => true,
            'broadcasting.connections.socketcluster.publish_url' => 'http://socket.test',
        ]);

        Http::fake([
            'socket.test/*' => Http::sequence()
                ->push(['published' => 2], 202)
                ->push(['error' => 'socket offline'], 503),
        ]);

        // Ping 2: still inside SANAND_GIDC, overspeeding (55 > 45 km/h) -> triggers Socket broadcast + safety deduction
        $ping2 = $telematics->ingestPing($vehicle->fresh(), [
            'lat' => 22.9890,
            'lng' => 72.3820,
            'speed_kmh' => 55,
            'harsh_brake' => true,
            'odometer_km' => 12002,
        ]);
        $this->assertSame('INSIDE', $ping2['geofence_event']);
        $this->assertTrue($ping2['overspeed_flag']);
        $this->assertTrue($ping2['socket_broadcasted']);
        $this->assertLessThan(100.0, $driver->fresh()->safety_score);

        // Ping 3: exits SANAND_GIDC onto NH-48 (socket throws -> safely caught)
        $ping3 = $telematics->ingestPing($vehicle->fresh(), [
            'lat' => 22.5000,
            'lng' => 72.9000,
            'speed_kmh' => 90,
            'odometer_km' => 12080,
        ]);
        $this->assertSame('EXITED', $ping3['geofence_event']);
        $this->assertSame('SANAND_GIDC', $ping3['event_zone_code']);
        $this->assertTrue($ping3['overspeed_flag']);
        $this->assertFalse($ping3['socket_broadcasted']);
        $this->assertSame('IN_TRANSIT', $trip->fresh()->status);

        // Ping 4: highway OUTSIDE within 80 km/h limit
        config(['broadcasting.connections.socketcluster.auth_enabled' => false]);
        Cache::forget(SocketSettings::CACHE_KEY);

        $ping4 = $telematics->ingestPing($vehicle->fresh(), [
            'lat' => 22.3072,
            'lng' => 73.1812,
            'speed_kmh' => 68,
            'trip_uuid' => $trip->uuid,
            'recorded_at' => '2026-12-03 08:30:00',
        ]);
        $this->assertSame('OUTSIDE', $ping4['geofence_event']);
        $this->assertGreaterThan(80.0, $trip->fresh()->gps_distance_km);
        $this->assertCount(4, $vehicle->fresh()->pings);
        $this->assertCount(1, $vehicle->fresh()->trips);
        $this->assertCount(1, $driver->fresh()->trips);
        $this->assertInstanceOf(TelemetryPing::class, TelemetryPing::query()->first());
    }

    public function test_trip_financial_ledger_and_diesel_mileage_pilferage_audit(): void
    {
        $ledger = new TripFinancialLedgerService();
        $vehicle = FleetVehicle::query()->create([
            'company_uuid' => 'comp_f1',
            'registration_number' => 'GJ01NV4810',
            'vehicle_class' => '32FT_MXL',
            'expected_mileage_kmpl' => 4.0,
            'last_odometer_km' => 50000,
        ]);
        $driver = Driver::query()->create([
            'company_uuid' => 'comp_f1',
            'full_name' => 'Suresh Parmar',
            'phone' => '919900112233',
            'license_number' => 'GJ0120160077889',
        ]);

        // Normal mileage trip using GPS distance (~400 km / 100 L = 4.0 km/L)
        $tripNormal = $ledger->createTrip($vehicle, $driver, [
            'trip_number' => 'TRP-FIN-01',
            'origin_hub' => 'Aslali Hub',
            'destination_hub' => 'Bhiwandi',
            'planned_distance_km' => 520,
            'dispatched_at' => '2026-12-03 07:00:00',
        ]);
        $tripNormal->gps_distance_km = 400.0;
        $tripNormal->save();

        $ledger->addLedgerEntry($tripNormal, ['entry_type' => 'ADVANCE_CASH', 'amount' => 5000]);
        $ledger->addLedgerEntry($tripNormal, ['entry_type' => 'DIESEL_CARD', 'amount' => 9000, 'litres' => 100, 'rate_per_litre' => 90.0, 'occurred_at' => '2026-12-03 09:00:00']);
        $ledger->addLedgerEntry($tripNormal, ['entry_type' => 'FASTAG_TOLL', 'amount' => 1850, 'plaza_or_pump_name' => 'Bharuch Toll']);
        $ledger->addLedgerEntry($tripNormal, ['entry_type' => 'EN_ROUTE_EXPENSE', 'category' => 'RTO_CHECKPOST', 'amount' => 6000]);
        $ledger->addLedgerEntry($tripNormal, ['entry_type' => 'EN_ROUTE_EXPENSE', 'amount' => 200]);

        $auditedNormal = $ledger->recalculateAndAudit($tripNormal->fresh(), 50410, true);
        $this->assertSame('NORMAL', $auditedNormal->mileage_audit_status);
        $this->assertSame(4.0, $auditedNormal->actual_mileage_kmpl);
        $this->assertSame(1200.0, $auditedNormal->driver_settlement_balance);
        $this->assertSame('DELIVERED', $auditedNormal->status);
        $this->assertCount(5, $auditedNormal->ledgerEntries);
        $this->assertSame($vehicle->id, $auditedNormal->vehicle->id);
        $this->assertSame($driver->id, $auditedNormal->driver->id);

        // Settle remaining cash balance -> marks SETTLED
        $ledger->addLedgerEntry($auditedNormal, ['entry_type' => 'SETTLEMENT_PAYOUT', 'amount' => 1200]);
        $settled = $ledger->recalculateAndAudit($auditedNormal->fresh(), null, true);
        $this->assertSame('SETTLED', $settled->status);

        // Underperforming (10-20% drop: planned 500km / 145L = 3.45 km/L vs 4.0 => ~13.75% drop)
        $tripUnder = $ledger->createTrip($vehicle->fresh(), $driver->fresh(), [
            'trip_number' => 'TRP-FIN-02',
            'origin_hub' => 'Sanand',
            'destination_hub' => 'Vapi',
            'planned_distance_km' => 500,
        ]);
        $ledger->addLedgerEntry($tripUnder, ['entry_type' => 'DIESEL_SLIP', 'amount' => 13050, 'litres' => 145]);
        $auditedUnder = $ledger->recalculateAndAudit($tripUnder->fresh(), null, true);
        $this->assertSame('UNDERPERFORMING', $auditedUnder->mileage_audit_status);

        // Pilferage (>20% drop: 500 km / 250L = 2.0 km/L vs 4.0 => 50% drop!)
        $tripPilfer = $ledger->createTrip($vehicle->fresh(), $driver->fresh(), [
            'trip_number' => 'TRP-FIN-03',
            'origin_hub' => 'Sanand',
            'destination_hub' => 'Bhiwandi',
            'planned_distance_km' => 500,
        ]);
        $ledger->addLedgerEntry($tripPilfer, ['entry_type' => 'DIESEL_CARD', 'amount' => 22500, 'litres' => 250]);
        $auditedPilfer = $ledger->recalculateAndAudit($tripPilfer->fresh(), null, true);
        $this->assertSame('PILFERAGE_ALERT', $auditedPilfer->mileage_audit_status);
        $this->assertInstanceOf(TripLedgerEntry::class, TripLedgerEntry::query()->first());
    }
}
