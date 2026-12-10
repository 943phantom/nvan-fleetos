import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanFleetHubComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked activeTab = 'fleet';
    @tracked isBusy = false;

    // 3.1 Fleet Vehicle Registry & Compliance
    @tracked registrationNumber = '';
    @tracked vehicleClass = '32FT_MXL';
    @tracked pucValidUntil = '2026-12-30';
    @tracked insuranceValidUntil = '2027-06-30';
    @tracked createdVehicle = null;
    @tracked complianceSummary = null;

    // 3.2 Driver Roster & Vernacular Dispatch
    @tracked driverName = '';
    @tracked driverPhone = '';
    @tracked driverLicense = '';
    @tracked preferredLanguage = 'gu';
    @tracked createdDriver = null;
    @tracked dispatchTripId = '';
    @tracked dispatchPreview = null;

    // 3.3 Telematics & Geofencing
    @tracked geofences = [];
    @tracked telemetryVehicleId = '';
    @tracked telemetryLat = '22.9868';
    @tracked telemetryLng = '72.3792';
    @tracked telemetrySpeed = '40';
    @tracked lastPingResult = null;

    // 3.4 Trip Financials & Diesel Audit
    @tracked tripNumber = '';
    @tracked tripVehicleId = '';
    @tracked tripDriverId = '';
    @tracked originHub = 'Sanand GIDC-II';
    @tracked destinationHub = 'Bhiwandi Park';
    @tracked plannedDistanceKm = '535';
    @tracked activeTrip = null;
    @tracked ledgerEntryType = 'DIESEL_CARD';
    @tracked ledgerAmount = '12600';
    @tracked ledgerLitres = '140';

    @action selectTab(tab) {
        this.activeTab = tab;
    }

    @action updateField(field, event) {
        this[field] = event.target.value;
    }

    @action async registerVehicle() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/fleet/vehicles', {
                registration_number: this.registrationNumber,
                vehicle_class: this.vehicleClass,
                puc_valid_until: this.pucValidUntil,
                insurance_valid_until: this.insuranceValidUntil,
            });
            this.createdVehicle = response.data;
            this.telemetryVehicleId = response.data.public_id;
            this.tripVehicleId = response.data.public_id;
            this.notifications.success(`Vehicle ${response.data.registration_number} registered.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async runComplianceAudit() {
        this.isBusy = true;
        try {
            this.complianceSummary = await this.fetch.get('nvan/fleet/compliance/alerts');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async registerDriver() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/fleet/drivers', {
                full_name: this.driverName,
                phone: this.driverPhone,
                license_number: this.driverLicense,
                preferred_language: this.preferredLanguage,
            });
            this.createdDriver = response.data;
            this.tripDriverId = response.data.public_id;
            this.notifications.success(`Driver ${response.data.full_name} onboarded.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async sendVernacularDispatch() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/fleet/drivers/${this.createdDriver.public_id}/dispatch-message`, {
                trip_id: this.dispatchTripId,
                language: this.preferredLanguage,
            });
            this.dispatchPreview = response;
            this.notifications.success(`Dispatch alert ready (${response.language.toUpperCase()}).`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async loadGeofences() {
        this.isBusy = true;
        try {
            const response = await this.fetch.get('nvan/fleet/geofences');
            this.geofences = response.data || [];
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async submitTelemetryPing() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/fleet/telemetry/ping', {
                vehicle_id: this.telemetryVehicleId,
                lat: Number(this.telemetryLat),
                lng: Number(this.telemetryLng),
                speed_kmh: Number(this.telemetrySpeed),
            });
            this.lastPingResult = response;
            this.notifications.success(`GPS ping recorded (${response.geofence_event}).`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async createFleetTrip() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post('nvan/fleet/trips', {
                trip_number: this.tripNumber,
                vehicle_id: this.tripVehicleId,
                driver_id: this.tripDriverId,
                origin_hub: this.originHub,
                destination_hub: this.destinationHub,
                planned_distance_km: Number(this.plannedDistanceKm),
            });
            this.activeTrip = response.data;
            this.dispatchTripId = response.data.public_id;
            this.notifications.success(`Trip ${response.data.trip_number} dispatched.`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async recordLedgerEntry() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/fleet/trips/${this.activeTrip.public_id}/ledger`, {
                entry_type: this.ledgerEntryType,
                amount: Number(this.ledgerAmount),
                litres: Number(this.ledgerLitres),
            });
            this.activeTrip = response.trip;
            this.notifications.success('Ledger entry posted.');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    vehicleColumns = [
        { key: 'public_id', label: 'Vehicle ID' },
        { key: 'registration_number', label: 'Reg #' },
        { key: 'vehicle_class', label: 'Class' },
        { key: 'puc_valid_until', label: 'PUC' },
        { key: 'insurance_valid_until', label: 'Insurance' },
    ];

    driverColumns = [
        { key: 'public_id', label: 'Driver ID' },
        { key: 'full_name', label: 'Name' },
        { key: 'phone', label: 'Phone' },
        { key: 'license_number', label: 'License #' },
        { key: 'preferred_language', label: 'Lang' },
    ];

    tripColumns = [
        { key: 'public_id', label: 'Trip ID' },
        { key: 'trip_number', label: 'Trip #' },
        { key: 'origin_hub', label: 'Origin' },
        { key: 'destination_hub', label: 'Destination' },
        { key: 'status', label: 'Status' },
    ];

    @action selectVehicle(row) {
        this.createdVehicle = row;
        this.telemetryVehicleId = row.public_id;
        this.tripVehicleId = row.public_id;
    }

    @action selectDriver(row) {
        this.createdDriver = row;
        this.tripDriverId = row.public_id;
    }

    @action selectTrip(row) {
        this.activeTrip = row;
        this.dispatchTripId = row.public_id;
    }

    @action async auditAndSettleTrip() {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/fleet/trips/${this.activeTrip.public_id}/audit-settle`, {
                mark_completed: true,
            });
            this.activeTrip = response.data;
            this.notifications.success(`Diesel Audit: ${response.data.mileage_audit_status}`);
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
