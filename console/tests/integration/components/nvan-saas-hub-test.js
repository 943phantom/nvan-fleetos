import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-saas-hub', function (hooks) {
    setupRenderingTest(hooks);

    test('it provisions SaaS tenants, runs CSV onboarding wizard, and assigns RBAC roles', async function (assert) {
        const successes = [];
        class FetchStub extends Service {
            post(path, body) {
                if (path === 'nvan/saas/tenants') {
                    return Promise.resolve({
                        data: {
                            public_id: 'tnt_101',
                            organization_name: body.organization_name,
                            subscription_tier: body.subscription_tier,
                            custom_domain: body.custom_domain,
                        },
                    });
                }
                if (path === 'nvan/saas/tenants/tnt_101/wizard') {
                    return Promise.resolve({ data: { branch_hubs_count: 2, vehicles_imported: 1 } });
                }
                if (path === 'nvan/saas/tenants/tnt_101/roles') {
                    return Promise.resolve({ data: { public_id: 'rba_201', role_key: body.role_key, user_email: body.user_email } });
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

        await render(hbs`<NvanSaasHub />`);

        await fillIn('[data-test-saas-org-name]', 'NVAN Logistics Pvt Ltd');
        await click('[data-test-provision-tenant-btn]');
        assert.dom('[data-test-saas-tenant-summary]').includesText('NVAN Logistics Pvt Ltd');

        await click('[data-test-saas-tab="wizard"]');
        await click('[data-test-run-wizard-btn]');
        assert.dom('[data-test-wizard-summary]').includesText('1');

        await click('[data-test-saas-tab="rbac"]');
        await fillIn('[data-test-rbac-email]', 'sup@nvan.in');
        await fillIn('[data-test-rbac-name]', 'Yash');
        await click('[data-test-assign-role-btn]');
        assert.dom('[data-test-rbac-summary]').includesText('DISPATCH_SUPERVISOR');

        assert.strictEqual(successes.length, 3);
    });

    test('it handles server errors cleanly in SaaS Hub', async function (assert) {
        const errors = [];
        class ErrorFetchStub extends Service {
            post() {
                return Promise.reject(new Error('saas error'));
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

        await render(hbs`<NvanSaasHub />`);
        await click('[data-test-provision-tenant-btn]');
        assert.strictEqual(errors.length, 1);
    });

    test('it loads and selects saved SaaS tenants', async function (assert) {
        class FetchStub extends Service {
            get() {
                return Promise.resolve({ data: [{ public_id: 'tnt_s1', organization_name: 'Saved Logistics', subscription_tier: 'FLEET_OWNER_PRO' }] });
            }
        }
        this.owner.register('service:fetch', FetchStub);

        await render(hbs`<NvanSaasHub />`);
        await click('[data-test-records-toggle-btn]');
        await click('[data-test-records-select-btn]');
        assert.dom('[data-test-saas-tenant-summary]').includesText('Saved Logistics');
    });
});
