import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanHardeningHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked isBusy = false;
    @tracked auditResult = null;
    @tracked backupManifest = null;
    @tracked diagnostics = null;

    auditColumns = [
        { key: 'action_key', label: 'Action' },
        { key: 'actor_email', label: 'Actor' },
        { key: 'entity_type', label: 'Entity' },
        { key: 'entity_public_id', label: 'ID' },
        { key: 'recorded_at', label: 'Timestamp' },
    ];

    async runTask(fn) {
        this.isBusy = true;
        try {
            await fn();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async verifyAuditChain() {
        await this.runTask(async () => {
            const response = await this.fetch.post('nvan/security/audit-logs/verify', {});
            this.auditResult = response.data;
            this.notifications.success(`Audit ledger checked: ${response.data.entries_checked} entries.`);
        });
    }

    @action async generateBackup() {
        await this.runTask(async () => {
            const response = await this.fetch.post('nvan/system/backup-manifest', {});
            this.backupManifest = response.data;
            this.notifications.success('Encrypted R2 backup manifest generated.');
        });
    }

    @action async runDiagnostics() {
        await this.runTask(async () => {
            const response = await this.fetch.get('nvan/system/diagnostics');
            this.diagnostics = response.data;
            this.notifications.success(`System status: ${response.data.status}`);
        });
    }
}
