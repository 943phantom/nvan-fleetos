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
            get(url) {
                if (mode === 'error') {
                    return Promise.reject(new Error('load failed'));
                }
                if (url === 'nvan/external-gps-feeds') {
                    if (mode === 'empty') {
                        return Promise.resolve({ feeds: null });
                    }
                    return Promise.resolve({
                        feeds: [
                            {
                                uuid: 'feed_1',
                                label: 'Vendor A Truck',
                                target_id: 'veh_1',
                                format_type: 'GENERIC_JSON',
                                poll_interval_minutes: 2,
                                is_active: true,
                                last_lat: 23.0225,
                                last_lng: 72.5714,
                                last_error: null,
                            },
                            {
                                uuid: 'feed_2',
                                label: 'FleetOS Partner Feed',
                                target_id: 'drv_1',
                                format_type: 'FLEETOS_PARTNER',
                                poll_interval_minutes: 5,
                                is_active: false,
                                last_lat: null,
                                last_lng: null,
                                last_error: 'HTTP 500',
                            },
                        ],
                    });
                }
                if (url === 'nvan/drivers/drv_1/login-link') {
                    return Promise.resolve({
                        status: 'ok',
                        data: {
                            web_url: 'https://api-fleetos.9er.me/driver-join/nvl_onetime123',
                            whatsapp_url: 'https://wa.me/918058569448?text=Hi',
                        },
                    });
                }
                if (url === 'nvan/partner-tokens') {
                    if (mode === 'empty') {
                        return Promise.resolve({ tokens: null });
                    }
                    return Promise.resolve({
                        tokens: [
                            {
                                uuid: 'tok_1',
                                label: 'Customer A - Truck 1',
                                token_prefix: 'nvt_abc12345',
                                secret_token: 'nvt_abc12345_full_secret',
                                endpoints: {
                                    vehicles: 'https://api-fleetos.9er.me/v1/partner-track/vehicles',
                                    embed: 'https://api-fleetos.9er.me/v1/partner-track/embed?token=nvt_abc12345_full_secret',
                                },
                                scope_type: 'VEHICLE',
                                is_active: true,
                            },
                            {
                                uuid: 'tok_2',
                                label: 'Old Token',
                                token_prefix: 'nvt_old99999',
                                secret_token: null,
                                endpoints: null,
                                scope_type: 'CONSIGNER',
                                is_active: false,
                            },
                        ],
                    });
                }
                if (mode === 'empty') {
                    return Promise.resolve({ data: null });
                }
                return Promise.resolve({
                    data: [
                        {
                            driver_uuid: 'drv_1',
                            name: 'Ramesh Patel',
                            phone: '+918058569448',
                            login_code: '449911',
                            location_sharing_enabled: true,
                            pin_configured: true,
                            location_off_code: '654321',
                            devices: [
                                {
                                    device_uid: 'dev_1',
                                    device_label: 'Device 1',
                                    map_label: 'Ramesh Patel — Device 1',
                                    device_name: 'Pixel 8',
                                    platform: 'android',
                                    latitude: 23.0225,
                                    longitude: 72.5714,
                                    location_sharing_enabled: true,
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
                                    location_sharing_enabled: false,
                                    is_active: true,
                                },
                            ],
                        },
                        {
                            driver_uuid: 'drv_2',
                            name: 'Suresh',
                            location_sharing_enabled: false,
                            pin_configured: true,
                            location_off_code: '112233',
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
                if (url === 'nvan/drivers/drv_1/login-link') {
                    return Promise.resolve({
                        status: 'ok',
                        data: {
                            web_url: 'https://api-fleetos.9er.me/driver-join/nvl_onetime123',
                            whatsapp_url: 'https://wa.me/918058569448?text=Hi',
                        },
                    });
                }
                if (url === 'nvan/partner-tokens') {
                    return Promise.resolve({
                        token: 'nvt_secret_token_value',
                        endpoints: {
                            vehicles: 'https://fleetos.9er.me/v1/partner-track/vehicles',
                            embed: 'https://fleetos.9er.me/v1/partner-track/embed?token=nvt_secret_token_value',
                        },
                    });
                }
                if (mode === 'post-no-code') {
                    if (url.endsWith('/login-link')) {
                        return Promise.resolve({});
                    }
                    return Promise.resolve({ data: {} });
                }
                return Promise.resolve({ data: { location_off_code: '482190' } });
            }
            delete(url) {
                posts.push({ url, method: 'DELETE' });
                if (mode === 'post-error') {
                    return Promise.reject(new Error('delete failed'));
                }
                return Promise.resolve({ deleted: true });
            }
        }
        class NotificationsStub extends Service {
            success(msg) {
                successes.push(msg);
            }
            warning(msg) {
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
        assert.dom('[data-test-map-pin="ext_feed_1"]').includesText('Vendor A Truck');
        assert.dom('[data-test-map-pin="ext_feed_2"]').doesNotExist();
        assert.dom('[data-test-driver-control-card="drv_1"]').includesText('ENABLED');
        assert.dom('[data-test-driver-control-card="drv_1"]').includesText('+918058569448');
        assert.dom('[data-test-login-code="drv_1"]').hasText('449911');
        assert.dom('[data-test-login-code-missing="drv_2"]').includesText('Not set');
        assert.dom('[data-test-location-off-code="drv_1"]').hasText('654321');
        assert.dom('[data-test-location-off-code="drv_2"]').hasText('112233');
        assert.dom('[data-test-partner-token-row="tok_1"]').includesText('ACTIVE');
        assert.dom('[data-test-partner-token-row="tok_2"]').includesText('REVOKED');
        assert.dom('[data-test-legacy-partner-token-hint="tok_2"]').includesText('Legacy key');

        await click('[data-test-whatsapp-login-btn="drv_1"]');
        assert.dom('[data-test-login-link-url="drv_1"]').hasText('https://api-fleetos.9er.me/driver-join/nvl_onetime123');
        assert.dom('[data-test-send-whatsapp-link="drv_1"]').hasAttribute('href', 'https://wa.me/918058569448?text=Hi');

        // Partner tracking token validation + prefill + create + copy + revoke
        await click('[data-test-create-partner-token-btn]');
        await click('[data-test-prefill-share-btn="drv_1"]');
        await fillIn('[data-test-token-partner]', 'Customer A');
        await fillIn('[data-test-token-expires]', '2026-12-31');
        await click('[data-test-create-partner-token-btn]');
        assert.dom('[data-test-created-token-value]').hasText('nvt_secret_token_value');

        // Cover optional partner_name = null and empty expires_at branches
        await fillIn('[data-test-token-partner]', '');
        await fillIn('[data-test-token-expires]', '');
        await click('[data-test-create-partner-token-btn]');

        // Cover clipboard success and failure branches deterministically
        const originalClipboard = Object.getOwnPropertyDescriptor(navigator, 'clipboard');
        try {
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: {
                    writeText: async () => undefined,
                },
            });
            await click('[data-test-copy-token-btn]');
            await click('[data-test-copy-api-btn]');

            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: {},
            });
            await click('[data-test-copy-api-btn]');

            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: {
                    writeText: async () => {
                        throw new Error('Clipboard denied');
                    },
                },
            });
            await click('[data-test-copy-embed-btn]');
        } finally {
            if (originalClipboard) {
                Object.defineProperty(navigator, 'clipboard', originalClipboard);
            } else {
                delete navigator.clipboard;
            }
        }

        await click('[data-test-reveal-partner-token-btn="tok_1"]');
        assert.dom('[data-test-revealed-token-value="tok_1"]').hasText('nvt_abc12345_full_secret');
        await click('[data-test-copy-revealed-token-btn="tok_1"]');
        await click('[data-test-reveal-partner-token-btn="tok_1"]');
        await click('[data-test-revoke-partner-token-btn="tok_1"]');
        await click('[data-test-delete-partner-token-btn="tok_2"]');

        // External GPS Feed connector: validation, GENERIC_JSON, FLEETOS_PARTNER, sync, toggle, delete
        assert.dom('[data-test-external-gps-row="feed_1"]').includesText('ACTIVE');
        assert.dom('[data-test-external-gps-row="feed_2"]').includesText('PAUSED');
        await click('[data-test-create-feed-btn]');
        await fillIn('[data-test-feed-label]', 'Vendor GPS 1');
        await fillIn('[data-test-feed-target-id]', 'veh_100');
        await fillIn('[data-test-feed-url]', 'https://vendor.example.com/gps');
        await fillIn('[data-test-feed-auth-param]', 'X-API-Key');
        await fillIn('[data-test-feed-api-key]', 'sec_123');
        await fillIn('[data-test-feed-lat-path]', 'data.lat');
        await fillIn('[data-test-feed-lng-path]', 'data.lng');
        await fillIn('[data-test-feed-poll-interval]', '3');
        await click('[data-test-create-feed-btn]');
        await fillIn('[data-test-feed-lat-path]', '');
        await fillIn('[data-test-feed-lng-path]', '');
        await fillIn('[data-test-feed-format-type]', 'FLEETOS_PARTNER');
        await fillIn('[data-test-feed-auth-param]', '');
        await fillIn('[data-test-feed-api-key]', '');
        await fillIn('[data-test-feed-match-vehicle]', 'veh_100');
        await fillIn('[data-test-feed-poll-interval]', '');
        await click('[data-test-create-feed-btn]');
        await click('[data-test-sync-feed-btn="feed_1"]');
        await click('[data-test-toggle-feed-btn="feed_1"]');
        await click('[data-test-toggle-feed-btn="feed_2"]');
        await click('[data-test-delete-feed-btn="feed_1"]');

        await fillIn('[data-test-pin-input="drv_1"]', '4821');
        await click('[data-test-reset-pin-btn="drv_1"]');
        await click('[data-test-generate-code-btn="drv_1"]');
        await click('[data-test-toggle-location-btn="drv_1"]');
        await click('[data-test-force-enable-location-btn="drv_2"]');
        await click('[data-test-enable-device-location-btn="dev_3"]');
        await click('[data-test-disable-device-location-btn="dev_1"]');
        await click('[data-test-logout-device-btn="dev_1"]');

        assert.strictEqual(posts.length, 18);

        // Cover response without location_off_code
        mode = 'post-no-code';
        await click('[data-test-reset-pin-btn="drv_1"]');
        await click('[data-test-generate-code-btn="drv_1"]');
        await click('[data-test-whatsapp-login-btn="drv_1"]');

        // Cover error paths
        mode = 'post-error';
        await click('[data-test-reset-pin-btn="drv_1"]');
        await click('[data-test-generate-code-btn="drv_1"]');
        await click('[data-test-toggle-location-btn="drv_1"]');
        await click('[data-test-disable-device-location-btn="dev_1"]');
        await click('[data-test-logout-device-btn="dev_1"]');
        await click('[data-test-create-partner-token-btn]');
        await click('[data-test-revoke-partner-token-btn="tok_1"]');
        await click('[data-test-delete-partner-token-btn="tok_2"]');
        await click('[data-test-create-feed-btn]');
        await click('[data-test-sync-feed-btn="feed_1"]');
        await click('[data-test-toggle-feed-btn="feed_1"]');
        await click('[data-test-delete-feed-btn="feed_1"]');
        await click('[data-test-whatsapp-login-btn="drv_1"]');

        mode = 'error';
        await click('[data-test-load-device-controls-btn]');
        assert.strictEqual(errors.length, 14);

        mode = 'empty';
        await click('[data-test-load-device-controls-btn]');
        assert.dom('[data-test-no-driver-controls]').exists();
        assert.dom('[data-test-no-partner-tokens]').exists();
        assert.dom('[data-test-no-external-feeds]').exists();
    });
});
