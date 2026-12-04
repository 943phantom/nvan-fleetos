<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\LorryReceipt;
use App\Models\User;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter8PortalApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_notification_dispatches')->delete();
        DB::table('nvan_lorry_receipts')->delete();

        $user = new User(['name' => 'FleetOS Comms Ops', 'email' => 'comms@fleetos.in']);
        $user->setAttribute('company_uuid', 'comp_portal_api_1');
        Sanctum::actingAs($user);
    }

    public function test_public_tracking_roi_and_notification_dispatcher_api(): void
    {
        $this->getJson('/int/v1/nvan/public/track/MISSING')->assertStatus(404);

        LorryReceipt::query()->create([
            'company_uuid' => 'comp_portal_api_1',
            'lr_number' => 'LR-API-901',
            'lr_date' => '2026-12-04',
            'booking_branch' => 'Sanand',
            'delivery_branch' => 'Bhiwandi',
            'consignor_name' => 'A',
            'consignee_name' => 'B',
            'vehicle_registration' => 'GJ01NV4801',
            'total_freight_amount' => 15000,
            'status' => 'ISSUED',
        ]);

        $this->getJson('/int/v1/nvan/public/track/LR-API-901')
            ->assertStatus(200)
            ->assertJsonPath('data.source_type', 'LORRY_RECEIPT');

        $this->getJson('/int/v1/nvan/public/roi-estimate?trucks_count=40')
            ->assertStatus(200)
            ->assertJsonPath('data.trucks_count', 40);

        $this->postJson('/int/v1/nvan/notifications/dispatch', [
            'tracking_code' => 'LR-API-901',
            'milestone_event' => 'INVALID',
            'recipient_name' => 'Buyer',
        ])->assertStatus(422);

        Mail::fake();
        $this->postJson('/int/v1/nvan/notifications/dispatch', [
            'tracking_code' => 'LR-API-901',
            'milestone_event' => 'OUT_FOR_DELIVERY',
            'recipient_name' => 'Buyer',
            'recipient_email' => 'buyer@example.in',
        ])->assertStatus(201)->assertJsonPath('data.channel_used', 'EMAIL_FALLBACK');

        $this->getJson('/int/v1/nvan/notifications')->assertStatus(200)->assertJsonCount(1, 'data');
    }

    public function test_unfiltered_notifications_work_without_company_uuid(): void
    {
        $userNoCompany = new User(['name' => 'Global Comms']);
        Sanctum::actingAs($userNoCompany);

        $this->getJson('/int/v1/nvan/notifications')->assertStatus(200);
    }
}
