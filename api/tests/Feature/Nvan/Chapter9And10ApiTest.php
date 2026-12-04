<?php

namespace Tests\Feature\Nvan;

use App\Models\User;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter9And10ApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_audit_logs')->delete();

        $user = new User(['name' => 'FleetOS Security Admin', 'email' => 'security@fleetos.in']);
        $user->setAttribute('company_uuid', 'comp_sec_api_1');
        Sanctum::actingAs($user);
    }

    public function test_gtm_case_studies_audit_ledger_backup_and_system_diagnostics_api(): void
    {
        $this->getJson('/int/v1/nvan/public/case-studies')
            ->assertStatus(200)
            ->assertJsonCount(3, 'data.case_studies');

        $this->postJson('/int/v1/nvan/security/audit-logs', [
            'actor_email' => '   ',
            'action_key' => 'TEST',
            'entity_type' => 'Broker',
            'entity_public_id' => 'brk_1',
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/security/audit-logs', [
            'actor_email' => 'auditor@fleetos.in',
            'action_key' => 'RATE_MODIFIED',
            'entity_type' => 'BrokerageIndent',
            'entity_public_id' => 'ind_1',
            'after_state' => ['lorry_hire_rate' => 48000],
        ])->assertStatus(201);

        $this->getJson('/int/v1/nvan/security/audit-logs')->assertStatus(200)->assertJsonCount(1, 'data');

        $this->postJson('/int/v1/nvan/security/audit-logs/verify')
            ->assertStatus(200)
            ->assertJsonPath('data.verified', true);

        $this->postJson('/int/v1/nvan/system/backup-manifest')
            ->assertStatus(200)
            ->assertJsonPath('data.storage_cost_inr', 0);

        $this->getJson('/int/v1/nvan/system/diagnostics')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'HEALTHY');
    }

    public function test_unfiltered_audit_queries_work_without_company_uuid(): void
    {
        $userNoCompany = new User(['name' => 'Global Security']);
        Sanctum::actingAs($userNoCompany);

        $this->getJson('/int/v1/nvan/security/audit-logs')->assertStatus(200);
    }
}
