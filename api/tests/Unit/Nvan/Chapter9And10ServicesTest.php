<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\AuditLog;
use App\Services\Nvan\EnterpriseHardeningService;
use App\Services\Nvan\GtmContentService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter9And10ServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_audit_logs')->delete();
    }

    public function test_gtm_case_studies_audit_hash_chain_backup_manifest_and_diagnostics(): void
    {
        $gtm = new GtmContentService();
        $playbook = $gtm->getGtmPlaybook();
        $this->assertCount(3, $playbook['case_studies']);
        $this->assertCount(3, $playbook['seo_guides']);

        $hardening = new EnterpriseHardeningService();

        try {
            $hardening->recordAudit(['actor_email' => '', 'action_key' => 'X']);
            $this->fail('Expected audit actor/action guard');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('actor_email and action_key', $e->getMessage());
        }

        $a1 = $hardening->recordAudit([
            'company_uuid' => 'comp_sec_1',
            'actor_email' => 'auditor@nvan.in',
            'action_key' => 'INDENT_LOSS_LEADER_OVERRIDE',
            'entity_type' => 'BrokerageIndent',
            'entity_public_id' => 'ind_01',
            'before_state' => ['allow_loss_leader' => false],
            'after_state' => ['allow_loss_leader' => true],
        ]);
        $a2 = $hardening->recordAudit([
            'company_uuid' => 'comp_sec_1',
            'actor_email' => 'ops@nvan.in',
            'action_key' => 'POD_APPROVED',
            'entity_type' => 'PodSubmission',
            'entity_public_id' => 'pod_01',
            'after_state' => [
                'status' => 'DELIVERED',
                'tags' => ['clean', 'geostamped'],
                'meta' => ['z' => 1, 'a' => 2],
            ],
        ]);
        $this->assertSame($a1->entry_hash, $a2->previous_hash);

        $verified = $hardening->verifyAuditChain('comp_sec_1');
        $this->assertTrue($verified['verified']);
        $this->assertSame(2, $verified['entries_checked']);

        $manifest = $hardening->generateBackupManifest(['nvan_audit_logs' => 2]);
        $this->assertStringStartsWith('r2://nvan-backups/fleetos-db-', $manifest['backup_object_url']);
        $this->assertSame(0.0, $manifest['storage_cost_inr']);

        $diag = $hardening->runSystemDiagnostics('comp_sec_1');
        $this->assertSame('HEALTHY', $diag['status']);
        $this->assertTrue($diag['database_connected']);

        $exitCode = Artisan::call('nvan:verify-system-health');
        $this->assertSame(0, $exitCode);

        // Simulate tampering directly in DB -> chain verification detects exact tampered row
        AuditLog::query()->where('id', $a2->id)->update(['action_key' => 'TAMPERED_ACTION']);
        $tampered = $hardening->verifyAuditChain('comp_sec_1');
        $this->assertFalse($tampered['verified']);
        $this->assertSame($a2->public_id, $tampered['broken_public_id']);
    }
}
