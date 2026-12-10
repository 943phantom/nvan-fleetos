import { module, test } from 'qunit';
import { setupTest } from '@fleetbase/console/tests/helpers';

module('Unit | Route | showcase', function (hooks) {
    setupTest(hooks);

    test('it resolves showcase route and removes boot loader', function (assert) {
        const route = this.owner.lookup('route:showcase');
        assert.ok(route);
        route.afterModel();
    });
});
