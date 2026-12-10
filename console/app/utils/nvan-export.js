export function formatCellValue(value) {
    if (value === null || value === undefined) {
        return '';
    }
    if (typeof value === 'object') {
        return JSON.stringify(value);
    }
    return String(value);
}

export function escapeCsvCell(value) {
    const str = formatCellValue(value);
    if (str.includes('"') || str.includes(',') || str.includes('\n') || str.includes('\r')) {
        return `"${str.replace(/"/g, '""')}"`;
    }
    return str;
}

export function rowsToCsv(rows, columns = null) {
    if (!Array.isArray(rows) || rows.length === 0) {
        return '';
    }

    const cols = Array.isArray(columns) && columns.length > 0
        ? columns
        : Object.keys(rows[0]).map((key) => ({ key, label: key }));

    const header = cols.map((col) => escapeCsvCell(col.label)).join(',');
    const body = rows.map((row) => cols.map((col) => escapeCsvCell(row[col.key])).join(','));

    return [header, ...body].join('\n');
}

export function triggerFileDownload(filename, content, mimeType, downloader = null) {
    if (typeof downloader === 'function') {
        downloader(filename, content, mimeType);
        return true;
    }

    const blob = new Blob([content], { type: mimeType });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
    return true;
}

export function downloadCsv(filename, rows, columns = null, downloader = null) {
    const csv = rowsToCsv(rows, columns);
    return triggerFileDownload(filename, csv, 'text/csv;charset=utf-8;', downloader);
}

export function downloadJson(filename, data, downloader = null) {
    return triggerFileDownload(filename, JSON.stringify(data, null, 2), 'application/json;charset=utf-8;', downloader);
}
