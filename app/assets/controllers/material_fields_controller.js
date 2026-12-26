import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['kind', 'section'];
    connect() { this.update(); }
    update() {
        this.sectionTargets.forEach(section => {
            const active = section.dataset.kind === this.kindTarget.value;
            section.hidden = !active;
            section.querySelectorAll('input, textarea').forEach(input => { input.disabled = !active; });
        });
    }
}
