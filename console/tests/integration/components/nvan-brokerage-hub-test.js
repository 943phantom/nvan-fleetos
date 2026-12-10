import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-brokerage-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it handles broker KYC, two-leg margin indent, digital LHC, POD-unlocked settlement, and LTL cross-dock', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            post(path, body) {
                if (path === 'nvan/brokerage/brokers') {
                    return Promise.resolve({
                        data: { public_id: 'brk_101', vendor_name: body.vendor_name, pan_number: body.pan_number, tds_rate_pct: 1 },
                    });
                }
                if (path === 'nvan/brokerage/indents') {
                    return Promise.resolve({
                        data: {
                            public_id: 'ind_201',
                            indent_number: body.indent_number,
                            gross_margin_amount: 7000,
                            gross_margin_pct: 12.73,
                            balance_payable: 47520,
                            pod_approved: false,
                        },
                    });
                }
                if (path === 'nvan/brokerage/indents/ind_201/swap-vehicle') {
                    return Promise.resolve({
                        data: {
                            public_id: 'ind_201',
                            indent_number: 'IND-01',
                            vehicle_registration: body.vehicle_registration,
                            gross_margin_amount: 7000,
                            gross_margin_pct: 12.73,
                            balance_payable: 47520,
                            status: 'TRANSSHIPPED',
                        },
                    });
                }
                if (path === 'nvan/brokerage/indents/ind_201/cancel') {
                    return Promise.resolve({
                        data: {
                            public_id: 'ind_201',
                            indent_number: 'IND-01',
                            vehicle_registration: 'RJ14TC9911',
                            gross_margin_amount: 7000,
                            gross_margin_pct: 12.73,
                            balance_payable: 47520,
                            status: 'CANCELLED',
                        },
                    });
                }
                if (path === 'nvan/brokerage/indents/ind_201/lhc') {
                    return Promise.resolve({
                        lhc_number: 'LHC-20261203-0001',
                        sms_text: 'FleetOS LHC ready',
                        whatsapp_deep_link: 'https://wa.me/919825011223?text=LHC',
                    });
                }
                if (path === 'nvan/brokerage/indents/ind_201/settlements') {
                    return Promise.resolve({
                        indent: {
                            public_id: 'ind_201',
                            indent_number: 'IND-01',
                            gross_margin_amount: 7000,
                            gross_margin_pct: 12.73,
                            balance_payable: 11520,
                            pod_approved: false,
                        },
                    });
                }
                if (path === 'nvan/brokerage/indents/ind_201/dispute-pod') {
                    return Promise.resolve({
                        data: {
                            public_id: 'ind_201',
                            indent_number: 'IND-01',
                            gross_margin_amount: 7000,
                            gross_margin_pct: 12.73,
                            balance_payable: 11520,
                            pod_approved: false,
                            status: 'POD_DISPUTED',
                        },
                    });
                }
                if (path === 'nvan/brokerage/indents/ind_201/approve-pod') {
                    return Promise.resolve({
                        data: {
                            public_id: 'ind_201',
                            indent_number: 'IND-01',
                            gross_margin_amount: 7000,
                            gross_margin_pct: 12.73,
                            balance_payable: 11520,
                            pod_approved: true,
                        },
                    });
                }
                if (path === 'nvan/parcels') {
                    return Promise.resolve({
                        data: { public_id: 'pcl_301', token_number: 'TKN-ASL-0001', barcode_code: 'FOS-ASL-112233', status: 'BOOKED' },
                    });
                }
                if (path === 'nvan/parcels/pcl_301/sort') {
                    return Promise.resolve({
                        data: { public_id: 'pcl_301', token_number: 'TKN-ASL-0001', barcode_code: 'FOS-ASL-112233', cross_dock_bin: body.cross_dock_bin, status: 'SORTED_IN_BIN' },
                    });
                }
                if (path === 'nvan/parcels/pcl_301/deliver') {
                    return Promise.resolve({
                        data: { public_id: 'pcl_301', token_number: 'TKN-ASL-0001', barcode_code: 'FOS-ASL-112233', status: 'DELIVERED' },
                    });
                }
                if (path === 'nvan/parcels/interline') {
                    return Promise.resolve({ trip_number: 'TRP-99', parcels_count: 1 });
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

        await render(hbs`<NvanBrokerageHub />`);

        // Tab 1: Market Brokers
        await fillIn('[data-test-broker-name]', 'Shreenath Cargo');
        await fillIn('[data-test-broker-pan]', 'ABCDE1234F');
        await click('[data-test-register-broker-btn]');
        assert.dom('[data-test-created-broker]').includesText('Shreenath Cargo');

        // Tab 2: Margin & LHC
        await click('[data-test-brk-tab="indents"]');
        await fillIn('[data-test-indent-number]', 'IND-01');
        await click('[data-test-create-indent-btn]');
        assert.dom('[data-test-indent-summary]').includesText('7000');

        await click('[data-test-issue-lhc-btn]');
        assert.dom('[data-test-lhc-result]').includesText('LHC-20261203-0001');

        await fillIn('[data-test-swap-vehicle-reg]', 'RJ14TC9911');
        await fillIn('[data-test-swap-reason]', 'Clutch breakdown');
        await click('[data-test-swap-vehicle-btn]');
        assert.dom('[data-test-indent-summary]').includesText('RJ14TC9911');

        // Tab 3: Settlements, POD Dispute & POD Lock
        await click('[data-test-brk-tab="settlements"]');
        assert.dom('[data-test-pod-lock-status]').includesText('POD LOCKED');
        await click('[data-test-post-settlement-btn]');
        await fillIn('[data-test-pod-dispute-notes]', '2 boxes short');
        await click('[data-test-dispute-pod-btn]');
        await fillIn('[data-test-pod-approver]', 'Auditor Shah');
        await click('[data-test-approve-pod-btn]');
        assert.dom('[data-test-pod-lock-status]').includesText('POD APPROVED (UNLOCKED)');

        // Cancel contingency on indents tab
        await click('[data-test-brk-tab="indents"]');
        await fillIn('[data-test-cancel-reason]', 'Order aborted');
        await click('[data-test-cancel-indent-btn]');
        assert.dom('[data-test-indent-summary]').includesText('CANCELLED');

        // Tab 4: LTL Cross-Dock + Deliver
        await click('[data-test-brk-tab="parcels"]');
        await fillIn('[data-test-parcel-consignor]', 'Patel Mills');
        await click('[data-test-book-parcel-btn]');
        assert.dom('[data-test-parcel-summary]').includesText('TKN-ASL-0001');

        await click('[data-test-sort-parcel-btn]');
        assert.dom('[data-test-parcel-summary]').includesText('SORTED_IN_BIN');

        await fillIn('[data-test-interline-trip-id]', 'trp_99');
        await click('[data-test-interline-parcel-btn]');
        assert.dom('[data-test-interline-manifest]').includesText('TRP-99');

        await fillIn('[data-test-parcel-receiver]', 'Bhiwandi Buyer');
        await click('[data-test-deliver-parcel-btn]');
        assert.dom('[data-test-parcel-summary]').includesText('DELIVERED');

        assert.strictEqual(successes.length, 12);
    });

    test('it handles server errors cleanly across all brokerage and LTL actions', async function (assert) {
        const errors = [];
        let allowSetup = true;

        class ErrorFetchStub extends Service {
            post(path) {
                if (allowSetup && path === 'nvan/brokerage/indents') {
                    return Promise.resolve({
                        data: {
                            public_id: 'ind_err',
                            indent_number: 'IND-E',
                            gross_margin_amount: 100,
                            gross_margin_pct: 5,
                            balance_payable: 500,
                            pod_approved: false,
                        },
                    });
                }
                if (allowSetup && path === 'nvan/parcels') {
                    return Promise.resolve({ data: { public_id: 'pcl_err', token_number: 'T-E', barcode_code: 'B-E', status: 'BOOKED' } });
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

        await render(hbs`<NvanBrokerageHub />`);

        await click('[data-test-register-broker-btn]');

        // Setup indent + fail LHC, fail settlement, fail approvePod, then fail createIndent
        await click('[data-test-brk-tab="indents"]');
        await click('[data-test-create-indent-btn]');
        await click('[data-test-issue-lhc-btn]');

        await click('[data-test-brk-tab="settlements"]');
        await click('[data-test-post-settlement-btn]');
        await click('[data-test-approve-pod-btn]');

        // Setup parcel + fail sort & interline, then disable setup & fail createIndent + bookCounterParcel
        await click('[data-test-brk-tab="parcels"]');
        await click('[data-test-book-parcel-btn]');
        await click('[data-test-sort-parcel-btn]');
        await click('[data-test-interline-parcel-btn]');

        allowSetup = false;
        await click('[data-test-book-parcel-btn]');
        await click('[data-test-brk-tab="indents"]');
        await click('[data-test-create-indent-btn]');

        assert.strictEqual(errors.length, 8);
    });

    test('it loads and selects saved brokers, indents, and parcels', async function (assert) {
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/brokerage/brokers') {
                    return Promise.resolve({ data: [{ public_id: 'brk_s1', vendor_name: 'Saved Broker', pan_number: 'ABCDE1234F', tds_section: '194C_1PCT' }] });
                }
                if (path === 'nvan/brokerage/indents') {
                    return Promise.resolve({ data: [{ public_id: 'ind_s1', indent_number: 'IND-SAVED-1', gross_margin_amount: 5000, status: 'OPEN' }] });
                }
                if (path === 'nvan/parcels') {
                    return Promise.resolve({ data: [{ public_id: 'pcl_s1', token_number: 'TKN-SAVED-1', status: 'BOOKED' }] });
                }
                return Promise.resolve({ data: [] });
            }
        }
        this.owner.register('service:fetch', FetchStub);

        await render(hbs`<NvanBrokerageHub />`);
        const toggles = document.querySelectorAll('[data-test-records-toggle-btn]');
        await click(toggles[0]);
        await click(toggles[1]);
        await click(toggles[2]);
        const selects = document.querySelectorAll('[data-test-records-select-btn]');
        await click(selects[0]);
        await click(selects[1]);
        await click(selects[2]);
        assert.dom('[data-test-created-broker]').includesText('Saved Broker');
    });
});
