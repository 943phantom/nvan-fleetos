import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanPodHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked isBusy = false;
    @tracked consigneeName = '';
    @tracked indentId = '';
    @tracked driverPhone = '';
    @tracked createdLink = null;
    @tracked overviewStats = null;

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

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action async issuePodLink() {
        await this.runTask(async () => {
            const response = await this.fetch.post('nvan/pods/links', {
                consignee_name: this.consigneeName,
                indent_id: this.indentId,
                driver_phone: this.driverPhone,
            });
            this.createdLink = response;
            this.notifications.success(`e-POD link issued for ${response.pod.consignee_name}.`);
        });
    }

    @action async refreshOverview() {
        await this.runTask(async () => {
            this.overviewStats = await this.fetch.get('nvan/pods/overview');
            this.notifications.success('POD & Vision AI metrics refreshed.');
        });
    }
}
