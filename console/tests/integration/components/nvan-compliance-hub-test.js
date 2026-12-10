import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-compliance-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it handles HSN matching, dynamic checklist generation, gate-out authorization, and LR with selected HSN', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/hsn/search') {
                    return Promise.resolve({
                        results: [
                            {
                                hsn_code: '7208',
                                risk_profile: 'HEAVY_STEEL',
                                gst_rate: 18,
                                description: 'Hot-rolled steel coils',
                            },
                        ],
                    });
                }
                return Promise.resolve({});
            }
            post(path, body) {
                if (path === 'nvan/checklists/generate') {
                    return Promise.resolve({
                        data: {
                            public_id: 'chk_123',
                            hsn_code: body.hsn_code,
                            risk_profile: 'HEAVY_STEEL',
                            gate_out_authorized: false,
                            items: [{ key: 'axle_weight_limit', label: 'Axle Weight Check', passed: false }],
                        },
                    });
                }
                if (path === 'nvan/checklists/chk_123/verify') {
                    return Promise.resolve({
                        data: {
                            public_id: 'chk_123',
                            hsn_code: '7208',
                            risk_profile: 'HEAVY_STEEL',
                            gate_out_authorized: true,
                            items: [{ key: 'axle_weight_limit', label: 'Axle Weight Check', passed: true }],
                        },
                    });
                }
                if (path === 'nvan/lorry-receipts') {
                    return Promise.resolve({
                        data: { lr_number: body.lr_number },
                        tax_breakdown: { total_freight_amount: 50000, igst_amount: 2500, cgst_amount: 0, sgst_amount: 0 },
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

        await render(hbs`<NvanComplianceHub />`);

        await fillIn('[data-test-hsn-input]', 'steel coil');
        await click('[data-test-hsn-search-btn]');
        assert.dom('[data-test-generate-checklist="7208"]').exists();

        await click('[data-test-generate-checklist="7208"]');
        assert.dom('[data-test-gate-badge]').hasText('GATE BLOCKED');

        await click('[data-test-checklist-item="axle_weight_limit"]');
        await fillIn('[data-test-supervisor-input]', 'Supervisor Patel');
        await click('[data-test-authorize-gate-btn]');

        assert.dom('[data-test-gate-badge]').hasText('GATE-OUT AUTHORIZED');

        // Also submit LR while selectedHsn is populated
        await click('[data-test-nvan-tab="lr"]');
        await fillIn('[data-test-lr-number]', 'LR-7208');
        await click('[data-test-lr-submit-btn]');
        assert.dom('[data-test-lr-result]').includesText('LR-7208');
        assert.strictEqual(successes.length, 2);
    });

    test('it handles empty HSN matches, e-Way Bill tab, and default HSN LR creation', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/hsn/search') {
                    return Promise.resolve({});
                }
                if (path === 'nvan/eway-bills/alerts') {
                    return Promise.resolve({
                        scanned: 1,
                        warning_4h: 0,
                        critical_2h: 1,
                        expired: 0,
                        alerts: [{ ewb_number: '341234567890', alert_level: 'CRITICAL_2H', minutes_remaining: 75 }],
                    });
                }
                return Promise.resolve({});
            }
            post(path) {
                if (path === 'nvan/eway-bills/parse') {
                    return Promise.resolve({
                        parsed: { ewb_number: '341234567890', ingest_source: 'QR', vehicle_number: 'GJ01AB1234' },
                        osrm_distance_km: 510,
                    });
                }
                if (path === 'nvan/lorry-receipts') {
                    return Promise.resolve({
                        data: { lr_number: 'LR-100' },
                        tax_breakdown: { total_freight_amount: 50000, igst_amount: 2500, cgst_amount: 0, sgst_amount: 0 },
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

        await render(hbs`<NvanComplianceHub />`);
        await click('[data-test-hsn-search-btn]');

        // Switch to e-Way Bill tab
        await click('[data-test-nvan-tab="ewb"]');
        await fillIn('[data-test-ewb-payload-input]', '341234567890|24AAACC1206D1ZM');
        await click('[data-test-ewb-parse-btn]');
        assert.dom('[data-test-ewb-parsed-card]').includesText('341234567890');

        await click('[data-test-ewb-alerts-btn]');
        assert.dom('[data-test-ewb-alerts-panel]').includesText('CRITICAL_2H');
        await click('[data-test-ewb-extend-btn="341234567890"]');

        // Switch to Lorry Receipt tab
        await click('[data-test-nvan-tab="lr"]');
        await fillIn('[data-test-lr-number]', 'LR-100');
        await fillIn('[data-test-lr-consignor]', 'Tata');
        await fillIn('[data-test-lr-consignee]', 'Mahindra');
        await click('[data-test-lr-rcm]');
        await click('[data-test-lr-submit-btn]');
        assert.dom('[data-test-lr-result]').includesText('LR-100');
        assert.strictEqual(successes.length, 2);
    });

    test('it reports search, parse, alert, and LR API errors cleanly', async function (assert) {
        const errors = [];
        class FailingFetchStub extends Service {
            get() {
                return Promise.reject(new Error('network error'));
            }
            post() {
                return Promise.reject(new Error('network error'));
            }
        }
        class NotificationsStub extends Service {
            success() {}
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', FailingFetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        await render(hbs`<NvanComplianceHub />`);
        await click('[data-test-hsn-search-btn]');

        await click('[data-test-nvan-tab="ewb"]');
        await click('[data-test-ewb-parse-btn]');
        await click('[data-test-ewb-alerts-btn]');

        await click('[data-test-nvan-tab="lr"]');
        await click('[data-test-lr-submit-btn]');

        assert.strictEqual(errors.length, 4);
    });

    test('it reports checklist generate, gate authorize, and ewb extend errors cleanly', async function (assert) {
        const errors = [];
        class PartialFetchStub extends Service {
            get() {
                return Promise.resolve({
                    results: [{ hsn_code: '5208', risk_profile: 'TEXTILES_MOISTURE', gst_rate: 5, description: 'Cotton fabric' }],
                    scanned: 1,
                    warning_4h: 1,
                    critical_2h: 0,
                    expired: 0,
                    alerts: [{ ewb_number: '111111111111', alert_level: 'WARNING_4H', minutes_remaining: 180 }],
                });
            }
            post(path) {
                if (path === 'nvan/checklists/generate') {
                    return Promise.resolve({
                        data: {
                            public_id: 'chk_err',
                            hsn_code: '5208',
                            risk_profile: 'TEXTILES_MOISTURE',
                            gate_out_authorized: false,
                            items: [{ key: 'triple_tarpaulin', label: 'Tarpaulin', passed: false }],
                        },
                    });
                }
                return Promise.reject(new Error('post failed'));
            }
        }
        class NotificationsStub extends Service {
            success() {}
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', PartialFetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        await render(hbs`<NvanComplianceHub />`);
        await click('[data-test-hsn-search-btn]');
        await click('[data-test-generate-checklist="5208"]');
        await click('[data-test-authorize-gate-btn]');

        await click('[data-test-nvan-tab="ewb"]');
        await click('[data-test-ewb-alerts-btn]');
        await click('[data-test-ewb-extend-btn="111111111111"]');

        assert.strictEqual(errors.length, 2);
    });

    test('it reports checklist generation failure cleanly', async function (assert) {
        const errors = [];
        class GenerateFailFetchStub extends Service {
            get() {
                return Promise.resolve({
                    results: [{ hsn_code: '7208', risk_profile: 'HEAVY_STEEL', gst_rate: 18, description: 'Steel' }],
                });
            }
            post() {
                return Promise.reject(new Error('generate failed'));
            }
        }
        class NotificationsStub extends Service {
            success() {}
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', GenerateFailFetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        await render(hbs`<NvanComplianceHub />`);
        await click('[data-test-hsn-search-btn]');
        await click('[data-test-generate-checklist="7208"]');

        assert.strictEqual(errors.length, 1);
    });

    test('it loads and selects saved lorry receipts from the records browser', async function (assert) {
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/lorry-receipts') {
                    return Promise.resolve({
                        data: [{ lr_number: 'LR-SAVED-1', total_freight_amount: 12000, igst_amount: 600, cgst_amount: 0, sgst_amount: 0 }],
                    });
                }
                return Promise.resolve({ data: [] });
            }
        }
        this.owner.register('service:fetch', FetchStub);

        await render(hbs`<NvanComplianceHub />`);
        const toggles = document.querySelectorAll('[data-test-records-toggle-btn]');
        await click(toggles[0]);
        await click('[data-test-records-select-btn]');
        await click('[data-test-nvan-tab="lr"]');
        assert.dom('[data-test-lr-result]').includesText('LR-SAVED-1');
    });
});
