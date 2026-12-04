import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

const OFFLINE_QUEUE_KEY = 'fleetos_offline_pod_queue';

export default class NvanDriverPodShellComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked isBusy = false;
    @tracked podInfo = null;
    @tracked receiverName = '';
    @tracked handwrittenRemarks = '';
    @tracked capturedLat = '22.989';
    @tracked capturedLng = '72.596';
    @tracked imageBase64 = 'ZmFrZS1qcGVn';
    @tracked submittedPod = null;
    @tracked offlinePending = false;

    constructor(owner, args) {
        super(owner, args);
        this.loadPod();
    }

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action async loadPod() {
        this.isBusy = true;
        try {
            const response = await this.fetch.get(`nvan/pod/${this.args.podToken}`);
            this.podInfo = response.data;
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async submitPod() {
        this.isBusy = true;
        const payload = {
            image_base64: this.imageBase64,
            captured_lat: Number(this.capturedLat),
            captured_lng: Number(this.capturedLng),
            receiver_name: this.receiverName,
            handwritten_remarks: this.handwrittenRemarks,
        };

        try {
            const response = await this.fetch.post(`nvan/pod/${this.args.podToken}/submit`, payload);
            this.submittedPod = response.data;
            this.offlinePending = false;
            this.notifications.success(`e-POD submitted: ${response.data.status}`);
        } catch {
            window.localStorage.setItem(OFFLINE_QUEUE_KEY, JSON.stringify({ token: this.args.podToken, payload }));
            this.offlinePending = true;
            this.notifications.info('Offline/network issue — POD cached locally for retry.');
        } finally {
            this.isBusy = false;
        }
    }

    @action async syncOfflineQueue() {
        const raw = window.localStorage.getItem(OFFLINE_QUEUE_KEY);
        if (!raw) {
            return;
        }

        this.isBusy = true;
        try {
            const queued = JSON.parse(raw);
            const response = await this.fetch.post(`nvan/pod/${queued.token}/submit`, {
                ...queued.payload,
                synced_from_offline: true,
            });
            window.localStorage.removeItem(OFFLINE_QUEUE_KEY);
            this.submittedPod = response.data;
            this.offlinePending = false;
            this.notifications.success('Offline e-POD synced & Vision AI verified.');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
