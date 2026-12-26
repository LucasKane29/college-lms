import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    visit(event) {
        // After a successful form redirect, the destination becomes the full page.
        event.preventDefault();
        event.detail.visit(event.detail.response);
    }
}
