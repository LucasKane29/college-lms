import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    reload(event) {
        const form = event.target;
        const response = event.detail.fetchResponse.response;
        if (!form.matches?.('form[data-reload-after-create="true"]') || form.method.toLowerCase() !== 'post' || !response.ok) return;

        // Handle this before Turbo replaces the form or removes its modal.
        event.preventDefault();
        event.stopImmediatePropagation();
        const current = new URL(window.location.href);
        const destination = response.redirected ? new URL(response.url, current) : current;
        if (destination.origin !== current.origin || destination.pathname + destination.search === current.pathname + current.search) {
            window.location.reload();
        } else {
            window.location.assign(destination.href);
        }
    }
}
