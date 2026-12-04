import { module, test } from 'qunit';
import { setupTest } from '@fleetbase/console/tests/helpers';

module('Unit | Route | track', function (hooks) {
    setupTest(hooks);

    test('it extracts tracking_code from params', function (assert) {
        const route = this.owner.lookup('route:track');
        assert.strictEqual(route.model({ tracking_code: 'IND-01' }), 'IND-01');
    });
});
