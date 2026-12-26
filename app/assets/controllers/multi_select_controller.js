import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['label', 'input', 'select'];
    static values = { placeholder: String };
    connect() { this.update(); }
    update() {
        const selected = this.inputTargets.filter(input => input.checked).map(input => input.dataset.label);
        this.labelTarget.textContent = selected.length ? selected.join(', ') : this.placeholderValue;
        if (this.hasSelectTarget) {
            const values = this.inputTargets.filter(input => input.checked).map(input => input.value);
            Array.from(this.selectTarget.options).forEach(option => { option.selected = values.includes(option.value); });
        }
    }
    outside(event) { if (!this.element.contains(event.target)) this.element.open = false; }
    close() { this.element.open = false; }
}
