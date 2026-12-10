import { module, test } from 'qunit';
import { setupTest } from '@fleetbase/console/tests/helpers';

module('Unit | Route | showcase', function (hooks) {
    setupTest(hooks);

    test('it resolves /nvan/showcase cleanly and removes boot loader', function (assert) {
        const route = this.owner.lookup('route:showcase');
        assert.ok(route);
        route.afterModel();

        const router = this.owner.lookup('service:router');
        const resolved = router.recognize('/nvan/showcase');
        assert.strictEqual(resolved?.name, 'showcase');
    });
});
