import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['query', 'filter', 'row', 'table', 'empty', 'message', 'reset', 'more', 'counter'];
    static values = { pageSize: { type: Number, default: 0 }, empty: String, filtered: String };

    connect() { this.limit = this.pageSizeValue || Infinity; this.render(); }
    filter() { this.limit = this.pageSizeValue || Infinity; this.render(); }
    showMore() { this.limit += this.pageSizeValue; this.render(); }
    reset() {
        this.queryTarget.value = '';
        this.filterTargets.forEach(select => { select.value = ''; });
        this.filter();
        this.queryTarget.focus();
    }
    render() {
        const query = this.queryTarget.value.trim().toLocaleLowerCase('uk');
        const active = query !== '' || this.filterTargets.some(select => select.value !== '');
        let matched = 0;
        this.rowTargets.forEach(row => {
            const accepted = row.dataset.search.toLocaleLowerCase('uk').includes(query)
                && this.filterTargets.every(select => !select.value || (row.dataset[select.dataset.key] || '').split(',').includes(select.value));
            if (accepted) matched++;
            row.hidden = !accepted || matched > this.limit;
        });
        this.tableTarget.hidden = matched === 0;
        this.emptyTarget.hidden = matched > 0;
        this.messageTarget.textContent = active ? this.filteredValue : this.emptyValue;
        this.resetTarget.hidden = !active;
        if (this.hasMoreTarget) this.moreTarget.hidden = matched <= this.limit;
        if (this.hasCounterTarget) this.counterTarget.textContent = `Показано ${Math.min(matched, this.limit)} із ${matched}`;
    }
}
