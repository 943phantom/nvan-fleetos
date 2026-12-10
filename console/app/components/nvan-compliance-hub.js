import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanComplianceHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked activeTab = 'hsn';
    @tracked isBusy = false;

    // 2.4 & 2.5 HSN Smart Matcher + Dynamic Checklist Gate
    @tracked hsnQuery = '';
    @tracked hsnMatches = [];
    @tracked selectedHsn = null;
    @tracked activeChecklist = null;
    @tracked checklistResponses;
    @tracked supervisorName = '';

    // 2.2 & 2.3 e-Way Bill Ingestion + Expiry Guard
    @tracked ewbRawPayload = '';
    @tracked parsedEwayBill = null;
    @tracked ewbAlertsSummary = null;
    @tracked extensionReason = 'BREAKDOWN';
    @tracked remainingDistanceKm = '150';

    // 2.1 Lorry Receipt & GST/RCM Calculator
    @tracked lrNumber = '';
    @tracked lrDate = '2026-12-02';
    @tracked consignorName = '';
    @tracked consignorGstin = '';
    @tracked consigneeName = '';
    @tracked consigneeGstin = '';
    @tracked vehicleRegistration = '';
    @tracked taxableValue = '50000';
    @tracked isRcm = true;
    @tracked createdLr = null;

    @action selectTab(tab) {
        this.activeTab = tab;
    }

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action toggleRcm(event) {
        this.isRcm = event.target.checked;
    }

    @action async searchHsn() {
        this.isBusy = true;
        try {
            const response = await this.fetch.get('nvan/hsn/search', { q: this.hsnQuery, limit: 6 });
            this.hsnMatches = response.results || [];
            if (this.hsnMatches.length > 0) {
                this.selectedHsn = this.hsnMatches[0];
            }
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async generateChecklistForHsn(hsnCode) {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/checklists/generate', {
                hsn_code: hsnCode,
            });
            this.activeChecklist = response.data;
            const initial = {};
            for (const item of response.data.items) {
                initial[item.key] = Boolean(item.passed);
            }
            this.checklistResponses = initial;
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action toggleChecklistItem(itemKey, event) {
        this.checklistResponses = {
            ...this.checklistResponses,
            [itemKey]: event.target.checked,
        };
    }

    @action async authorizeGateOut() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/checklists/${this.activeChecklist.public_id}/verify`, {
                responses: this.checklistResponses,
                supervisor_name: this.supervisorName,
                authorize_gate_out: true,
            });
            this.activeChecklist = response.data;
            this.notifications.success('Gate-out authorized for shipment.');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async parseEwayBill() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/eway-bills/parse', {
                payload: this.ewbRawPayload,
            });
            this.parsedEwayBill = response;
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async loadEwayBillAlerts() {
        this.isBusy = true;
        try {
            this.ewbAlertsSummary = await this.fetch.get('nvan/eway-bills/alerts');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async extendAlertBill(ewbPublicId) {
        this.isBusy = true;
        try {
            await this.fetch.post(`nvan/eway-bills/${ewbPublicId}/extend`, {
                reason: this.extensionReason,
                remaining_distance_km: Number(this.remainingDistanceKm),
            });
            this.notifications.success('e-Way Bill extension generated.');
            await this.loadEwayBillAlerts();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    lrColumns = [
        { key: 'lr_number', label: 'LR #' },
        { key: 'lr_date', label: 'Date' },
        { key: 'consignor_name', label: 'Consignor' },
        { key: 'consignee_name', label: 'Consignee' },
        { key: 'vehicle_registration', label: 'Vehicle' },
        { key: 'total_freight_amount', label: 'Freight (INR)' },
        { key: 'status', label: 'Status' },
    ];

    ewbColumns = [
        { key: 'ewb_number', label: 'EWB #' },
        { key: 'vehicle_number', label: 'Vehicle' },
        { key: 'hsn_code', label: 'HSN' },
        { key: 'valid_until', label: 'Valid Until' },
        { key: 'status', label: 'Status' },
    ];

    @action selectLr(row) {
        this.createdLr = {
            data: row,
            tax_breakdown: {
                total_freight_amount: row.total_freight_amount,
                igst_amount: row.igst_amount,
                cgst_amount: row.cgst_amount,
                sgst_amount: row.sgst_amount,
            },
        };
    }

    @action async createLorryReceipt() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/lorry-receipts', {
                lr_number: this.lrNumber,
                lr_date: this.lrDate,
                consignor_name: this.consignorName,
                consignor_gstin: this.consignorGstin,
                consignee_name: this.consigneeName,
                consignee_gstin: this.consigneeGstin,
                vehicle_registration: this.vehicleRegistration,
                taxable_value: Number(this.taxableValue),
                is_rcm: this.isRcm,
                hsn_code: this.selectedHsn ? this.selectedHsn.hsn_code : '9965',
            });
            this.createdLr = response;
            this.notifications.success('Lorry Receipt issued with GST/RCM breakdown.');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
