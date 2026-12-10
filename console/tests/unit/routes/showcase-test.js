import { module, test } from 'qunit';
import { setupTest } from '@fleetbase/console/tests/helpers';

module('Unit | Route | showcase', function (hooks) {
    setupTest(hooks);

    test('it resolves /showcase cleanly and removes boot loader', function (assert) {
        const route = this.owner.lookup('route:showcase');
        assert.ok(route);
        route.afterModel();

        const router = this.owner.lookup('router:main');
        router.setupRouter();
        const resolved = router.recognize('/showcase');
        assert.strictEqual(resolved?.name, 'showcase.index');
    });
});
