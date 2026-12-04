import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanShowcaseLandingComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked trucksCount = '30';
    @tracked roiEstimate = null;
    @tracked isBusy = false;

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action async calculateRoi() {
        this.isBusy = true;
        try {
            const response = await this.fetch.get(`nvan/public/roi-estimate?trucks_count=${Number(this.trucksCount)}`);
            this.roiEstimate = response.data;
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
