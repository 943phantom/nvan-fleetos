import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-showcase-landing', function (hooks) {
    setupRenderingTest(hooks);

    test('it calculates FleetOS ROI savings and handles errors', async function (assert) {
        let shouldFail = false;
        const errors = [];
        class FetchStub extends Service {
            get() {
                if (shouldFail) {
                    return Promise.reject(new Error('roi fail'));
                }
                return Promise.resolve({ data: { estimated_annual_roi_inr: 3948240 } });
            }
        }
        class NotificationsStub extends Service {
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', FetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        await render(hbs`<NvanShowcaseLanding />`);
        await fillIn('[data-test-showcase-trucks]', '30');
        await click('[data-test-showcase-roi-btn]');
        assert.dom('[data-test-showcase-roi-result]').includesText('3948240');

        shouldFail = true;
        await click('[data-test-showcase-roi-btn]');
        assert.strictEqual(errors.length, 1);
    });
});
