import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';

export default class NvanDriverDeviceControlsComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked drivers = [];
    @tracked partnerTokens = [];
    @tracked externalGpsFeeds = [];
    @tracked isBusy = false;
    @tracked pinInputs = {};
    @tracked loginLinksByDriver = {};

    // Partner Tracking Token creator (no manual curl needed)
    @tracked tokenLabel = '';
    @tracked partnerName = '';
    @tracked tokenScope = 'VEHICLE';
    @tracked tokenVehicleId = '';
    @tracked tokenExpiresAt = '';
    @tracked latestCreatedToken = null;
    @tracked revealedTokenUuids = {};

    // Inbound External GPS API Feed creator (Vendor / FleetOS Partner -> FleetOS)
    @tracked feedLabel = '';
    @tracked feedTargetId = '';
    @tracked feedEndpointUrl = '';
    @tracked feedAuthType = 'BEARER';
    @tracked feedAuthParamName = '';
    @tracked feedApiKey = '';
    @tracked feedFormatType = 'GENERIC_JSON';
    @tracked feedLatPath = 'latitude';
    @tracked feedLngPath = 'longitude';
    @tracked feedSpeedPath = 'speed';
    @tracked feedHeadingPath = 'heading';
    @tracked feedMatchVehicleId = '';
    @tracked feedPollInterval = '2';

    get isGenericFeedFormat() {
        return this.feedFormatType === 'GENERIC_JSON';
    }

    get mapDevices() {
        const pins = [];
        for (const driver of this.drivers) {
            for (const dev of driver.devices || []) {
                if (dev.is_active && dev.latitude !== null && dev.latitude !== undefined && dev.longitude !== null && dev.longitude !== undefined) {
                    pins.push({
                        driver_uuid: driver.driver_uuid,
                        driver_name: driver.name,
                        device_uid: dev.device_uid,
                        device_label: dev.device_label,
                        map_label: dev.map_label || `${driver.name} — ${dev.device_label}`,
                        latitude: dev.latitude,
                        longitude: dev.longitude,
                        platform: dev.platform || 'unknown',
                    });
                }
            }
        }
        for (const feed of this.externalGpsFeeds) {
            if (feed.is_active && feed.last_lat !== null && feed.last_lat !== undefined && feed.last_lng !== null && feed.last_lng !== undefined) {
                pins.push({
                    driver_uuid: feed.target_id,
                    driver_name: feed.label,
                    device_uid: `ext_${feed.uuid}`,
                    device_label: 'External GPS',
                    map_label: feed.label,
                    latitude: feed.last_lat,
                    longitude: feed.last_lng,
                    platform: 'external-gps',
                });
            }
        }
        return pins;
    }

    @action async loadControls() {
        this.isBusy = true;
        try {
            const response = await this.fetch.get('nvan/fleet/driver-controls');
            this.drivers = Array.isArray(response?.data) ? response.data : [];
            const tokensRes = await this.fetch.get('nvan/partner-tokens');
            this.partnerTokens = Array.isArray(tokensRes?.tokens) ? tokensRes.tokens : [];
            const feedsRes = await this.fetch.get('nvan/external-gps-feeds');
            this.externalGpsFeeds = Array.isArray(feedsRes?.feeds) ? feedsRes.feeds : [];
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action updateTokenField(field, event) {
        this[field] = event.target.value;
    }

    @action prefillShareForDriver(driver) {
        this.tokenVehicleId = driver.driver_uuid;
        this.tokenLabel = `${driver.name} Live GPS`;
        this.tokenScope = 'VEHICLE';
    }

    @action async generateLoginLink(driver) {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/drivers/${driver.driver_uuid}/login-link`, {});
            if (response?.data) {
                this.loginLinksByDriver = {
                    ...this.loginLinksByDriver,
                    [driver.driver_uuid]: response.data,
                };
                this.notifications.success(`One-time WhatsApp login link ready for ${driver.name}.`);
            }
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async createPartnerToken() {
        const targetId = this.tokenVehicleId.trim();
        const label = this.tokenLabel.trim();
        if (!targetId || !label) {
            this.notifications.warning('Enter both a label and a driver/vehicle ID.');
            return;
        }

        this.isBusy = true;
        try {
            const payload = {
                label,
                partner_name: this.partnerName.trim() || null,
                scope_type: this.tokenScope,
                vehicle_ids: targetId
                    .split(',')
                    .map((s) => s.trim())
                    .filter(Boolean),
            };
            if (this.tokenExpiresAt.trim()) {
                payload.expires_at = this.tokenExpiresAt.trim();
            }
            const response = await this.fetch.post('nvan/partner-tokens', payload);
            this.latestCreatedToken = response;
            this.notifications.success('Partner tracking token created.');
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async revokePartnerToken(uuid) {
        this.isBusy = true;
        try {
            await this.fetch.post(`nvan/partner-tokens/${uuid}/revoke`, {});
            this.notifications.success('Tracking token revoked.');
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action toggleRevealPartnerToken(uuid) {
        this.revealedTokenUuids = {
            ...this.revealedTokenUuids,
            [uuid]: !this.revealedTokenUuids[uuid],
        };
    }

    @action async deletePartnerToken(uuid) {
        this.isBusy = true;
        try {
            await this.fetch.delete(`nvan/partner-tokens/${uuid}`);
            this.notifications.success('Tracking token deleted.');
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async createExternalGpsFeed() {
        const label = this.feedLabel.trim();
        const targetId = this.feedTargetId.trim();
        const endpointUrl = this.feedEndpointUrl.trim();
        if (!label || !targetId || !endpointUrl) {
            this.notifications.warning('Enter label, target driver/vehicle ID, and endpoint URL.');
            return;
        }

        this.isBusy = true;
        try {
            await this.fetch.post('nvan/external-gps-feeds', {
                label,
                target_id: targetId,
                endpoint_url: endpointUrl,
                auth_type: this.feedAuthType,
                auth_param_name: this.feedAuthParamName.trim() || null,
                api_key: this.feedApiKey.trim() || null,
                format_type: this.feedFormatType,
                lat_path: this.feedLatPath.trim() || 'latitude',
                lng_path: this.feedLngPath.trim() || 'longitude',
                speed_path: this.feedSpeedPath.trim(),
                heading_path: this.feedHeadingPath.trim(),
                match_vehicle_id: this.feedMatchVehicleId.trim() || null,
                poll_interval_minutes: Number(this.feedPollInterval) || 2,
            });
            this.notifications.success('External GPS feed added.');
            this.feedApiKey = '';
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async syncExternalGpsFeed(uuid) {
        this.isBusy = true;
        try {
            await this.fetch.post(`nvan/external-gps-feeds/${uuid}/sync`, {});
            this.notifications.success('External GPS location synced.');
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
            await this.loadControls();
        }
    }

    @action async toggleExternalGpsFeed(feed) {
        this.isBusy = true;
        try {
            await this.fetch.post(`nvan/external-gps-feeds/${feed.uuid}/toggle`, {
                is_active: !feed.is_active,
            });
            this.notifications.success(`Feed ${feed.is_active ? 'paused' : 'enabled'}.`);
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async deleteExternalGpsFeed(uuid) {
        this.isBusy = true;
        try {
            await this.fetch.delete(`nvan/external-gps-feeds/${uuid}`);
            this.notifications.success('External GPS feed deleted.');
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async copyText(text, label) {
        try {
            if (navigator?.clipboard?.writeText) {
                await navigator.clipboard.writeText(text);
                this.notifications.success(`${label} copied.`);
            }
        } catch {
            this.notifications.warning(`Unable to copy ${label}. Please copy manually.`);
        }
    }

    @action updatePinInput(driverUuid, event) {
        this.pinInputs = { ...this.pinInputs, [driverUuid]: event.target.value };
    }

    @action async resetPin(driverUuid) {
        const pin = (this.pinInputs[driverUuid] || '').trim();
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/fleet/driver-controls/${driverUuid}/reset-pin`, { pin });
            const code = response?.data?.location_off_code;
            this.notifications.success(code ? `Location-Off Code updated to ${code} for ${driverUuid}.` : `Location-Off Code updated for ${driverUuid}.`);
            this.pinInputs = { ...this.pinInputs, [driverUuid]: '' };
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async generateCode(driverUuid) {
        this.isBusy = true;
        try {
            const response = await this.fetch.post(`nvan/fleet/driver-controls/${driverUuid}/reset-pin`, {});
            const code = response?.data?.location_off_code;
            this.notifications.success(code ? `New Location-Off Code generated: ${code}` : `New Location-Off Code generated for ${driverUuid}.`);
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async setLocationSharing(driver, nextEnabled) {
        this.isBusy = true;
        try {
            await this.fetch.post(`nvan/fleet/driver-controls/${driver.driver_uuid}/location-sharing`, {
                enabled: nextEnabled,
            });
            this.notifications.success(`Location sharing ${nextEnabled ? 'enabled' : 'disabled'} for ${driver.name}.`);
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async setDeviceLocationSharing(driverUuid, deviceUid, deviceLabel, nextEnabled) {
        this.isBusy = true;
        try {
            await this.fetch.post(`nvan/fleet/driver-controls/${driverUuid}/device-location-sharing`, {
                device_uid: deviceUid,
                enabled: nextEnabled,
            });
            this.notifications.success(`Location sharing ${nextEnabled ? 'enabled' : 'disabled'} for ${deviceLabel}.`);
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async logoutDevice(driverUuid, deviceUid, deviceLabel) {
        this.isBusy = true;
        try {
            await this.fetch.post(`nvan/fleet/driver-controls/${driverUuid}/logout-device`, {
                device_uid: deviceUid,
            });
            this.notifications.success(`Logged out ${deviceLabel} for ${driverUuid}.`);
            await this.loadControls();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }
}
