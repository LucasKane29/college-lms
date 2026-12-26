import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['toggle', 'overlay'];

    connect() {
        this.close();
    }

    toggle() {
        this.render(this.element.dataset.open !== 'true');
    }

    close() {
        this.render(false);
    }

    render(open) {
        this.element.dataset.open = String(open);
        this.toggleTarget.setAttribute('aria-expanded', String(open));
        this.toggleTarget.setAttribute('aria-label', open ? 'Закрити меню' : 'Відкрити меню');
        this.overlayTarget.hidden = !open;
    }
}
