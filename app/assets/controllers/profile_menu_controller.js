import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    close() { this.element.open = false; }
    outside(event) {
        if (!this.element.contains(event.target)) this.close();
    }
}
