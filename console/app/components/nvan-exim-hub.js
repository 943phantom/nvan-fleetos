import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanEximHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked activeTab = 'shipments';
    @tracked isBusy = false;

    // 5.2 & 5.3 EXIM Shipment, AIS & Berthing
    @tracked jobNumber = '';
    @tracked shipperName = '';
    @tracked consigneeName = '';
    @tracked vesselName = '';
    @tracked imoNumber = '9321483';
    @tracked originPortCode = 'CNSHA';
    @tracked destinationPortCode = 'INMUN';
    @tracked nextMilestone = 'BERTHED_DISCHARGING';
    @tracked berthTerminal = 'AMCT-1';
    @tracked activeShipment = null;

    // 5.1 ISO Containers & Dual Seals
    @tracked containerNumber = '';
    @tracked isoSizeType = '40FT_HC';
    @tracked cargoWeightKg = '24000';
    @tracked bottleSealNumber = '';
    @tracked customsRfidSealNumber = '';
    @tracked activeContainer = null;

    // 5.4 Port Demurrage & JIT Trailer
    @tracked demurrageReport = null;
    @tracked jitTripId = '';

    // 5.5 EXIM Digital Document Vault
    @tracked documentType = 'BILL_OF_LADING';
    @tracked documentNumber = '';
    @tracked fileUrl = 'r2://exim/bl-default.pdf';
    @tracked activeDocument = null;
    @tracked downloadGrant = null;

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

    @action async createShipment() {
        await this.runTask(async () => {
            const response = await this.fetch.post('nvan/exim/shipments', {
                job_number: this.jobNumber,
                shipper_name: this.shipperName,
                consignee_name: this.consigneeName,
                vessel_name: this.vesselName,
                imo_number: this.imoNumber,
                origin_port_code: this.originPortCode,
                destination_port_code: this.destinationPortCode,
            });
            this.activeShipment = response.data;
            this.notifications.success(`EXIM Job ${response.data.job_number} created.`);
        });
    }

    @action async pollAis() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/exim/shipments/${this.activeShipment.public_id}/ais-poll`, {
                lat: 22.71,
                lng: 69.68,
                speed_knots: 14.5,
            });
            this.activeShipment = response.data;
            this.notifications.success(`AIS telemetry refreshed (${response.data.speed_knots} kn).`);
        });
    }

    @action async advanceMilestone() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/exim/shipments/${this.activeShipment.public_id}/milestone`, {
                milestone_status: this.nextMilestone,
                berth_terminal: this.berthTerminal,
            });
            this.activeShipment = response.data;
            this.notifications.success(`Milestone updated: ${response.data.milestone_status}`);
        });
    }

    @action async registerContainer() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/exim/shipments/${this.activeShipment.public_id}/containers`, {
                container_number: this.containerNumber,
                iso_size_type: this.isoSizeType,
                cargo_weight_kg: Number(this.cargoWeightKg),
            });
            this.activeContainer = response.data;
            this.notifications.success(`Container ${response.data.container_number} registered.`);
        });
    }

    @action async verifyDualSeals() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/exim/containers/${this.activeContainer.public_id}/verify-seals`, {
                bottle_seal_number: this.bottleSealNumber,
                customs_rfid_seal_number: this.customsRfidSealNumber,
            });
            this.activeContainer = response.data;
            this.notifications.success(`Dual seals verified for ${response.data.container_number}.`);
        });
    }

    @action async checkDemurrage() {
        await this.runTask(async () => {
            const response = await this.fetch.get(`nvan/exim/shipments/${this.activeShipment.public_id}/demurrage`);
            this.demurrageReport = response.data;
            this.notifications.success(`Demurrage risk: ${response.data.risk_level}`);
        });
    }

    @action async dispatchJitTrailer() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/exim/shipments/${this.activeShipment.public_id}/jit-trailer`, {
                trip_id: this.jitTripId,
            });
            this.activeShipment = response.data;
            this.notifications.success('JIT port flatbed trailer dispatched.');
        });
    }

    @action async uploadDocument() {
        await this.runTask(async () => {
            const response = await this.fetch.post(`nvan/exim/shipments/${this.activeShipment.public_id}/documents`, {
                document_type: this.documentType,
                document_number: this.documentNumber,
                file_url: this.fileUrl,
            });
            this.activeDocument = response.data;
            this.notifications.success(`${response.data.document_type} archived in EXIM Vault.`);
        });
    }

    shipmentColumns = [
        { key: 'public_id', label: 'Shipment ID' },
        { key: 'job_number', label: 'Job #' },
        { key: 'vessel_name', label: 'Vessel' },
        { key: 'destination_port_code', label: 'Port' },
        { key: 'milestone_status', label: 'Milestone' },
    ];

    @action selectShipment(row) {
        this.activeShipment = row;
    }

    @action async authorizeClientDownload() {
        await this.runTask(async () => {
            const response = await this.fetch.get(`nvan/exim/documents/${this.activeDocument.public_id}/download`);
            this.downloadGrant = response.data;
            this.notifications.success('Client download authorized.');
        });
    }
}
