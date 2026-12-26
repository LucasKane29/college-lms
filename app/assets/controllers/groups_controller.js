import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['query', 'row', 'table', 'empty', 'message', 'reset'];

    filter() {
        const query = this.queryTarget.value.trim().toLocaleLowerCase('uk');
        let visible = 0;
        this.rowTargets.forEach(row => {
            row.hidden = !row.dataset.search.toLocaleLowerCase('uk').includes(query);
            if (!row.hidden) visible++;
        });
        this.tableTarget.hidden = visible === 0;
        this.emptyTarget.hidden = visible > 0;
        this.messageTarget.textContent = query ? 'За вашим запитом груп не знайдено' : 'Груп ще немає. Створіть першу.';
        this.resetTarget.hidden = !query;
    }

    reset() {
        this.queryTarget.value = '';
        this.filter();
        this.queryTarget.focus();
    }
}
