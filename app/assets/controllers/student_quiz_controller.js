import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['timer'];
    static values = { seconds: Number };

    connect() {
        if (this.secondsValue <= 0) return;
        this.endsAt = performance.now() + this.secondsValue * 1000;
        this.interval = window.setInterval(() => this.tick(), 250);
        this.tick();
    }

    disconnect() {
        window.clearInterval(this.interval);
    }

    tick() {
        const remaining = Math.max(0, Math.ceil((this.endsAt - performance.now()) / 1000));
        this.timerTarget.textContent = `${Math.floor(remaining / 60)}:${String(remaining % 60).padStart(2, '0')}`;
        if (remaining === 0) {
            this.disconnect();
            this.element.requestSubmit();
        }
    }
}
