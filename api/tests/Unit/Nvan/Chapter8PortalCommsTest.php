<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\LorryReceipt;
use App\Models\Nvan\MarketBroker;
use App\Models\Nvan\NotificationDispatch;
use App\Models\Nvan\ParcelBooking;
use App\Models\Nvan\PodSubmission;
use App\Services\Nvan\CustomerPortalAndCommsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter8PortalCommsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_notification_dispatches')->delete();
        DB::table('nvan_pod_submissions')->delete();
        DB::table('nvan_parcel_bookings')->delete();
        DB::table('nvan_brokerage_indents')->delete();
        DB::table('nvan_market_brokers')->delete();
        DB::table('nvan_lorry_receipts')->delete();
    }

    public function test_public_tracking_multi_channel_notifications_and_roi_calculator(): void
    {
        $svc = new CustomerPortalAndCommsService();

        $this->assertNull($svc->resolvePublicTracking('   '));
        $this->assertNull($svc->resolvePublicTracking('NON_EXISTENT'));

        // Brokerage indent + linked POD tracking
        $broker = MarketBroker::query()->create([
            'company_uuid' => 'comp_p_1',
            'vendor_name' => 'Shreenath',
            'phone' => '919825011223',
            'pan_number' => 'ABCDE1234F',
        ]);
        $indent = BrokerageIndent::query()->create([
            'company_uuid' => 'comp_p_1',
            'indent_number' => 'IND-TRK-1',
            'broker_uuid' => $broker->uuid,
            'customer_name' => 'Tata AutoComp',
            'origin_hub' => 'Sanand',
            'destination_hub' => 'Chakan',
            'vehicle_registration' => 'GJ01MK7788',
            'customer_rate' => 55000,
            'lorry_hire_rate' => 48000,
            'pod_approved' => true,
            'status' => 'POD_APPROVED',
        ]);
        PodSubmission::query()->create([
            'pod_token' => 'tok_trk_1',
            'indent_uuid' => $indent->uuid,
            'consignee_name' => 'Tata AutoComp',
            'r2_archive_url' => 'r2://nvan-pods/pod_trk-1.jpg',
            'status' => 'DELIVERED',
        ]);
        $indTrack = $svc->resolvePublicTracking('IND-TRK-1');
        $this->assertSame('BROKERAGE_INDENT', $indTrack['source_type']);
        $this->assertSame('r2://nvan-pods/pod_trk-1.jpg', $indTrack['pod_url']);

        // LTL Parcel tracking
        ParcelBooking::query()->create([
            'token_number' => 'TKN-TRK-2',
            'barcode_code' => 'FOS-TRK-2',
            'booking_hub' => 'Aslali',
            'destination_hub' => 'Surat',
            'consignor_name' => 'Mill',
            'consignee_name' => 'Trader',
            'actual_weight_kg' => 25,
            'chargeable_weight_kg' => 25,
            'freight_amount' => 450,
            'status' => 'DELIVERED',
        ]);
        $pclTrack = $svc->resolvePublicTracking('TKN-TRK-2');
        $this->assertSame('LTL_PARCEL', $pclTrack['source_type']);

        // Lorry Receipt tracking
        LorryReceipt::query()->create([
            'lr_number' => 'LR-TRK-3',
            'lr_date' => '2026-12-04',
            'booking_branch' => 'Ahmedabad',
            'delivery_branch' => 'Mumbai',
            'consignor_name' => 'A',
            'consignee_name' => 'B',
            'vehicle_registration' => 'GJ01NV4801',
            'total_freight_amount' => 12000,
            'status' => 'ISSUED',
        ]);
        $lrTrack = $svc->resolvePublicTracking('LR-TRK-3');
        $this->assertSame('LORRY_RECEIPT', $lrTrack['source_type']);

        // Notifications: invalid event, WhatsApp webhook success, webhook fail -> Email fallback
        try {
            $svc->dispatchMilestoneNotification(['tracking_code' => 'IND-TRK-1', 'milestone_event' => 'BAD', 'recipient_name' => 'X']);
            $this->fail('Expected invalid milestone event');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unsupported notification milestone event', $e->getMessage());
        }

        Http::fake([
            'hooks.wa.ok/*' => Http::response(['ok' => true], 200),
            'hooks.wa.fail/*' => function () {
                throw new \RuntimeException('wa down');
            },
        ]);
        Mail::fake();

        config(['services.nvan_whatsapp.webhook_url' => 'https://hooks.wa.ok/send']);
        $wa = $svc->dispatchMilestoneNotification([
            'tracking_code' => 'IND-TRK-1',
            'milestone_event' => 'DISPATCHED',
            'recipient_name' => 'Tata Ops',
            'recipient_phone' => '9825011223',
        ]);
        $this->assertSame('WHATSAPP_WEBHOOK', $wa->channel_used);

        config(['services.nvan_whatsapp.webhook_url' => 'https://hooks.wa.fail/send']);
        $emailFallback = $svc->dispatchMilestoneNotification([
            'tracking_code' => 'IND-TRK-1',
            'milestone_event' => 'DELIVERED',
            'recipient_name' => 'Tata Ops',
            'recipient_phone' => '9825011223',
            'recipient_email' => 'ops@tata.in',
        ]);
        $this->assertSame('EMAIL_FALLBACK', $emailFallback->channel_used);
        $this->assertInstanceOf(NotificationDispatch::class, $emailFallback);
        config(['services.nvan_whatsapp.webhook_url' => null]);

        // ROI calculator
        $roi = $svc->calculateRoiSavings(30, 8, 14.0);
        $this->assertGreaterThan(500000.0, $roi['estimated_annual_roi_inr']);
    }
}
