<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\EwayBill;
use App\Models\Nvan\HsnCode;
use App\Models\Nvan\LorryReceipt;
use App\Models\Nvan\TripChecklist;
use App\Services\Nvan\ComplianceChecklistService;
use App\Services\Nvan\EwayBillExpiryGuardService;
use App\Services\Nvan\EwayBillParserService;
use App\Services\Nvan\GstAndLrCalculatorService;
use App\Services\Nvan\HsnCatalogDataset;
use App\Services\Nvan\HsnMatcherService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter2ServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_trip_checklists')->delete();
        DB::table('nvan_eway_bills')->delete();
        DB::table('nvan_lorry_receipts')->delete();
        DB::table('nvan_hsn_codes')->delete();
    }

    public function test_gst_and_lr_calculator_handles_mod36_checksum_state_codes_and_rcm(): void
    {
        $calc = new GstAndLrCalculatorService();

        $this->assertFalse($calc->isValidGstin(null));
        $this->assertFalse($calc->isValidGstin('INVALID'));
        // Invalid state code (90)
        $this->assertFalse($calc->isValidGstin('90AAACC1206D1ZM'));
        // Wrong Mod-36 checksum digit (Z instead of M)
        $this->assertFalse($calc->isValidGstin('24AAACC1206D1ZZ'));
        // Mathematically valid GSTINs
        $this->assertTrue($calc->isValidGstin('24AAACC1206D1ZM'));
        $this->assertTrue($calc->isValidGstin('24AABCU9603R1ZT'));
        $this->assertTrue($calc->isValidGstin('27AABCU9603R1ZN'));

        $this->assertNull($calc->normalizeVehicleNumber(null));
        $this->assertNull($calc->normalizeVehicleNumber('---'));
        $this->assertSame('GJ01AB1234', $calc->normalizeVehicleNumber('gj-01 ab 1234'));
        $this->assertFalse($calc->isValidVehicleNumber(null));
        $this->assertTrue($calc->isValidVehicleNumber('GJ01AB1234'));

        // Interstate: Gujarat (24) -> Maharashtra (27) with RCM and advance
        $inter = $calc->calculateFreightTax(50000, 5.0, '24AAACC1206D1ZM', '27AABCU9603R1ZN', true, 15000);
        $this->assertTrue($inter['is_interstate']);
        $this->assertSame(0.0, $inter['cgst_amount']);
        $this->assertSame(0.0, $inter['sgst_amount']);
        $this->assertSame(2500.0, $inter['igst_amount']);
        $this->assertSame(50000.0, $inter['total_freight_amount']);
        $this->assertSame(35000.0, $inter['balance_payable']);

        // Intrastate: Gujarat (24) -> Gujarat (24) forward charge
        $intra = $calc->calculateFreightTax(10000, 12.0, '24AAACC1206D1ZM', '24AABCU9603R1ZT', false);
        $this->assertFalse($intra['is_interstate']);
        $this->assertSame(600.0, $intra['cgst_amount']);
        $this->assertSame(600.0, $intra['sgst_amount']);
        $this->assertSame(0.0, $intra['igst_amount']);
        $this->assertSame(11200.0, $intra['total_freight_amount']);

        // Missing GSTIN defaults to intrastate
        $unknown = $calc->calculateFreightTax(1000, 5.0, null, '27AABCU9603R1ZN', false);
        $this->assertFalse($unknown['is_interstate']);
    }

    public function test_eway_bill_parser_supports_qr_pdf_text_and_erp_json(): void
    {
        $parser = new EwayBillParserService();

        $qrFull = $parser->parse('341234567890|24AAACC1206D1ZM|27AABCU9603R1ZN|382427|421302|7208|145000|GJ-01-AB-1234|01/12/2026 10:30 AM|04/12/2026 11:59 PM');
        $this->assertSame('341234567890', $qrFull['ewb_number']);
        $this->assertSame('QR', $qrFull['ingest_source']);
        $this->assertSame('GJ01AB1234', $qrFull['vehicle_number']);
        $this->assertSame('7208', $qrFull['hsn_code']);

        $qrShort = $parser->parse('341234567891/24AAACC1206D1ZM/01-12-2026 10:30:00');
        $this->assertSame('341234567891', $qrShort['ewb_number']);
        $this->assertSame('24AAACC1206D1ZM', $qrShort['from_gstin']);

        $pdfText = <<<TEXT
e-Way Bill No: 341234567892
Generated Date: 01/12/2026 08:15 AM
Valid Upto: 03/12/2026 11:59 PM
GSTIN of Supplier: 24AAACC1206D1ZM
GSTIN of Recipient: 27AABCU9603R1ZN
From Pincode: 394230
To Pincode: 421302
HSN Code: 5208
Item Description: Cotton grey fabric than bales
Approx. Distance: 280 km
Vehicle No: GJ05BX9988
Total Invoice Value: Rs. 2,50,000.00
TEXT;
        $pdfParsed = $parser->parse($pdfText);
        $this->assertSame('PDF_TEXT', $pdfParsed['ingest_source']);
        $this->assertSame('5208', $pdfParsed['hsn_code']);
        $this->assertSame(280, $pdfParsed['distance_km']);
        $this->assertSame(250000.0, $pdfParsed['total_invoice_value']);
        $this->assertSame('GJ05BX9988', $pdfParsed['vehicle_number']);

        $jsonStr = json_encode([
            'ewbNo' => '341234567893',
            'ewayBillDate' => '2026-12-01 09:00:00',
            'validUpto' => 'invalid-date-fallback',
            'docNo' => 'INV-901',
            'docDate' => '01/12/2026',
            'fromGstin' => '24AAACC1206D1ZM',
            'fromPincode' => '382427',
            'toGstin' => '27AABCU9603R1ZN',
            'toPincode' => '400001',
            'actualDist' => 520,
            'totInvValue' => 98000,
            'itemList' => [['hsnCode' => '8708', 'productDesc' => 'Car chassis brackets']],
            'VehiclListDetails' => [['vehicleNo' => 'GJ01TT4455']],
        ]);
        $erpParsed = $parser->parse($jsonStr);
        $this->assertSame('ERP_JSON', $erpParsed['ingest_source']);
        $this->assertSame('8708', $erpParsed['hsn_code']);
        $this->assertSame('2026-12-01', $erpParsed['doc_date']);
        $this->assertNull($erpParsed['valid_until']);

        $erpArray = $parser->parse(['ewb_number' => '341234567894', 'docDate' => 'not-a-date']);
        $this->assertSame('341234567894', $erpArray['ewb_number']);
        $this->assertNull($erpArray['doc_date']);

        $erpMinimal = $parser->parse(['ewb_number' => '341234567895']);
        $this->assertNull($erpMinimal['doc_date']);

        $pdfMinimal = $parser->parse('e-Way Bill No: 341234567896');
        $this->assertSame('341234567896', $pdfMinimal['ewb_number']);
        $this->assertNull($pdfMinimal['hsn_code']);
    }

    public function test_eway_bill_parser_rejects_invalid_inputs(): void
    {
        $parser = new EwayBillParserService();

        foreach ([
            '',
            '{bad json',
            '341234567890/bad',
            'Random text with no bill number',
            ['ewbNo' => '123'],
        ] as $invalid) {
            try {
                $parser->parse($invalid);
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_expiry_guard_pan_india_pins_odc_rule_alerts_and_extension(): void
    {
        $guard = new EwayBillExpiryGuardService();

        // Invalid pincode vs Pan-India 2-digit zone vs 3-digit hub
        $this->assertSame(0, $guard->calculatePinToPinRoadDistanceKm('999999', '380001', false));
        $this->assertSame(10, $guard->calculatePinToPinRoadDistanceKm('380001', '380001', false));
        // Morbi (363642) -> Chennai (600001) and Pan-India 2-digit fallback (673001 North Kerala)
        $this->assertGreaterThan(1000, $guard->calculatePinToPinRoadDistanceKm('363642', '600001', false));
        $this->assertGreaterThan(1000, $guard->calculatePinToPinRoadDistanceKm('382427', '673001', false));

        Http::fake([
            'router.project-osrm.org/*' => Http::sequence()
                ->push(['routes' => [['distance' => 532000]]], 200)
                ->push([], 500)
                ->push(function () {
                    throw new \RuntimeException('network down');
                }),
        ]);

        $this->assertSame(532, $guard->calculatePinToPinRoadDistanceKm('380001', '400001', true));
        $fallback1 = $guard->calculatePinToPinRoadDistanceKm('380001', '400001', true);
        $fallback2 = $guard->calculatePinToPinRoadDistanceKm('380001', '400001', true);
        $this->assertGreaterThan(400, $fallback1);
        $this->assertSame($fallback1, $fallback2);

        // CGST Rule 138(10): Regular 200 km/day vs ODC 20 km/day
        $this->assertSame(1, $guard->calculateLegalValidityDays(180, false));
        $this->assertSame(3, $guard->calculateLegalValidityDays(532, false));
        $this->assertSame(5, $guard->calculateLegalValidityDays(100, true));
        $this->assertGreaterThan(
            $guard->calculateValidUntil(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Kolkata'), 100, 'REGULAR')->timestamp,
            $guard->calculateValidUntil(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Kolkata'), 100, 'ODC')->timestamp
        );

        $now = CarbonImmutable::parse('2026-12-02 10:00:00', 'UTC');
        $lr = LorryReceipt::query()->create([
            'company_uuid' => 'comp_1',
            'lr_number' => 'LR-101',
            'lr_date' => '2026-12-02',
            'consignor_name' => 'Tata Sanand',
            'consignee_name' => 'Mahindra Chakan',
            'taxable_value' => 55000,
            'declared_goods_value' => 850000,
        ]);

        $bill4h = EwayBill::query()->create([
            'company_uuid' => 'comp_1',
            'lorry_receipt_uuid' => $lr->uuid,
            'ewb_number' => '111111111111',
            'vehicle_number' => 'GJ01AB1234',
            'valid_until' => $now->addMinutes(180),
            'status' => 'ACTIVE',
        ]);
        $bill2h = EwayBill::query()->create([
            'company_uuid' => 'comp_1',
            'ewb_number' => '222222222222',
            'vehicle_number' => 'GJ01AB1234',
            'valid_until' => $now->addMinutes(90),
            'status' => 'ACTIVE',
        ]);
        $billExpired = EwayBill::query()->create([
            'company_uuid' => 'comp_1',
            'ewb_number' => '333333333333',
            'valid_until' => $now->subMinutes(30),
            'status' => 'ACTIVE',
        ]);
        $billClosed = EwayBill::query()->create([
            'company_uuid' => 'comp_1',
            'ewb_number' => '444444444444',
            'status' => 'CLOSED',
        ]);
        $billNoDate = EwayBill::query()->create([
            'company_uuid' => 'comp_1',
            'ewb_number' => '555555555555',
            'status' => 'ACTIVE',
        ]);

        $this->assertSame('CLOSED', $guard->classifyAlertState($billClosed, $now));
        $this->assertSame('ACTIVE', $guard->classifyAlertState($billNoDate, $now));
        $this->assertSame($lr->id, $bill4h->lorryReceipt->id);
        $this->assertCount(1, $lr->ewayBills);

        $scan = $guard->scanExpiringBills('comp_1', $now);
        $this->assertSame(4, $scan['scanned']);
        $this->assertSame(1, $scan['warning_4h']);
        $this->assertSame(1, $scan['critical_2h']);
        $this->assertSame(1, $scan['expired']);
        $this->assertNotNull($bill4h->fresh()->alert_4h_sent_at);
        $this->assertNotNull($bill2h->fresh()->alert_2h_sent_at);
        $this->assertSame('EXPIRED', $billExpired->fresh()->status);

        $ext = $guard->generateExtensionPayload($bill2h->fresh(), 'BREAKDOWN', 180, 'GJ01ZZ9999', 'Axle issue', $now);
        $this->assertSame('BREAKDOWN', $ext['reason_code']);
        $this->assertSame('EXTENDED', $bill2h->fresh()->status);

        try {
            $guard->generateExtensionPayload($bill2h, 'INVALID_REASON', 100);
            $this->fail('Expected invalid reason');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Invalid extension reason', $e->getMessage());
        }

        try {
            $guard->generateExtensionPayload($billNoDate, 'BREAKDOWN', 100);
            $this->fail('Expected missing deadline');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('without an existing validity', $e->getMessage());
        }

        $farFuture = EwayBill::query()->create([
            'company_uuid' => 'comp_1',
            'ewb_number' => '666666666666',
            'valid_until' => $now->addHours(20),
            'status' => 'ACTIVE',
        ]);
        $this->assertSame('ACTIVE', $guard->classifyAlertState($farFuture, $now));
        try {
            $guard->generateExtensionPayload($farFuture, 'ACCIDENT', 100, null, null, $now);
            $this->fail('Expected outside 8h window');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('outside legal GST 8-hour window', $e->getMessage());
        }
    }

    public function test_official_17393_cbic_hsn_catalog_fuzzy_matcher_and_10_profile_gate(): void
    {
        $matcher = new HsnMatcherService();
        $seeded = $matcher->ensureSeeded();
        $this->assertGreaterThan(17000, $seeded);
        $this->assertSame(count(HsnCatalogDataset::allRows()), $seeded);
        // Second call is idempotent
        $this->assertSame($seeded, $matcher->ensureSeeded());

        $this->assertSame([], $matcher->match('   '));
        $this->assertSame([], $matcher->match('a'));
        $this->assertSame([], $matcher->match('1'));
        $this->assertSame('28', $matcher->match('2899')[0]['hsn_code']);

        // Trade slang & real official CBIC lookup across risk profiles
        $textileMatches = $matcher->match('cotton grey fabric');
        $this->assertStringStartsWith('5208', $textileMatches[0]['hsn_code']);
        $this->assertSame('TEXTILES_MOISTURE', $textileMatches[0]['risk_profile']);

        $steelMatches = $matcher->match('steel coil');
        $this->assertSame('72', $steelMatches[0]['chapter']);
        $this->assertSame('HEAVY_STEEL', $steelMatches[0]['risk_profile']);

        // Typo fuzzy match via Levenshtein ("cottn fabrc")
        $typoMatches = $matcher->match('cottn fabrc');
        $this->assertNotEmpty($typoMatches);

        // Digit prefix / exact / 6-digit fallback / chapter lookup + 6907 Ceramic / 8481 Machinery / 1006 Agri
        $this->assertStringStartsWith('7208', $matcher->match('7208')[0]['hsn_code']);
        $this->assertSame('720837', $matcher->match('720837')[0]['hsn_code']);
        $this->assertSame('72083710', $matcher->match('72083710')[0]['hsn_code']);
        $this->assertSame('720837', $matcher->match('72083799')[0]['hsn_code']);
        $this->assertSame('28', $matcher->match('28')[0]['chapter']);
        $this->assertSame('FRAGILE_CERAMIC_GLASS', $matcher->resolveByCode('6907')['risk_profile']);
        $this->assertSame('HEAVY_MACHINERY_ODC', $matcher->resolveByCode('8481')['risk_profile']);
        $this->assertSame('FOOD_AGRI_BULK', $matcher->resolveByCode('1006')['risk_profile']);
        $this->assertSame('EXIM_CONTAINER', $matcher->resolveByCode('8609')['risk_profile']);
        $this->assertSame('HAZMAT_CHEMICALS', $matcher->resolveByCode('8507')['risk_profile']);
        $this->assertSame('STANDARD_GENERAL', $matcher->resolveByCode('0000')['risk_profile']);

        // Dynamic checklist & gate enforcement
        $service = new ComplianceChecklistService($matcher);
        $checklist = $service->createChecklist('7208', 'ord_steel_1', null, 'comp_1');
        $this->assertSame('HEAVY_STEEL', $checklist->risk_profile);

        $gateBlocked = $service->evaluateDispatchGate('ord_steel_1');
        $this->assertFalse($gateBlocked['allowed']);

        try {
            $service->verifyChecklist($checklist, ['axle_weight_limit' => true], 'Ramesh', true);
            $this->fail('Expected incomplete items failure');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('remain unchecked', $e->getMessage());
        }

        $allTrue = [];
        foreach ($checklist->items as $item) {
            $allTrue[$item['key']] = ['passed' => true, 'evidence_note' => 'Verified'];
        }
        $service->verifyChecklist($checklist, $allTrue, null, false);
        try {
            $service->verifyChecklist($checklist->fresh(), $allTrue, '', true);
            $this->fail('Expected missing supervisor failure');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Supervisor name is required', $e->getMessage());
        }

        $service->verifyChecklist($checklist->fresh(), $allTrue, 'Supervisor Patel', true);
        $gatePassed = $service->evaluateDispatchGate('ord_steel_1');
        $this->assertTrue($gatePassed['allowed']);

        // High declared value >= 50,000 without EWB blocks gate
        LorryReceipt::query()->create([
            'company_uuid' => 'comp_1',
            'order_uuid' => 'ord_high_val',
            'lr_number' => 'LR-999',
            'lr_date' => '2026-12-02',
            'consignor_name' => 'A',
            'consignee_name' => 'B',
            'declared_goods_value' => 75000,
            'taxable_value' => 18000,
        ]);
        $highValGate = $service->evaluateDispatchGate('ord_high_val');
        $this->assertFalse($highValGate['allowed']);
        $this->assertCount(2, $highValGate['reasons']);

        // Expired EWB + missing Part-B vehicle number both block gate
        $service->verifyChecklist(
            $service->createChecklist('5208', 'ord_expired_ewb'),
            [
                'triple_tarpaulin' => true,
                'bay_floor_dryness' => true,
                'bale_count_reconciled' => true,
            ],
            'Supervisor Shah',
            true
        );
        EwayBill::query()->create([
            'order_uuid' => 'ord_expired_ewb',
            'ewb_number' => '999999999999',
            'ewb_mode' => 'ROAD',
            'valid_until' => CarbonImmutable::now()->subHour(),
            'status' => 'ACTIVE',
        ]);
        $expiredGate = $service->evaluateDispatchGate('ord_expired_ewb');
        $this->assertFalse($expiredGate['allowed']);
        $this->assertCount(2, $expiredGate['reasons']);
        $this->assertSame('EXPIRED', $expiredGate['eway_bill_status']);
        $this->assertInstanceOf(HsnCode::class, HsnCode::query()->first());
        $this->assertInstanceOf(TripChecklist::class, $checklist->fresh());
    }
}
