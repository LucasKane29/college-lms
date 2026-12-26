import { Controller } from '@hotwired/stimulus';
import { renderStreamMessage } from '@hotwired/turbo';

export default class extends Controller {
    static targets = ['cell', 'status', 'from', 'to', 'deleteDialog', 'deleteDescription', 'deleteButton'];
    static values = { url: String, token: String, columns: Number };

    period(event) {
        if (!this.fromTarget.value || !this.toTarget.value) return;
        if (this.fromTarget.value > this.toTarget.value) {
            const other = event.currentTarget === this.fromTarget ? this.toTarget : this.fromTarget;
            other.value = event.currentTarget.value;
            other.dispatchEvent(new Event('datepicker:sync', {bubbles: true}));
        }
        event.currentTarget.form.requestSubmit();
    }
    filter(event) { event.currentTarget.form.requestSubmit(); }
    start(event) {
        if (this.busy || event.target.closest('button,a')) { event.preventDefault(); return; }
        this.activeId = event.currentTarget.dataset.id;
        event.dataTransfer.setData('text/plain', this.activeId);
        event.dataTransfer.effectAllowed = 'move';
        event.currentTarget.dataset.dragging = 'true';
    }
    end() {
        this.activeId = null;
        this.element.querySelectorAll('[data-dragging]').forEach(card => delete card.dataset.dragging);
        this.cellTargets.forEach(cell => delete cell.dataset.over);
    }
    over(event) { if (this.activeId) { event.preventDefault(); event.currentTarget.dataset.over = 'true'; } }
    leave(event) { if (!event.currentTarget.contains(event.relatedTarget)) delete event.currentTarget.dataset.over; }
    drop(event) {
        event.preventDefault();
        const id = this.activeId;
        const cell = event.currentTarget;
        this.end();
        if (id) this.move(id, cell);
    }
    pick(event) {
        if (event.target !== event.currentTarget || ![' ', 'Enter'].includes(event.key)) return;
        event.preventDefault();
        this.activeId = event.currentTarget.dataset.id;
        this.statusTarget.textContent = 'Оберіть комірку стрілками та натисніть Enter для перенесення. Escape — скасувати.';
        event.currentTarget.closest('[data-schedule-editor-target="cell"]')?.focus();
    }
    navigate(event) {
        if (event.target !== event.currentTarget) return;
        if (event.key === 'Escape') { this.end(); this.statusTarget.textContent = 'Перенесення скасовано.'; return; }
        const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -this.columnsValue, ArrowDown: this.columnsValue };
        if (Object.hasOwn(offsets, event.key)) {
            event.preventDefault();
            const index = this.cellTargets.indexOf(event.currentTarget) + offsets[event.key];
            this.cellTargets[index]?.focus();
        } else if ([' ', 'Enter'].includes(event.key) && this.activeId) {
            event.preventDefault(); const id = this.activeId; this.end(); this.move(id, event.currentTarget);
        }
    }
    touchStart(event) {
        if (event.pointerType !== 'touch' || event.target.closest('button,a') || this.busy) return;
        const id = event.currentTarget.dataset.id;
        this.touchTimer = setTimeout(() => { this.touchId = id; this.statusTarget.textContent = 'Перемістіть заняття до потрібної комірки.'; }, 250);
    }
    touchEnd(event) {
        clearTimeout(this.touchTimer);
        if (!this.touchId) return;
        const cell = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-schedule-editor-target="cell"]');
        const id = this.touchId; this.touchId = null;
        if (cell && this.element.contains(cell)) this.move(id, cell);
    }
    move(id, cell) { this.save({kind: 'move', id: Number(id), date: cell.dataset.date, pair: Number(cell.dataset.pair)}); }
    requestDelete(event) {
        this.deleteId = Number(event.currentTarget.dataset.id);
        this.deleteDescriptionTarget.textContent = event.currentTarget.dataset.description;
        this.deleteDialogTarget.showModal();
    }
    closeDelete() { this.deleteDialogTarget.close(); }
    confirmDelete() { this.save({kind: 'delete', id: this.deleteId}); }
    async save(payload) {
        if (this.busy) return;
        const deleteButton = this.deleteButtonTarget;
        this.busy = true; deleteButton.disabled = true;
        this.statusTarget.textContent = 'Зберігаємо…';
        try {
            const response = await fetch(this.urlValue, {method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', Accept: 'text/vnd.turbo-stream.html', 'X-CSRF-Token': this.tokenValue}, body: JSON.stringify(payload)});
            if (!response.ok && response.headers.get('Content-Type')?.includes('application/json')) {
                const result = await response.json();
                throw new Error(result.error || 'Не вдалося зберегти розклад.');
            }
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/vnd.turbo-stream.html')) {
                throw new Error('Сеанс закінчився або сервер недоступний. Оновіть сторінку.');
            }
            const stream = await response.text();
            if (this.element.isConnected) renderStreamMessage(stream);
        } catch (error) {
            if (this.element.isConnected) this.statusTarget.textContent = error.message;
        } finally { this.busy = false; deleteButton.disabled = false; }
    }
    disconnect() { clearTimeout(this.touchTimer); }
}
