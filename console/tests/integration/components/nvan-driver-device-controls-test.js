import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-driver-device-controls', function (hooks) {
    setupRenderingTest(hooks);

    test('it loads driver devices, renders Device 1/Device 2 map pins, resets PIN, toggles location, and logs out a device', async function (assert) {
        let mode = 'normal';
        const posts = [];
        const successes = [];
        const errors = [];

        class FetchStub extends Service {
            get() {
                if (mode === 'error') {
                    return Promise.reject(new Error('load failed'));
                }
                if (mode === 'empty') {
                    return Promise.resolve({ data: null });
                }
                return Promise.resolve({
                    data: [
                        {
                            driver_uuid: 'drv_1',
                            name: 'Ramesh Patel',
                            location_sharing_enabled: true,
                            pin_configured: true,
                            devices: [
                                {
                                    device_uid: 'dev_1',
                                    device_label: 'Device 1',
                                    map_label: 'Ramesh Patel — Device 1',
                                    device_name: 'Pixel 8',
                                    platform: 'android',
                                    latitude: 23.0225,
                                    longitude: 72.5714,
                                    is_active: true,
                                },
                                {
                                    device_uid: 'dev_2',
                                    device_label: 'Device 2',
                                    device_name: '',
                                    platform: '',
                                    latitude: null,
                                    longitude: null,
                                    is_active: false,
                                },
                                {
                                    device_uid: 'dev_3',
                                    device_label: 'Device 3',
                                    map_label: null,
                                    device_name: 'Web',
                                    platform: '',
                                    latitude: 22.3,
                                    longitude: 73.1,
                                    is_active: true,
                                },
                            ],
                        },
                        {
                            driver_uuid: 'drv_2',
                            name: 'Suresh',
                            location_sharing_enabled: false,
                            pin_configured: false,
                            devices: null,
                        },
                    ],
                });
            }
            post(url, body) {
                posts.push({ url, body });
                if (mode === 'post-error') {
                    return Promise.reject(new Error('post failed'));
                }
                return Promise.resolve({ data: {} });
            }
        }
        class NotificationsStub extends Service {
            success(msg) {
                successes.push(msg);
            }
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', FetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        await render(hbs`<NvanDriverDeviceControls />`);
        assert.dom('[data-test-no-driver-controls]').exists();

        await click('[data-test-load-device-controls-btn]');
        assert.dom('[data-test-map-pin="dev_1"]').includesText('Ramesh Patel — Device 1');
        assert.dom('[data-test-driver-control-card="drv_1"]').includesText('ENABLED');

        await fillIn('[data-test-pin-input="drv_1"]', '4821');
        await click('[data-test-reset-pin-btn="drv_1"]');
        await click('[data-test-toggle-location-btn="drv_1"]');
        await click('[data-test-toggle-location-btn="drv_2"]');
        await click('[data-test-logout-device-btn="dev_1"]');

        assert.strictEqual(posts.length, 4);
        assert.strictEqual(successes.length, 4);

        // Cover error paths
        mode = 'post-error';
        await click('[data-test-reset-pin-btn="drv_1"]');
        await click('[data-test-toggle-location-btn="drv_1"]');
        await click('[data-test-logout-device-btn="dev_1"]');

        mode = 'error';
        await click('[data-test-load-device-controls-btn]');
        assert.strictEqual(errors.length, 4);

        mode = 'empty';
        await click('[data-test-load-device-controls-btn]');
        assert.dom('[data-test-no-driver-controls]').exists();
    });
});
