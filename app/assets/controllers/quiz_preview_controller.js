import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['question', 'result', 'timer'];
    static values = { seconds: Number };
    connect() {
        this.remaining = this.secondsValue;
        this.updateTimer();
        this.interval = window.setInterval(() => {
            this.remaining = Math.max(0, this.remaining - 1);
            this.updateTimer();
            if (!this.remaining) this.finish();
        }, 1000);
    }
    disconnect() { window.clearInterval(this.interval); }
    updateTimer() { this.timerTarget.textContent = `${Math.floor(this.remaining / 60)}:${String(this.remaining % 60).padStart(2, '0')}`; }
    finish(event) {
        event?.preventDefault();
        window.clearInterval(this.interval);
        let earned = 0, total = 0;
        this.questionTargets.forEach(question => {
            const points = Number(question.dataset.points);
            total += points;
            const correct = [...question.querySelectorAll('input')].every(input => input.checked === (input.dataset.correct === 'true'));
            if (correct) earned += points;
            question.querySelectorAll('input').forEach(input => { input.disabled = true; });
            question.querySelector('[data-feedback]').textContent = correct ? 'Правильно' : 'Неправильно';
        });
        this.resultTarget.textContent = `Результат попереднього перегляду: ${earned} із ${total} балів. Оцінка в журнал не записується.`;
        this.element.querySelector('button[type="submit"]').disabled = true;
    }
}
