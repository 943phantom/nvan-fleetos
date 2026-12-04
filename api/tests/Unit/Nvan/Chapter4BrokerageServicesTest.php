<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\BrokerageSettlement;
use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\MarketBroker;
use App\Models\Nvan\ParcelBooking;
use App\Services\Nvan\MarketBrokerageService;
use App\Services\Nvan\ParcelCrossDockService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter4BrokerageServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
    }

    public function test_broker_pan_ifsc_194c_tds_margin_lock_lhc_and_pod_settlement_lock(): void
    {
        $svc = new MarketBrokerageService();
        $today = CarbonImmutable::parse('2026-12-03', 'Asia/Kolkata');

        $this->assertFalse($svc->isValidPan(null));
        $this->assertFalse($svc->isValidPan('BADPAN'));
        $this->assertTrue($svc->isValidPan('abcde1234f'));

        $this->assertFalse($svc->isValidIfsc(null));
        $this->assertFalse($svc->isValidIfsc('BAD'));
        $this->assertTrue($svc->isValidIfsc('hdfc0001234'));

        $this->assertSame(1.0, $svc->resolveTdsRatePct('194C_1PCT'));
        $this->assertSame(2.0, $svc->resolveTdsRatePct('194C_2PCT'));
        $this->assertSame(20.0, $svc->resolveTdsRatePct('194C_1PCT', null, null, $today, false));
        $this->assertSame(20.0, $svc->resolveTdsRatePct('206AA_20PCT', null, null, $today, true));
        $this->assertSame(0.0, $svc->resolveTdsRatePct('FORM_197_EXEMPT', 'CERT-197-99', '2027-03-31', $today));
        $this->assertSame(0.0, $svc->resolveTdsRatePct('FORM_197_EXEMPT', 'CERT-NO-EXPIRY', null, $today));
        $this->assertSame(1.0, $svc->resolveTdsRatePct('FORM_197_EXEMPT', 'CERT-OLD', '2026-01-01', $today));

        $suspendedBroker = MarketBroker::query()->create([
            'company_uuid' => 'comp_brk_1',
            'vendor_name' => 'Blacklisted Haulers',
            'phone' => '919825099999',
            'pan_number' => 'ZZZZZ9999Z',
            'tds_section' => '194C_2PCT',
            'tds_rate_pct' => 2.0,
            'kyc_verified' => true,
            'status' => 'SUSPENDED',
            'blacklist_reason' => 'Frequent cargo pilferage',
        ]);

        try {
            $svc->createIndent($suspendedBroker, [
                'indent_number' => 'IND-SUSP',
                'customer_name' => 'Test',
                'origin_hub' => 'A',
                'destination_hub' => 'B',
                'vehicle_registration' => 'GJ01MK7788',
                'customer_rate' => 55000,
                'lorry_hire_rate' => 48000,
            ]);
            $this->fail('Expected suspended broker guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('suspended/blacklisted', $e->getMessage());
        }

        $broker = MarketBroker::query()->create([
            'company_uuid' => 'comp_brk_1',
            'vendor_name' => 'Shreenath Cargo Movers',
            'phone' => '919825011223',
            'pan_number' => 'ABCDE1234F',
            'tds_section' => '194C_1PCT',
            'tds_rate_pct' => 1.0,
            'kyc_verified' => true,
        ]);

        try {
            $svc->createIndent($broker, [
                'indent_number' => 'IND-BAD',
                'customer_name' => 'Test',
                'origin_hub' => 'A',
                'destination_hub' => 'B',
                'vehicle_registration' => 'XX',
                'customer_rate' => 55000,
                'lorry_hire_rate' => 48000,
            ]);
            $this->fail('Expected invalid vehicle error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('vehicle registration', $e->getMessage());
        }

        // Two-leg brokerage: customer 55,000 vs lorry hire 48,000 => 7,000 margin; 1% TDS = 480; net hire = 47,520
        $indent = $svc->createIndent($broker, [
            'indent_number' => 'IND-SHREE-01',
            'customer_name' => 'Tata AutoComp Sanand',
            'origin_hub' => 'Sanand GIDC-II',
            'destination_hub' => 'Bhiwandi Park',
            'vehicle_registration' => 'GJ-01-MK-7788',
            'driver_name' => 'Raju Rajput',
            'customer_rate' => 55000,
            'lorry_hire_rate' => 48000,
        ]);
        $this->assertSame(7000.0, $indent->gross_margin_amount);
        $this->assertSame(480.0, $indent->tds_deducted_amount);
        $this->assertSame(47520.0, $indent->net_hire_payable);
        $this->assertSame($broker->id, $indent->broker->id);
        $this->assertCount(1, $broker->indents);

        Http::fake([
            'hooks.brk.ok/*' => Http::response(['sent' => true], 200),
            'hooks.brk.fail/*' => function () {
                throw new \RuntimeException('down');
            },
        ]);

        config(['services.nvan_whatsapp.webhook_url' => 'https://hooks.brk.ok/wa']);
        $lhc = $svc->generateLhc($indent, true);
        $this->assertStringStartsWith('LHC-', $lhc['lhc_number']);
        $this->assertTrue($lhc['webhook_dispatched']);
        $this->assertStringContainsString('FleetOS Lorry Hire Contract', $lhc['document_html']);
        $this->assertSame('LHC_ISSUED', $indent->fresh()->status);

        config(['services.nvan_whatsapp.webhook_url' => 'https://hooks.brk.fail/wa']);
        $lhcFail = $svc->generateLhc($indent->fresh(), true);
        $this->assertFalse($lhcFail['webhook_dispatched']);
        config(['services.nvan_whatsapp.webhook_url' => null]);

        // Advance IMPS allowed immediately (35,000)
        $svc->recordSettlement($indent->fresh(), [
            'settlement_stage' => 'ADVANCE',
            'payment_mode' => 'IMPS',
            'amount' => 35000,
            'utr_reference' => 'IMPS991122',
        ]);
        $this->assertSame(12520.0, $indent->fresh()->balance_payable);

        // Strict POD lock blocks BALANCE settlement before POD approval
        try {
            $svc->recordSettlement($indent->fresh(), [
                'settlement_stage' => 'BALANCE',
                'payment_mode' => 'UPI',
                'amount' => 12520,
            ]);
            $this->fail('Expected POD lock exception');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('strictly locked', $e->getMessage());
        }

        // Empty approver rejected
        try {
            $svc->approvePod($indent->fresh(), '   ');
            $this->fail('Expected empty approver exception');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Approver name', $e->getMessage());
        }

        // Approve POD -> unlocks remaining balance
        $svc->approvePod($indent->fresh(), 'Auditor Shah', 'r2://pod/ind_01.jpg');
        $this->assertTrue($indent->fresh()->pod_approved);
        $this->assertSame('POD_APPROVED', $indent->fresh()->status);

        // Detention adjustment + overpayment guard + final balance settlement
        $svc->recordSettlement($indent->fresh(), [
            'settlement_stage' => 'DETENTION_ADJUSTMENT',
            'payment_mode' => 'NEFT',
            'amount' => 1000,
        ]);
        $this->assertSame(13520.0, $indent->fresh()->balance_payable);

        try {
            $svc->recordSettlement($indent->fresh(), [
                'settlement_stage' => 'BALANCE',
                'amount' => 99999,
            ]);
            $this->fail('Expected overpayment guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('exceeds remaining', $e->getMessage());
        }

        $svc->recordSettlement($indent->fresh(), [
            'settlement_stage' => 'BALANCE',
            'payment_mode' => 'IMPS',
            'amount' => 13520,
            'utr_reference' => 'IMPS998877',
        ]);
        $this->assertSame('SETTLED', $indent->fresh()->status);
        $this->assertCount(3, $indent->fresh()->settlements);
        $this->assertInstanceOf(BrokerageIndent::class, $indent->fresh());
        $this->assertInstanceOf(BrokerageSettlement::class, BrokerageSettlement::query()->first());

        // Cannot cancel an already settled indent
        try {
            $svc->cancelIndent($indent->fresh(), 'Late cancel');
            $this->fail('Expected settled cancellation block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Cannot cancel', $e->getMessage());
        }
    }

    public function test_brokerage_contingencies_breakdown_swap_utr_dedup_advance_cap_loss_leader_claim_dispute_and_cancel(): void
    {
        $svc = new MarketBrokerageService();
        $broker = MarketBroker::query()->create([
            'company_uuid' => 'comp_brk_2',
            'vendor_name' => 'Shreenath Contingency Transport',
            'phone' => '919825011224',
            'pan_number' => 'ABCDE1234F',
            'tds_section' => '194C_1PCT',
            'tds_rate_pct' => 1.0,
            'kyc_verified' => true,
            'status' => 'ACTIVE',
        ]);

        // Loss-leader indent blocked unless allow_loss_leader = true
        try {
            $svc->createIndent($broker, [
                'indent_number' => 'IND-LOSS-BLK',
                'customer_name' => 'Urgent Plant',
                'origin_hub' => 'Sanand',
                'destination_hub' => 'Pune',
                'vehicle_registration' => 'GJ01MK7700',
                'customer_rate' => 45000,
                'lorry_hire_rate' => 50000,
            ]);
            $this->fail('Expected negative margin block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('loss-leader override', $e->getMessage());
        }

        $indent = $svc->createIndent($broker, [
            'indent_number' => 'IND-CONT-01',
            'customer_name' => 'Urgent Plant',
            'origin_hub' => 'Sanand',
            'destination_hub' => 'Pune',
            'vehicle_registration' => 'GJ01MK7700',
            'customer_rate' => 45000,
            'lorry_hire_rate' => 50000,
            'advance_pct' => 70,
            'allow_loss_leader' => true,
        ]);
        $this->assertSame(-5000.0, $indent->gross_margin_amount);

        // Zero customer rate edge branch
        $zeroCustIndent = $svc->createIndent($broker, [
            'indent_number' => 'IND-ZERO-CUST',
            'customer_name' => 'Internal',
            'origin_hub' => 'A',
            'destination_hub' => 'B',
            'vehicle_registration' => 'GJ01MK7701',
            'customer_rate' => 0,
            'lorry_hire_rate' => 10000,
            'allow_loss_leader' => true,
        ]);
        $this->assertSame(0.0, $zeroCustIndent->gross_margin_pct);

        // Breakdown swap validations + valid transshipment
        try {
            $svc->swapVehicle($indent->fresh(), 'XX', 'Breakdown');
            $this->fail('Expected bad replacement truck');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('replacement Indian vehicle', $e->getMessage());
        }

        try {
            $svc->swapVehicle($indent->fresh(), 'RJ14TC9911', '   ');
            $this->fail('Expected empty swap reason');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('swap reason', $e->getMessage());
        }

        $swapped = $svc->swapVehicle($indent->fresh(), 'RJ-14-TC-9911', 'Gearbox breakdown near Bharuch', 'Suresh', '919825099881');
        $this->assertSame('RJ14TC9911', $swapped->vehicle_registration);
        $this->assertSame('GJ01MK7700', $swapped->original_vehicle_registration);
        $lhcSwapped = $svc->generateLhc($swapped->fresh());
        $this->assertStringContainsString('Transshipment Addendum', $lhcSwapped['document_html']);

        // Advance cap guard (70% of 50,000 = 35,000) & bypass override
        try {
            $svc->recordSettlement($indent->fresh(), [
                'settlement_stage' => 'ADVANCE',
                'amount' => 40000,
            ]);
            $this->fail('Expected advance cap block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('agreed advance cap', $e->getMessage());
        }

        $svc->recordSettlement($indent->fresh(), [
            'settlement_stage' => 'ADVANCE',
            'amount' => 30000,
            'utr_reference' => 'UTR-DUP-1',
        ]);

        // Duplicate UTR blocked
        try {
            $svc->recordSettlement($indent->fresh(), [
                'settlement_stage' => 'ADVANCE',
                'amount' => 1000,
                'utr_reference' => 'UTR-DUP-1',
            ]);
            $this->fail('Expected duplicate UTR guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Duplicate UTR', $e->getMessage());
        }

        // POD dispute guard + shortage claim deduction + unlock settle
        try {
            $svc->disputePod($indent->fresh(), '  ');
            $this->fail('Expected blank dispute notes');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('dispute notes', $e->getMessage());
        }

        $disputed = $svc->disputePod($indent->fresh(), 'Shortage of 5 boxes at Chakan');
        $this->assertSame('POD_DISPUTED', $disputed->status);
        $this->assertFalse($disputed->pod_approved);

        // Bypass advance cap allowed when explicitly authorized
        $svc->recordSettlement($indent->fresh(), [
            'settlement_stage' => 'ADVANCE',
            'amount' => 10000,
            'bypass_advance_cap' => true,
        ]);

        // Remaining payable = 49,500 - 40,000 = 9,500; deduct full 9,500 as shortage claim
        $svc->recordSettlement($indent->fresh(), [
            'settlement_stage' => 'CLAIM_DEDUCTION',
            'amount' => 9500,
            'notes' => 'Carton shortage claim',
        ]);
        $this->assertSame(9500.0, $indent->fresh()->claim_deduction_total);
        $this->assertSame(0.0, $indent->fresh()->balance_payable);

        // Approving POD when balance_payable is 0 auto-settles indent & clears dispute
        $settled = $svc->approvePod($indent->fresh(), 'Auditor Mehta');
        $this->assertSame('SETTLED', $settled->status);
        $this->assertFalse($settled->pod_disputed);

        // Cancellation guard & cancelled-indent block
        try {
            $svc->cancelIndent($zeroCustIndent->fresh(), '   ');
            $this->fail('Expected blank cancellation reason');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Cancellation reason', $e->getMessage());
        }

        $cancelled = $svc->cancelIndent($zeroCustIndent->fresh(), 'Shipper cancelled order');
        $this->assertSame('CANCELLED', $cancelled->status);

        try {
            $svc->approvePod($cancelled->fresh(), 'Ops');
            $this->fail('Expected cancelled indent guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('cancelled', $e->getMessage());
        }
    }

    public function test_ltl_parcel_counter_volumetric_weight_cross_dock_bin_and_interline(): void
    {
        $crossDock = new ParcelCrossDockService();

        // Volumetric = (100 * 100 * 50) / 5000 * 1 = 100 kg > 40 kg actual
        $parcel = $crossDock->bookParcel([
            'company_uuid' => 'comp_brk_1',
            'booking_hub' => 'Aslali Hub',
            'destination_hub' => 'Surat Hub',
            'consignor_name' => 'A Textile',
            'consignee_name' => 'B Garments',
            'packages_count' => 1,
            'actual_weight_kg' => 40,
            'length_cm' => 100,
            'width_cm' => 100,
            'height_cm' => 50,
        ]);
        $this->assertSame(100.0, $parcel->volumetric_weight_kg);
        $this->assertSame(100.0, $parcel->chargeable_weight_kg);

        try {
            $crossDock->assignCrossDockBin($parcel, '   ');
            $this->fail('Expected empty bin error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('bin code', $e->getMessage());
        }

        $sorted = $crossDock->assignCrossDockBin($parcel, 'ASL-SURAT-BIN1');
        $this->assertSame('SORTED_IN_BIN', $sorted->status);

        $vehicle = FleetVehicle::query()->create([
            'registration_number' => 'GJ01NV4801',
            'vehicle_class' => '32FT_MXL',
        ]);
        $trip = FleetTrip::query()->create([
            'trip_number' => 'TRP-LINEHAUL-88',
            'vehicle_uuid' => $vehicle->uuid,
            'origin_hub' => 'Aslali Hub',
            'destination_hub' => 'Bhiwandi',
        ]);

        try {
            $crossDock->interlineOntoTrip(['pcl_nonexistent'], $trip);
            $this->fail('Expected missing parcel error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('No matching LTL', $e->getMessage());
        }

        $manifest = $crossDock->interlineOntoTrip([$parcel->public_id], $trip);
        $this->assertSame(1, $manifest['parcels_count']);
        $this->assertSame(100.0, $manifest['total_chargeable_weight_kg']);
        $this->assertSame($trip->id, $parcel->fresh()->interlinedTrip->id);
        $this->assertInstanceOf(ParcelBooking::class, $parcel->fresh());

        // Min chargeable weight floor + uninterline offload + exception handling + TOPAY COD delivery
        $topayParcel = $crossDock->bookParcel([
            'company_uuid' => 'comp_brk_1',
            'booking_hub' => 'Aslali Hub',
            'destination_hub' => 'Vadodara Hub',
            'consignor_name' => 'Small Parcel',
            'consignee_name' => 'Baroda Trader',
            'actual_weight_kg' => 8,
            'min_chargeable_weight_kg' => 25,
            'freight_amount' => 600,
            'payment_mode' => 'TOPAY',
        ]);
        $this->assertSame(25.0, $topayParcel->chargeable_weight_kg);

        $offloaded = $crossDock->uninterlineParcel($parcel->fresh(), 'Truck full — offloaded to bin');
        $this->assertSame('OFFLOADED_AT_HUB', $offloaded->status);
        $this->assertNull($offloaded->interlined_trip_uuid);

        try {
            $crossDock->markException($offloaded, 'INVALID', 'Test');
            $this->fail('Expected invalid exception status');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Invalid parcel exception status', $e->getMessage());
        }

        try {
            $crossDock->markException($offloaded, 'DAMAGED', '  ');
            $this->fail('Expected empty exception notes');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Exception notes', $e->getMessage());
        }

        $damaged = $crossDock->markException($offloaded, 'DAMAGED', 'Water leakage on carton');
        $this->assertSame('DAMAGED', $damaged->status);

        try {
            $crossDock->deliverParcel($topayParcel->fresh(), '   ', 600);
            $this->fail('Expected empty receiver guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Receiver name', $e->getMessage());
        }

        try {
            $crossDock->deliverParcel($topayParcel->fresh(), 'Baroda Clerk', 100);
            $this->fail('Expected TOPAY COD guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('TOPAY parcel delivery requires', $e->getMessage());
        }

        $delivered = $crossDock->deliverParcel($topayParcel->fresh(), 'Baroda Clerk', 600);
        $this->assertSame('DELIVERED', $delivered->status);

        try {
            $crossDock->deliverParcel($delivered, 'Duplicate', 600);
            $this->fail('Expected already delivered block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('already delivered', $e->getMessage());
        }

        try {
            $crossDock->uninterlineParcel($delivered);
            $this->fail('Expected delivered uninterline block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Cannot offload a delivered', $e->getMessage());
        }
    }
}
