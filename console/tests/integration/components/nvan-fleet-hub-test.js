import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-fleet-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it handles vehicle registration, compliance audit, driver WhatsApp dispatch, geofence telematics, and trip diesel audit', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/fleet/compliance/alerts') {
                    return Promise.resolve({
                        total_vehicles: 1,
                        expired: 0,
                        critical_7d: 1,
                        compliant: 0,
                    });
                }
                if (path === 'nvan/fleet/geofences') {
                    return Promise.resolve({
                        data: [{ code: 'SANAND_GIDC', name: 'Sanand GIDC-II', speed_limit_kmh: 45 }],
                    });
                }
                return Promise.resolve({});
            }
            post(path, body) {
                if (path === 'nvan/fleet/vehicles') {
                    return Promise.resolve({
                        data: {
                            public_id: 'veh_101',
                            registration_number: body.registration_number,
                            vehicle_class: body.vehicle_class,
                            expected_mileage_kmpl: 4.0,
                        },
                    });
                }
                if (path === 'nvan/fleet/drivers') {
                    return Promise.resolve({
                        data: {
                            public_id: 'drv_201',
                            full_name: body.full_name,
                            safety_score: 100,
                        },
                    });
                }
                if (path === 'nvan/fleet/drivers/drv_201/dispatch-message') {
                    return Promise.resolve({
                        language: body.language,
                        message: 'NVAN Dispatch: TRP-1',
                        whatsapp_deep_link: 'https://wa.me/919825012345?text=NVAN',
                    });
                }
                if (path === 'nvan/fleet/telemetry/ping') {
                    return Promise.resolve({
                        geofence_event: 'ENTERED',
                        event_zone_code: 'SANAND_GIDC',
                        overspeed_flag: body.speed_kmh > 45,
                    });
                }
                if (path === 'nvan/fleet/trips') {
                    return Promise.resolve({
                        data: {
                            public_id: 'trp_301',
                            trip_number: body.trip_number,
                            mileage_audit_status: 'PENDING',
                            driver_settlement_balance: 0,
                        },
                    });
                }
                if (path === 'nvan/fleet/trips/trp_301/ledger') {
                    return Promise.resolve({
                        entry: { public_id: 'ldg_401' },
                        trip: {
                            public_id: 'trp_301',
                            trip_number: 'TRP-NH48-01',
                            mileage_audit_status: 'PENDING',
                            driver_settlement_balance: 0,
                        },
                    });
                }
                if (path === 'nvan/fleet/trips/trp_301/audit-settle') {
                    return Promise.resolve({
                        data: {
                            public_id: 'trp_301',
                            trip_number: 'TRP-NH48-01',
                            mileage_audit_status: 'NORMAL',
                            driver_settlement_balance: 1200,
                        },
                    });
                }
                return Promise.resolve({});
            }
        }
        class NotificationsStub extends Service {
            success(msg) {
                successes.push(msg);
            }
            serverError() {}
        }

        this.owner.register('service:fetch', FetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        await render(hbs`<NvanFleetHub />`);

        // Tab 1: Fleet & Compliance
        await fillIn('[data-test-vehicle-reg]', 'GJ01NV4801');
        await click('[data-test-register-vehicle-btn]');
        assert.dom('[data-test-created-vehicle]').includesText('GJ01NV4801');

        await click('[data-test-fleet-audit-btn]');
        assert.dom('[data-test-compliance-summary]').includesText('Total Trucks: 1');

        // Tab 4: Trips & Diesel Audit (dispatch trip first so dispatchTripId populates)
        await click('[data-test-fleet-tab="trips"]');
        await fillIn('[data-test-trip-number]', 'TRP-NH48-01');
        await click('[data-test-create-trip-btn]');
        assert.dom('[data-test-trip-summary]').includesText('TRP-NH48-01');

        await click('[data-test-add-ledger-btn]');
        await click('[data-test-audit-trip-btn]');
        assert.dom('[data-test-trip-summary]').includesText('NORMAL');

        // Tab 2: Drivers & WhatsApp Dispatch
        await click('[data-test-fleet-tab="drivers"]');
        await fillIn('[data-test-driver-name]', 'Rameshbhai Patel');
        await fillIn('[data-test-driver-phone]', '9825012345');
        await fillIn('[data-test-driver-dl]', 'GJ0120180012345');
        await click('[data-test-register-driver-btn]');
        assert.dom('[data-test-created-driver]').includesText('Rameshbhai Patel');

        await click('[data-test-send-dispatch-btn]');
        assert.dom('[data-test-dispatch-preview]').includesText('NVAN Dispatch: TRP-1');

        // Tab 3: Telematics & Geofences (test both overspeed=false and overspeed=true)
        await click('[data-test-fleet-tab="telematics"]');
        await click('[data-test-load-geofences-btn]');
        assert.dom('[data-test-geofence-list]').includesText('SANAND_GIDC');

        await click('[data-test-send-ping-btn]');
        assert.dom('[data-test-ping-result]').includesText('Overspeed: NO');

        await fillIn('[data-test-ping-speed]', '65');
        await click('[data-test-send-ping-btn]');
        assert.dom('[data-test-ping-result]').includesText('Overspeed: YES');

        assert.strictEqual(successes.length, 8);
    });

    test('it handles empty geofence response fallback and server errors across all actions', async function (assert) {
        const errors = [];
        let emptyGeofencePhase = true;

        class ErrorFetchStub extends Service {
            get() {
                if (emptyGeofencePhase) {
                    emptyGeofencePhase = false;
                    return Promise.resolve({});
                }
                return Promise.reject(new Error('network failure'));
            }
            post(path) {
                if (path === 'nvan/fleet/drivers') {
                    return Promise.resolve({ data: { public_id: 'drv_err', full_name: 'Test', safety_score: 100 } });
                }
                if (path === 'nvan/fleet/trips') {
                    return Promise.resolve({ data: { public_id: 'trp_err', trip_number: 'T-ERR', mileage_audit_status: 'PENDING', driver_settlement_balance: 0 } });
                }
                return Promise.reject(new Error('server error'));
            }
        }
        class NotificationsStub extends Service {
            success() {}
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', ErrorFetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        await render(hbs`<NvanFleetHub />`);

        // Empty geofences fallback (`response.data || []`), then loadGeofences error
        await click('[data-test-fleet-tab="telematics"]');
        await click('[data-test-load-geofences-btn]');
        assert.dom('[data-test-geofence-list]').doesNotExist();
        await click('[data-test-load-geofences-btn]');
        await click('[data-test-send-ping-btn]');

        // Fleet errors
        await click('[data-test-fleet-tab="fleet"]');
        await click('[data-test-register-vehicle-btn]');
        await click('[data-test-fleet-audit-btn]');

        // Driver dispatch error (after successful register so dispatch button renders)
        await click('[data-test-fleet-tab="drivers"]');
        await click('[data-test-register-driver-btn]');
        await click('[data-test-send-dispatch-btn]');

        // Trip ledger & audit errors, plus createFleetTrip error path after force-failing
        await click('[data-test-fleet-tab="trips"]');
        await click('[data-test-create-trip-btn]');
        await click('[data-test-add-ledger-btn]');
        await click('[data-test-audit-trip-btn]');

        // Override post to fail on createFleetTrip too
        this.owner.lookup('service:fetch').post = () => Promise.reject(new Error('trip create failed'));
        await click('[data-test-create-trip-btn]');

        await click('[data-test-fleet-tab="drivers"]');
        await click('[data-test-register-driver-btn]');

        assert.strictEqual(errors.length, 9);
    });

    test('it loads and selects saved vehicles, drivers, and trips', async function (assert) {
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/fleet/vehicles') {
                    return Promise.resolve({ data: [{ public_id: 'veh_s1', registration_number: 'GJ01SAVED1' }] });
                }
                if (path === 'nvan/fleet/drivers') {
                    return Promise.resolve({ data: [{ public_id: 'drv_s1', full_name: 'Saved Driver' }] });
                }
                if (path === 'nvan/fleet/trips') {
                    return Promise.resolve({ data: [{ public_id: 'trp_s1', trip_number: 'TRP-SAVED-1', mileage_audit_status: 'NORMAL', driver_settlement_balance: 500 }] });
                }
                return Promise.resolve({ data: [] });
            }
        }
        this.owner.register('service:fetch', FetchStub);

        await render(hbs`<NvanFleetHub />`);
        const toggles = document.querySelectorAll('[data-test-records-toggle-btn]');
        await click(toggles[0]);
        await click(toggles[1]);
        await click(toggles[2]);
        const selects = document.querySelectorAll('[data-test-records-select-btn]');
        await click(selects[0]);
        await click(selects[1]);
        await click(selects[2]);
        assert.dom('[data-test-created-vehicle]').includesText('GJ01SAVED1');
    });
});
