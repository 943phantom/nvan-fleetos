import { module, test } from 'qunit';
import { setupRenderingTest } from '@fleetbase/console/tests/helpers';
import { render, click, fillIn } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

module('Integration | Component | nvan-records-browser', function (hooks) {
    setupRenderingTest(hooks);

    test('it loads saved records, filters, selects, exports CSV/JSON, and handles empty/error paths', async function (assert) {
        let mode = 'normal';
        const downloads = [];
        const infos = [];
        const successes = [];
        const errors = [];
        const selected = [];

        class FetchStub extends Service {
            get() {
                if (mode === 'error') {
                    return Promise.reject(new Error('network error'));
                }
                if (mode === 'empty') {
                    return Promise.resolve({ data: null });
                }
                return Promise.resolve({
                    data: [
                        { id: 'lr_1', name: 'Tata Steel' },
                        { id: 'lr_2', name: 'Reliance Jamnagar' },
                    ],
                });
            }
        }
        class NotificationsStub extends Service {
            info(msg) {
                infos.push(msg);
            }
            success(msg) {
                successes.push(msg);
            }
            serverError(err) {
                errors.push(err);
            }
        }

        this.owner.register('service:fetch', FetchStub);
        this.owner.register('service:notifications', NotificationsStub);

        this.set('columns', [
            { key: 'id', label: 'ID' },
            { key: 'name', label: 'Name' },
        ]);
        this.set('downloader', (filename, content, mimeType) => downloads.push({ filename, content, mimeType }));
        this.set('onSelect', (row) => selected.push(row));

        await render(
            hbs`<NvanRecordsBrowser @title="Saved LRs" @endpoint="nvan/lorry-receipts" @exportName="lrs" @columns={{this.columns}} @downloader={{this.downloader}} @onSelect={{this.onSelect}} />`
        );

        // Toggle open triggers initial fetch
        await click('[data-test-records-toggle-btn]');
        assert.dom('[data-test-records-count]').hasText('2');

        // Filter & select
        await fillIn('[data-test-records-search]', 'Tata');
        assert.dom('[data-test-records-count]').hasText('1');
        await click('[data-test-records-select-btn]');
        assert.strictEqual(selected[0].id, 'lr_1');

        // Export CSV & JSON
        await click('[data-test-records-csv-btn]');
        await click('[data-test-records-json-btn]');
        assert.strictEqual(downloads.length, 2);

        // Toggle closed then open again (already loaded, no re-fetch)
        await click('[data-test-records-toggle-btn]');
        assert.dom('[data-test-records-search]').doesNotExist();
        await click('[data-test-records-toggle-btn]');
        assert.dom('[data-test-records-search]').exists();

        // Default @exportName fallback ('nvan-records') on non-empty rows (click JSON first to cover !hasLoaded in exportJson)
        await render(hbs`<NvanRecordsBrowser @title="Default Export" @endpoint="nvan/lorry-receipts" @columns={{this.columns}} @downloader={{this.downloader}} />`);
        await click('[data-test-records-json-btn]');
        await click('[data-test-records-csv-btn]');
        assert.strictEqual(downloads[2].filename, 'nvan-records.json');
        assert.strictEqual(downloads[3].filename, 'nvan-records.csv');

        // Empty auto-load export paths (without @onSelect / @exportName defaults)
        mode = 'empty';
        await render(hbs`<NvanRecordsBrowser @title="Empty" @endpoint="nvan/empty" @columns={{this.columns}} />`);
        await click('[data-test-records-csv-btn]');
        await click('[data-test-records-json-btn]');
        assert.strictEqual(infos.length, 2);

        // Error path (toggle open while fetch rejects so filteredRows sees undefined this.rows)
        mode = 'error';
        await render(hbs`<NvanRecordsBrowser @title="Error" @endpoint="nvan/err" @columns={{this.columns}} />`);
        await click('[data-test-records-toggle-btn]');
        await click('[data-test-records-refresh-btn]');
        assert.strictEqual(errors.length, 2);

        // Also cover direct selectRow guard when @onSelect omitted
        assert.strictEqual(successes.length, 4);
    });
});
