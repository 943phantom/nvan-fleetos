<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\MarketBroker;
use App\Models\Nvan\PodSubmission;
use App\Services\Nvan\PodVisionAndArchiveService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter6PodServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_pod_submissions')->delete();
        DB::table('nvan_brokerage_indents')->delete();
        DB::table('nvan_market_brokers')->delete();
    }

    public function test_pod_link_geostamp_gemini_vision_r2_archive_and_brokerage_auto_settle_or_dispute(): void
    {
        $svc = new PodVisionAndArchiveService();

        $this->assertSame(0.0, $svc->haversineMeters(22.98, 72.59, 22.98, 72.59));
        $this->assertGreaterThan(1000.0, $svc->haversineMeters(22.98, 72.59, 23.05, 72.65));

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => '```json' . "\n" . json_encode([
                                    'stamp_detected' => true,
                                    'stamp_text' => 'TATA AUTOCOMP RECEIVING',
                                    'signature_detected' => true,
                                    'receiver_name' => 'Ramesh Gatekeeper',
                                    'handwritten_remarks' => 'Received in good condition',
                                    'has_shortage_or_damage' => false,
                                    'confidence' => 0.96,
                                ]) . "\n```",
                            ]],
                        ],
                    ]],
                ], 200)
                ->pushStatus(500)
                ->push(function () {
                    throw new \RuntimeException('gemini timeout');
                }),
        ]);

        config(['services.nvan_gemini.api_key' => 'test-free-key']);
        $aiClean = $svc->analyzePodImageWithVision(base64_encode('jpeg-bytes'));
        $this->assertSame('GEMINI_VISION', $aiClean['ocr_provider']);
        $this->assertTrue($aiClean['stamp_detected']);

        // Second call hits 500 -> falls back cleanly to deterministic parser
        $fallbackDamage = $svc->analyzePodImageWithVision(base64_encode('jpeg-bytes'), '2 bags torn on pallet 3');
        $this->assertSame('LOCAL_DETERMINISTIC', $fallbackDamage['ocr_provider']);
        $this->assertTrue($fallbackDamage['has_shortage_or_damage']);

        // Third call throws connection exception -> catch branch falls back cleanly
        $fallbackException = $svc->analyzePodImageWithVision(base64_encode('jpeg-bytes'), 'clean delivery');
        $this->assertSame('LOCAL_DETERMINISTIC', $fallbackException['ocr_provider']);
        $this->assertFalse($fallbackException['has_shortage_or_damage']);
        config(['services.nvan_gemini.api_key' => null]);

        // Create linked indent
        $broker = MarketBroker::query()->create([
            'company_uuid' => 'comp_pod_1',
            'vendor_name' => 'Shreenath POD Partner',
            'phone' => '919825011223',
            'pan_number' => 'ABCDE1234F',
            'tds_section' => '194C_1PCT',
            'tds_rate_pct' => 1.0,
            'kyc_verified' => true,
        ]);

        $indentClean = BrokerageIndent::query()->create([
            'company_uuid' => 'comp_pod_1',
            'indent_number' => 'IND-POD-CLEAN',
            'broker_uuid' => $broker->uuid,
            'customer_name' => 'Tata AutoComp',
            'origin_hub' => 'Sanand',
            'destination_hub' => 'Chakan',
            'vehicle_registration' => 'GJ01MK7788',
            'customer_rate' => 55000,
            'lorry_hire_rate' => 48000,
            'net_hire_payable' => 47520,
            'balance_payable' => 12000,
            'status' => 'IN_TRANSIT',
        ]);

        $link = $svc->createPodLink([
            'company_uuid' => 'comp_pod_1',
            'indent_uuid' => $indentClean->uuid,
            'consignee_name' => 'Tata AutoComp Chakan',
            'driver_name' => 'Raju',
            'driver_phone' => '9825011223',
            'expected_lat' => 18.76,
            'expected_lng' => 73.86,
            'geofence_radius_m' => 500,
        ]);
        /** @var PodSubmission $pod */
        $pod = $link['pod'];
        $this->assertStringContainsString('/pod/', $link['capture_url']);
        $this->assertStringContainsString('wa.me/919825011223', (string) $link['whatsapp_deep_link']);
        $this->assertSame($indentClean->id, $pod->indent->id);

        // Input & geofence guards
        try {
            $svc->submitDriverPod($pod, ['image_base64' => '', 'captured_lat' => 18.76, 'captured_lng' => 73.86]);
            $this->fail('Expected empty image error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('JPEG image', $e->getMessage());
        }

        try {
            $svc->submitDriverPod($pod, ['image_base64' => '%%%bad%%%', 'captured_lat' => 18.76, 'captured_lng' => 73.86]);
            $this->fail('Expected bad base64 error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Invalid base64', $e->getMessage());
        }

        try {
            $svc->submitDriverPod($pod, ['image_base64' => base64_encode('x'), 'image_size_kb' => 600, 'captured_lat' => 18.76, 'captured_lng' => 73.86]);
            $this->fail('Expected >512KB limit error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('512 KB', $e->getMessage());
        }

        try {
            $svc->submitDriverPod($pod, ['image_base64' => base64_encode('x'), 'captured_lat' => 19.50, 'captured_lng' => 74.50]);
            $this->fail('Expected geofence block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('outside consignee gate geofence', $e->getMessage());
        }

        // Clean submission auto-unlocks linked BrokerageIndent POD!
        $submitted = $svc->submitDriverPod($pod, [
            'image_base64' => base64_encode('clean-pod-jpeg'),
            'captured_lat' => 18.7605,
            'captured_lng' => 73.8605,
            'gps_accuracy_m' => 12.5,
            'receiver_name' => 'Gate Supervisor Rao',
            'synced_from_offline' => true,
        ]);
        $this->assertSame('DELIVERED', $submitted->status);
        $this->assertStringStartsWith('r2://nvan-pods/', (string) $submitted->r2_archive_url);
        $this->assertTrue($indentClean->fresh()->pod_approved);

        // Duplicate submission blocked
        try {
            $svc->submitDriverPod($submitted, ['image_base64' => base64_encode('x'), 'captured_lat' => 18.76, 'captured_lng' => 73.86]);
            $this->fail('Expected duplicate POD block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('already been completed', $e->getMessage());
        }

        // Shortage/damage remark triggers DELIVERED_WITH_EXCEPTION & auto-disputes linked indent
        $indentDmg = BrokerageIndent::query()->create([
            'company_uuid' => 'comp_pod_1',
            'indent_number' => 'IND-POD-DMG',
            'broker_uuid' => $broker->uuid,
            'customer_name' => 'Surat Mill',
            'origin_hub' => 'Aslali',
            'destination_hub' => 'Surat',
            'vehicle_registration' => 'GJ05BX1122',
            'customer_rate' => 25000,
            'lorry_hire_rate' => 20000,
            'net_hire_payable' => 19800,
            'balance_payable' => 5000,
            'status' => 'IN_TRANSIT',
        ]);

        $dmgLink = $svc->createPodLink([
            'company_uuid' => 'comp_pod_1',
            'indent_uuid' => $indentDmg->uuid,
            'consignee_name' => 'Surat Mill Gate',
        ]);
        $dmgSubmitted = $svc->submitDriverPod($dmgLink['pod'], [
            'image_base64' => base64_encode('damaged-pod-jpeg'),
            'captured_lat' => 21.17,
            'captured_lng' => 72.83,
            'handwritten_remarks' => '5 cartons rejected due to wet damage',
        ]);
        $this->assertSame('DELIVERED_WITH_EXCEPTION', $dmgSubmitted->status);
        $this->assertSame('POD_DISPUTED', $indentDmg->fresh()->status);
    }
}
