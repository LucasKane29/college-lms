import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['source', 'destination', 'hint'];
    connect() { this.update(); }
    update() {
        const selected = this.sourceTarget.selectedOptions[0];
        const groups = (selected?.dataset.groups || '').split(',');
        const options = Array.from(this.destinationTarget.options);
        options.forEach(option => { option.hidden = !!option.value && !groups.includes(option.value); option.disabled = option.hidden; });
        this.destinationTarget.disabled = !this.sourceTarget.value;
        if (!groups.includes(this.destinationTarget.value)) this.destinationTarget.value = '';
        const available = options.filter(option => option.value && !option.disabled);
        if (!this.destinationTarget.value && available.length === 1) this.destinationTarget.value = available[0].value;
        this.hintTarget.textContent = selected?.dataset.teachers ? `Викладач: ${selected.dataset.teachers}` : '';
    }
}
