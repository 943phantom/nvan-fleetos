import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanTrackingPortalComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked tracking = null;
    @tracked isBusy = false;

    constructor(owner, args) {
        super(owner, args);
        this.loadTracking();
    }

    @action async loadTracking() {
        this.isBusy = true;
        try {
            const response = await this.fetch.get(`nvan/public/track/${this.args.trackingCode}`);
            this.tracking = response.data;
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
