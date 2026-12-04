import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-tracking-portal', function (hooks) {
    setupRenderingTest(hooks);

    test('it loads public consignment tracking info and handles errors', async function (assert) {
        const errors = [];
        class FetchStub extends Service {
            get(path) {
                if (path === 'nvan/public/track/IND-01') {
                    return Promise.resolve({
                        data: {
                            tracking_code: 'IND-01',
                            source_type: 'BROKERAGE_INDENT',
                            origin: 'Sanand',
                            destination: 'Chakan',
                            status: 'POD_APPROVED',
                            vehicle_registration: 'GJ01MK7788',
                            pod_url: 'r2://nvan-pods/pod_1.jpg',
                        },
                    });
                }
                return Promise.reject(new Error('not found'));
            }
        }
        class NotificationsStub extends Service {
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', FetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        this.set('code', 'IND-01');
        await render(hbs`<NvanTrackingPortal @trackingCode={{this.code}} />`);
        assert.dom('[data-test-track-summary]').includesText('IND-01');
        assert.dom('[data-test-track-pod]').includesText('r2://nvan-pods/pod_1.jpg');

        await click('[data-test-track-refresh-btn]');

        this.set('code', 'BAD');
        await render(hbs`<NvanTrackingPortal @trackingCode={{this.code}} />`);
        assert.strictEqual(errors.length, 1);
    });
});
