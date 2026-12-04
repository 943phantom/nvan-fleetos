import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-driver-pod-shell', function (hooks) {
    setupRenderingTest(hooks);

    test('it loads driver POD link, submits geostamped POD, and handles offline retry queue', async function (assert) {
        window.localStorage.removeItem('fleetos_offline_pod_queue');
        let failSubmit = false;
        const successes = [];
        const infos = [];
        const errors = [];

        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/pod/tok_ok') {
                    return Promise.resolve({ data: { consignee_name: 'Surat Mill Gate', status: 'PENDING_LINK' } });
                }
                return Promise.reject(new Error('invalid link'));
            }
            post() {
                if (failSubmit) {
                    return Promise.reject(new Error('offline'));
                }
                return Promise.resolve({ data: { status: 'DELIVERED', r2_archive_url: 'r2://nvan-pods/pod_1-abc.jpg' } });
            }
        }
        class NotificationsStub extends Service {
            success(msg) {
                successes.push(msg);
            }
            info(msg) {
                infos.push(msg);
            }
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', FetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        this.set('token', 'tok_ok');
        await render(hbs`<NvanDriverPodShell @podToken={{this.token}} />`);
        assert.dom('[data-test-pod-info]').includesText('Surat Mill Gate');

        // Direct submit success
        await fillIn('[data-test-driver-pod-receiver]', 'Gate Clerk');
        await click('[data-test-driver-pod-submit-btn]');
        assert.dom('[data-test-driver-pod-result]').includesText('DELIVERED');

        // Offline submit queues locally, failed sync reports serverError, then successful sync clears queue
        failSubmit = true;
        await click('[data-test-driver-pod-submit-btn]');
        assert.dom('[data-test-driver-pod-sync-btn]').exists();

        await click('[data-test-driver-pod-sync-btn]');
        assert.strictEqual(errors.length, 1);

        failSubmit = false;
        await click('[data-test-driver-pod-sync-btn]');
        assert.dom('[data-test-driver-pod-sync-btn]').doesNotExist();

        // Empty-queue guard when localStorage cleared before sync click
        failSubmit = true;
        await click('[data-test-driver-pod-submit-btn]');
        window.localStorage.removeItem('fleetos_offline_pod_queue');
        await click('[data-test-driver-pod-sync-btn]');

        // Empty-queue direct call & load error branch
        this.set('token', 'tok_bad');
        await render(hbs`<NvanDriverPodShell @podToken={{this.token}} />`);
        assert.strictEqual(errors.length, 2);
        assert.strictEqual(successes.length, 2);
        assert.strictEqual(infos.length, 2);
    });
});
