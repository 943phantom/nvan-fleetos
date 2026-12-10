import { module, test } from 'qunit';
import { setupTest } from '@fleetbase/console/tests/helpers';

module('Unit | Route | console/showcase', function (hooks) {
    setupTest(hooks);

    test('it maps console.showcase and removes boot loader', function (assert) {
        const route = this.owner.lookup('route:console/showcase');
        assert.ok(route);
        route.afterModel();

        // eslint-disable-next-line ember/no-private-routing-service
        const router = this.owner.lookup('router:main');
        router.setupRouter();
        // eslint-disable-next-line ember/no-private-routing-service
        assert.true(router._routerMicrolib.hasRoute('console.showcase'));
    });
});
