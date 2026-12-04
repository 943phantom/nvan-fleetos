import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-hardening-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it verifies audit ledger, generates R2 DR backup manifest, and runs diagnostics', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/system/diagnostics') {
                    return Promise.resolve({ data: { status: 'HEALTHY', cache_rtt_ms: 0.45 } });
                }
                return Promise.resolve({});
            }
            post(path) {
                if (path === 'nvan/security/audit-logs/verify') {
                    return Promise.resolve({ data: { verified: true, entries_checked: 5 } });
                }
                if (path === 'nvan/system/backup-manifest') {
                    return Promise.resolve({ data: { backup_object_url: 'r2://nvan-backups/db.sql.gz.enc', rto_target_minutes: 10 } });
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

        await render(hbs`<NvanHardeningHub />`);

        await click('[data-test-verify-audit-btn]');
        assert.dom('[data-test-audit-result]').includesText('YES');

        await click('[data-test-generate-backup-btn]');
        assert.dom('[data-test-backup-result]').includesText('r2://nvan-backups/db.sql.gz.enc');

        await click('[data-test-run-diagnostics-btn]');
        assert.dom('[data-test-diagnostics-result]').includesText('HEALTHY');

        assert.strictEqual(successes.length, 3);
    });

    test('it handles errors cleanly in hardening hub', async function (assert) {
        const errors = [];
        class ErrorFetchStub extends Service {
            get() {
                return Promise.reject(new Error('diag fail'));
            }
            post() {
                return Promise.reject(new Error('post fail'));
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

        await render(hbs`<NvanHardeningHub />`);
        await click('[data-test-verify-audit-btn]');
        await click('[data-test-run-diagnostics-btn]');
        assert.strictEqual(errors.length, 2);
    });
});
