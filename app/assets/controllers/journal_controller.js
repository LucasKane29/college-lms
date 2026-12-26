import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['status', 'average'];
    static values = { url: String, token: String };

    async attendance(event) {
        const button = event.currentTarget;
        const current = button.dataset.value;
        const value = current === '' ? true : current === 'true' ? false : null;
        if (await this.save(button, { kind: 'attendance', student: Number(button.dataset.student), target: Number(button.dataset.target), value })) {
            button.dataset.value = value === null ? '' : String(value);
            button.textContent = value === null ? '—' : value ? '✓' : '✕';
            button.setAttribute('aria-label', `${button.dataset.label}: ${value === null ? 'Не відмічено' : value ? 'Був на занятті' : 'Не був на занятті'}. Змінити`);
        }
    }

    async grade(event) {
        const input = event.currentTarget;
        const value = input.value === '' ? null : Number(input.value);
        if (!input.checkValidity()) { input.reportValidity(); return; }
        const saved = await this.save(input, {kind: input.dataset.kind, student: Number(input.dataset.student), target: Number(input.dataset.target), value});
        if (saved) {
            input.dataset.saved = input.value;
        } else input.value = input.dataset.saved;
    }

    async module(event) {
        event.preventDefault();
        const form = event.currentTarget;
        if (!form.reportValidity()) return;
        const data = new FormData(form);
        if (await this.save(form.querySelector('button[type="submit"]'), {kind: 'create_module', title: data.get('title'), start: Number(data.get('start')), end: Number(data.get('end'))})) {
            window.location.reload();
        }
    }

    async removeModule(event) {
        const button = event.currentTarget;
        if (!window.confirm('Видалити модуль та його підсумкові оцінки?')) return;
        if (await this.save(button, {kind: 'delete_module', module: Number(button.dataset.module)})) window.location.reload();
    }

    async save(control, payload) {
        control.disabled = true;
        this.statusTarget.textContent = 'Зберігаємо…';
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': this.tokenValue},
                body: JSON.stringify(payload),
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Не вдалося зберегти зміни.');
            this.averageTargets.forEach(label => {
                if (!Object.hasOwn(result.averages || {}, label.dataset.key)) return;
                const average = result.averages[label.dataset.key] ?? '—';
                label.textContent = `Середнє: ${average}`;
                label.previousElementSibling.placeholder = String(average);
            });
            this.statusTarget.textContent = 'Збережено';
            return true;
        } catch (error) {
            this.statusTarget.textContent = error instanceof SyntaxError ? 'Сеанс закінчився або сервер недоступний. Оновіть сторінку.' : error.message;
            return false;
        } finally { control.disabled = false; }
    }
}
