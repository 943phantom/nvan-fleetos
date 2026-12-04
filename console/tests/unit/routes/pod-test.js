import { module, test } from 'qunit';
import { setupTest } from '@fleetbase/console/tests/helpers';

module('Unit | Route | pod', function (hooks) {
    setupTest(hooks);

    test('it extracts pod_token from params', function (assert) {
        const route = this.owner.lookup('route:pod');
        assert.strictEqual(route.model({ pod_token: 'tok_xyz' }), 'tok_xyz');
    });
});
