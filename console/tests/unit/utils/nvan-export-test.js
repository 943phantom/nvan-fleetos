import { module, test } from 'qunit';
import { formatCellValue, escapeCsvCell, rowsToCsv, triggerFileDownload, downloadCsv, downloadJson } from '@fleetbase/console/utils/nvan-export';

module('Unit | Utility | nvan-export', function () {
    test('formats, escapes, and serializes rows to CSV', function (assert) {
        assert.strictEqual(formatCellValue(null), '');
        assert.strictEqual(formatCellValue(undefined), '');
        assert.strictEqual(formatCellValue({ a: 1 }), '{"a":1}');
        assert.strictEqual(formatCellValue(42), '42');

        assert.strictEqual(escapeCsvCell('plain'), 'plain');
        assert.strictEqual(escapeCsvCell('a, "b"\nc'), '"a, ""b""\nc"');
        assert.strictEqual(escapeCsvCell('a\rb'), '"a\rb"');

        assert.strictEqual(rowsToCsv(null), '');
        assert.strictEqual(rowsToCsv([]), '');
        assert.strictEqual(
            rowsToCsv(
                [{ id: '1', name: 'A, B' }],
                [
                    { key: 'id', label: 'ID' },
                    { key: 'name', label: 'Name' },
                ]
            ),
            'ID,Name\n1,"A, B"'
        );
        assert.strictEqual(rowsToCsv([{ k: 'v' }]), 'k\nv');
        assert.strictEqual(rowsToCsv([{ k: 'v' }], []), 'k\nv');
    });

    test('triggers CSV and JSON downloads via callback and DOM anchor', function (assert) {
        const downloads = [];
        const cb = (filename, content, mimeType) => downloads.push({ filename, content, mimeType });

        downloadCsv('test.csv', [{ id: '1' }], [{ key: 'id', label: 'ID' }], cb);
        downloadJson('test.json', [{ id: '1' }], cb);

        assert.strictEqual(downloads.length, 2);
        assert.strictEqual(downloads[0].filename, 'test.csv');
        assert.strictEqual(downloads[0].content, 'ID\n1');
        assert.strictEqual(downloads[1].filename, 'test.json');
        assert.true(downloads[1].content.includes('"id": "1"'));

        // Also cover native Blob / URL path and default optional arguments cleanly
        assert.true(triggerFileDownload('blob.txt', 'hello', 'text/plain'));
        assert.true(downloadCsv('default.csv', [{ id: '1' }]));
        assert.true(downloadJson('default.json', [{ id: '1' }]));
    });
});
