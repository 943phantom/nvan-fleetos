import Component from '@glimmer/component';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { tracked } from '@glimmer/tracking';
import { downloadCsv, downloadJson, formatCellValue } from '../utils/nvan-export';

export default class NvanRecordsBrowserComponent extends Component {
    @service fetch;
    @service notifications;

    @tracked rows;
    @tracked hasLoaded = false;
    @tracked isOpen = false;
    @tracked isBusy = false;
    @tracked searchQuery = '';

    get filteredRows() {
        const allRows = this.rows || [];
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) {
            return allRows;
        }
        return allRows.filter((row) => this.args.columns.some((col) => formatCellValue(row[col.key]).toLowerCase().includes(q)));
    }

    @action updateSearch(event) {
        this.searchQuery = event.target.value;
    }

    @action toggleOpen() {
        this.isOpen = !this.isOpen;
        if (this.isOpen && !this.hasLoaded) {
            this.loadRows();
        }
    }

    @action async loadRows() {
        this.isBusy = true;
        try {
            const response = await this.fetch.get(this.args.endpoint);
            this.rows = Array.isArray(response?.data) ? response.data : [];
            this.hasLoaded = true;
            this.isOpen = true;
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.isBusy = false;
        }
    }

    @action async exportCsv() {
        if (!this.hasLoaded) {
            await this.loadRows();
        }
        const rows = this.filteredRows;
        if (rows.length === 0) {
            this.notifications.info('No saved records to export.');
            return;
        }
        downloadCsv(`${this.args.exportName || 'nvan-records'}.csv`, rows, this.args.columns, this.args.downloader);
        this.notifications.success(`Exported ${rows.length} records to CSV.`);
    }

    @action async exportJson() {
        if (!this.hasLoaded) {
            await this.loadRows();
        }
        const rows = this.filteredRows;
        if (rows.length === 0) {
            this.notifications.info('No saved records to export.');
            return;
        }
        downloadJson(`${this.args.exportName || 'nvan-records'}.json`, rows, this.args.downloader);
        this.notifications.success(`Exported ${rows.length} records to JSON.`);
    }

    @action selectRow(row) {
        this.args.onSelect(row);
    }
}
