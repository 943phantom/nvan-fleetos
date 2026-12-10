import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-exim-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it manages EXIM shipments, AIS polling, port milestones, ISO containers, demurrage, and document vault', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/exim/shipments/exm_101/demurrage') {
                    return Promise.resolve({ data: { risk_level: 'WARNING_48H', accrued_ground_rent_inr: 0 } });
                }
                if (path === 'nvan/exim/documents/exd_301/download') {
                    return Promise.resolve({ data: { document_number: 'BL-MSC-9901', file_url: 'r2://exim/bl.pdf' } });
                }
                return Promise.resolve({});
            }
            post(path, body) {
                if (path === 'nvan/exim/shipments') {
                    return Promise.resolve({
                        data: {
                            public_id: 'exm_101',
                            job_number: body.job_number,
                            vessel_name: body.vessel_name,
                            destination_port_code: body.destination_port_code,
                            milestone_status: 'AT_HIGH_SEA',
                        },
                    });
                }
                if (path === 'nvan/exim/shipments/exm_101/ais-poll') {
                    return Promise.resolve({
                        data: {
                            public_id: 'exm_101',
                            job_number: 'FX-2026-01',
                            vessel_name: 'MSC OSCAR',
                            destination_port_code: 'INMUN',
                            milestone_status: 'AT_HIGH_SEA',
                            speed_knots: 14.5,
                        },
                    });
                }
                if (path === 'nvan/exim/shipments/exm_101/milestone') {
                    return Promise.resolve({
                        data: {
                            public_id: 'exm_101',
                            job_number: 'FX-2026-01',
                            vessel_name: 'MSC OSCAR',
                            destination_port_code: 'INMUN',
                            milestone_status: body.milestone_status,
                        },
                    });
                }
                if (path === 'nvan/exim/shipments/exm_101/containers') {
                    return Promise.resolve({
                        data: { public_id: 'cnt_201', container_number: body.container_number, vgm_weight_kg: 27800, status: 'IN_TRANSIT' },
                    });
                }
                if (path === 'nvan/exim/containers/cnt_201/verify-seals') {
                    return Promise.resolve({
                        data: { public_id: 'cnt_201', container_number: 'MSCU1234567', vgm_weight_kg: 27800, status: 'SEAL_VERIFIED' },
                    });
                }
                if (path === 'nvan/exim/shipments/exm_101/jit-trailer') {
                    return Promise.resolve({
                        data: { public_id: 'exm_101', job_number: 'FX-2026-01', vessel_name: 'MSC OSCAR', destination_port_code: 'INMUN', milestone_status: 'GROUNDED_IN_CFS' },
                    });
                }
                if (path === 'nvan/exim/shipments/exm_101/documents') {
                    return Promise.resolve({ data: { public_id: 'exd_301', document_type: body.document_type, document_number: body.document_number } });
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

        await render(hbs`<NvanEximHub />`);

        await fillIn('[data-test-exim-job]', 'FX-2026-01');
        await fillIn('[data-test-exim-vessel]', 'MSC OSCAR');
        await click('[data-test-create-exim-btn]');
        assert.dom('[data-test-exim-summary]').includesText('FX-2026-01');

        await click('[data-test-poll-ais-btn]');
        await click('[data-test-advance-milestone-btn]');
        assert.dom('[data-test-exim-summary]').includesText('BERTHED_DISCHARGING');

        await click('[data-test-exim-tab="containers"]');
        await fillIn('[data-test-container-number]', 'MSCU1234567');
        await click('[data-test-register-container-btn]');
        assert.dom('[data-test-container-summary]').includesText('MSCU1234567');

        await fillIn('[data-test-bottle-seal]', 'BTL-1');
        await fillIn('[data-test-rfid-seal]', 'RFID-1');
        await click('[data-test-verify-seals-btn]');
        assert.dom('[data-test-container-summary]').includesText('SEAL_VERIFIED');

        await click('[data-test-exim-tab="demurrage"]');
        await click('[data-test-check-demurrage-btn]');
        assert.dom('[data-test-demurrage-summary]').includesText('WARNING_48H');
        await fillIn('[data-test-jit-trip-id]', 'trp_99');
        await click('[data-test-dispatch-jit-btn]');

        await click('[data-test-exim-tab="vault"]');
        await fillIn('[data-test-doc-number]', 'BL-MSC-9901');
        await click('[data-test-upload-doc-btn]');
        await click('[data-test-download-doc-btn]');
        assert.dom('[data-test-doc-download-grant]').includesText('BL-MSC-9901');

        assert.strictEqual(successes.length, 9);
    });

    test('it handles server errors cleanly across EXIM actions', async function (assert) {
        const errors = [];

        class ErrorFetchStub extends Service {
            get() {
                return Promise.reject(new Error('exim get error'));
            }
            post() {
                return Promise.reject(new Error('exim post error'));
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

        await render(hbs`<NvanEximHub />`);
        await click('[data-test-create-exim-btn]');
        assert.strictEqual(errors.length, 1);
    });

    test('it loads and selects saved EXIM shipments', async function (assert) {
        class FetchStub extends Service {
            get() {
                return Promise.resolve({ data: [{ public_id: 'exm_s1', job_number: 'EXIM-SAVED-1', vessel_name: 'MV BHARAT' }] });
            }
        }
        this.owner.register('service:fetch', FetchStub);

        await render(hbs`<NvanEximHub />`);
        await click('[data-test-records-toggle-btn]');
        await click('[data-test-records-select-btn]');
        assert.dom('[data-test-exim-summary]').includesText('EXIM-SAVED-1');
    });
});
