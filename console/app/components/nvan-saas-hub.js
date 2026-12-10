import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanSaasHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked activeTab = 'tenants';
    @tracked isBusy = false;

    @tracked organizationName = '';
    @tracked subscriptionTier = 'ENTERPRISE_GLOBAL_LSOS';
    @tracked customDomain = 'ops.nvanlogistics.com';
    @tracked activeTenant = null;

    @tracked vehiclesCsv = 'GJ01NV4801,32FT_MXL';
    @tracked wizardSummary = null;

    @tracked userEmail = '';
    @tracked userName = '';
    @tracked roleKey = 'DISPATCH_SUPERVISOR';
    @tracked activeAssignment = null;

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

    @action selectTab(tab) {
        this.activeTab = tab;
    }

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action async provisionTenant() {
        await this.runTask(async () => {
            const response = await this.fetch.post('nvan/saas/tenants', {
                organization_name: this.organizationName,
                subscription_tier: this.subscriptionTier,
                custom_domain: this.customDomain,
            });
            this.activeTenant = response.data;
            this.notifications.success(`Tenant ${response.data.organization_name} provisioned.`);
        });
    }

    @action async runWizard() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/saas/tenants/${this.activeTenant.public_id}/wizard`, {
                branch_hubs: ['ASLALI_HUB', 'BHIWANDI_HUB'],
                vehicles_csv: this.vehiclesCsv,
            });
            this.wizardSummary = response.data;
            this.notifications.success(`Imported ${response.data.vehicles_imported} vehicles.`);
        });
    }

    tenantColumns = [
        { key: 'public_id', label: 'Tenant ID' },
        { key: 'organization_name', label: 'Organization' },
        { key: 'subscription_tier', label: 'Tier' },
        { key: 'custom_domain', label: 'Domain' },
        { key: 'status', label: 'Status' },
    ];

    @action selectTenant(row) {
        this.activeTenant = row;
    }

    @action async assignRbacRole() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/saas/tenants/${this.activeTenant.public_id}/roles`, {
                user_email: this.userEmail,
                user_name: this.userName,
                role_key: this.roleKey,
            });
            this.activeAssignment = response.data;
            this.notifications.success(`Assigned ${response.data.role_key} to ${response.data.user_email}.`);
        });
    }
}
