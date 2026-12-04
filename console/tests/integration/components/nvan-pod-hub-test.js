import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-pod-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it issues driver e-POD links and refreshes POD overview metrics', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/pods/overview') {
                    return Promise.resolve({ pods_total: 4, delivered_total: 3, exceptions_total: 1, pending_links_total: 0 });
                }
                return Promise.resolve({});
            }
            post(path, body) {
                if (path === 'nvan/pods/links') {
                    return Promise.resolve({
                        capture_url: 'https://fleetos.9er.me/pod/tok123',
                        pod: { pod_token: 'tok123', consignee_name: body.consignee_name },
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

        await render(hbs`<NvanPodHub />`);

        await fillIn('[data-test-pod-consignee]', 'Tata AutoComp');
        await fillIn('[data-test-pod-indent-id]', 'ind_101');
        await fillIn('[data-test-pod-driver-phone]', '9825011223');
        await click('[data-test-issue-pod-link-btn]');
        assert.dom('[data-test-created-pod-link]').includesText('tok123');

        await click('[data-test-pod-refresh-btn]');
        assert.dom('[data-test-pod-overview]').includesText('4');

        assert.strictEqual(successes.length, 2);
    });

    test('it handles server errors cleanly in POD Hub', async function (assert) {
        const errors = [];
        class ErrorFetchStub extends Service {
            get() {
                return Promise.reject(new Error('get error'));
            }
            post() {
                return Promise.reject(new Error('post error'));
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

        await render(hbs`<NvanPodHub />`);
        await click('[data-test-issue-pod-link-btn]');
        await click('[data-test-pod-refresh-btn]');
        assert.strictEqual(errors.length, 2);
    });
});
