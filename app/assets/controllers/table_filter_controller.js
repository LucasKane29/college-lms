import { Controller } from '@hotwired/stimulus';

// Filters the server-rendered page; server pagination and access checks stay authoritative.
export default class extends Controller {
    static targets = ['query', 'row', 'empty', 'count'];

    filter() {
        const query = this.queryTarget.value.trim().toLocaleLowerCase('uk');
        let visible = 0;
        this.rowTargets.forEach(row => {
            row.hidden = !row.textContent.toLocaleLowerCase('uk').includes(query);
            if (!row.hidden) visible++;
        });
        if (this.hasEmptyTarget) this.emptyTarget.hidden = visible !== 0;
        if (this.hasCountTarget) this.countTarget.textContent = String(visible);
    }

    reset() {
        this.queryTarget.value = '';
        this.filter();
        this.queryTarget.focus();
    }
}
