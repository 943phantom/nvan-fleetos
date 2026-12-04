import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-portal-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it dispatches customer milestone alerts and handles errors', async function (assert) {
        let shouldFail = false;
        const successes = [];
        const errors = [];
        class FetchStub extends Service {
            post() {
                if (shouldFail) {
                    return Promise.reject(new Error('dispatch fail'));
                }
                return Promise.resolve({ data: { channel_used: 'EMAIL_FALLBACK', delivery_status: 'SENT' } });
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

        await render(hbs`<NvanPortalHub />`);
        await fillIn('[data-test-portal-tracking-code]', 'IND-01');
        await fillIn('[data-test-portal-recipient-name]', 'Tata AutoComp');
        await fillIn('[data-test-portal-recipient-email]', 'ops@tata.in');
        await click('[data-test-portal-dispatch-btn]');
        assert.dom('[data-test-portal-dispatch-result]').includesText('EMAIL_FALLBACK');
        assert.strictEqual(successes.length, 1);

        shouldFail = true;
        await click('[data-test-portal-dispatch-btn]');
        assert.strictEqual(errors.length, 1);
    });
});
