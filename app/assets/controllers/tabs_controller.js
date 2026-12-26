import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['tab', 'panel'];

    connect() {
        const selected = this.tabTargets.find(tab => tab.getAttribute('aria-selected') === 'true') || this.tabTargets[0];
        if (selected) this.select(selected);
    }

    show(event) {
        this.select(event.currentTarget);
    }

    navigate(event) {
        const keys = ['ArrowRight', 'ArrowLeft', 'Home', 'End'];
        if (!keys.includes(event.key)) return;
        event.preventDefault();
        const current = this.tabTargets.indexOf(event.currentTarget);
        let index = event.key === 'Home' ? 0 : event.key === 'End' ? this.tabTargets.length - 1 :
            (current + (event.key === 'ArrowRight' ? 1 : -1) + this.tabTargets.length) % this.tabTargets.length;
        this.select(this.tabTargets[index]);
        this.tabTargets[index].focus();
    }

    select(selected) {
        this.tabTargets.forEach(tab => {
            const active = tab === selected;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
        });
        this.panelTargets.forEach(panel => { panel.hidden = panel.id !== selected.getAttribute('aria-controls'); });
    }
}
