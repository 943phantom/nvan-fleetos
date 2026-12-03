import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanBrokerageHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked activeTab = 'brokers';
    @tracked isBusy = false;

    // 4.1 Market Brokers (PAN / 194C TDS)
    @tracked vendorName = '';
    @tracked vendorPhone = '';
    @tracked panNumber = '';
    @tracked bankIfsc = '';
    @tracked tdsSection = '194C_1PCT';
    @tracked createdBroker = null;

    // 4.2 & 4.3 Two-Leg Margin Ledger & LHC
    @tracked indentNumber = '';
    @tracked brokerId = '';
    @tracked customerName = '';
    @tracked originHub = 'Aslali Hub';
    @tracked destinationHub = 'Bhiwandi Park';
    @tracked vehicleRegistration = '';
    @tracked customerRate = '55000';
    @tracked lorryHireRate = '48000';
    @tracked activeIndent = null;
    @tracked lhcResult = null;

    // 4.4 Advance Settlement & POD Lock
    @tracked settlementStage = 'ADVANCE';
    @tracked paymentMode = 'IMPS';
    @tracked settlementAmount = '36000';
    @tracked utrReference = '';
    @tracked podApproverName = '';

    // 4.5 LTL Parcel Counter & Cross-Dock
    @tracked bookingHub = 'ASLALI_HUB';
    @tracked parcelDestHub = 'SURAT_HUB';
    @tracked consignorName = '';
    @tracked consigneeName = '';
    @tracked actualWeightKg = '42';
    @tracked crossDockBin = 'ASL-SURAT-01';
    @tracked interlineTripId = '';
    @tracked activeParcel = null;
    @tracked interlineManifest = null;

    @action selectTab(tab) {
        this.activeTab = tab;
    }

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action async registerBroker() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/brokerage/brokers', {
                vendor_name: this.vendorName,
                phone: this.vendorPhone,
                pan_number: this.panNumber,
                bank_ifsc: this.bankIfsc,
                tds_section: this.tdsSection,
            });
            this.createdBroker = response.data;
            this.brokerId = response.data.public_id;
            this.notifications.success(`Broker ${response.data.vendor_name} verified.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async createIndent() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/brokerage/indents', {
                indent_number: this.indentNumber,
                broker_id: this.brokerId,
                customer_name: this.customerName,
                origin_hub: this.originHub,
                destination_hub: this.destinationHub,
                vehicle_registration: this.vehicleRegistration,
                customer_rate: Number(this.customerRate),
                lorry_hire_rate: Number(this.lorryHireRate),
            });
            this.activeIndent = response.data;
            this.notifications.success(`Margin locked: Rs. ${response.data.gross_margin_amount}`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async generateLhc() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/brokerage/indents/${this.activeIndent.public_id}/lhc`, {});
            this.lhcResult = response;
            this.notifications.success(`LHC ${response.lhc_number} issued.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async postSettlement() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/brokerage/indents/${this.activeIndent.public_id}/settlements`, {
                settlement_stage: this.settlementStage,
                payment_mode: this.paymentMode,
                amount: Number(this.settlementAmount),
                utr_reference: this.utrReference,
            });
            this.activeIndent = response.indent;
            this.notifications.success(`${this.settlementStage} settlement recorded.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async approvePodUnlock() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/brokerage/indents/${this.activeIndent.public_id}/approve-pod`, {
                approved_by: this.podApproverName,
            });
            this.activeIndent = response.data;
            this.notifications.success('POD approved — balance payout unlocked.');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async bookCounterParcel() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/parcels', {
                booking_hub: this.bookingHub,
                destination_hub: this.parcelDestHub,
                consignor_name: this.consignorName,
                consignee_name: this.consigneeName,
                actual_weight_kg: Number(this.actualWeightKg),
            });
            this.activeParcel = response.data;
            this.notifications.success(`Parcel token ${response.data.token_number} booked.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async sortParcelIntoBin() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/parcels/${this.activeParcel.public_id}/sort`, {
                cross_dock_bin: this.crossDockBin,
            });
            this.activeParcel = response.data;
            this.notifications.success(`Sorted into bin ${response.data.cross_dock_bin}.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async interlineParcel() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/parcels/interline', {
                parcel_ids: [this.activeParcel.public_id],
                trip_id: this.interlineTripId,
            });
            this.interlineManifest = response;
            this.notifications.success(`Interlined onto trip ${response.trip_number}.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
