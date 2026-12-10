import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanPortalHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked isBusy = false;
    @tracked trackingCode = '';
    @tracked milestoneEvent = 'DISPATCHED';
    @tracked recipientName = '';
    @tracked recipientPhone = '';
    @tracked recipientEmail = '';
    @tracked lastDispatch = null;

    dispatchColumns = [
        { key: 'tracking_code', label: 'Code' },
        { key: 'milestone_event', label: 'Milestone' },
        { key: 'recipient_name', label: 'Recipient' },
        { key: 'channel_used', label: 'Channel' },
        { key: 'delivery_status', label: 'Status' },
    ];

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action async dispatchAlert() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/notifications/dispatch', {
                tracking_code: this.trackingCode,
                milestone_event: this.milestoneEvent,
                recipient_name: this.recipientName,
                recipient_phone: this.recipientPhone,
                recipient_email: this.recipientEmail,
            });
            this.lastDispatch = response.data;
            this.notifications.success(`Alert dispatched via ${response.data.channel_used}.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
