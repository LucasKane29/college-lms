import { Controller } from '@hotwired/stimulus';
import { parseImportedQuestions } from '../lib/quiz_import.js';

export default class extends Controller {
    static targets = ['file', 'collection', 'status'];
    async import() {
        const file = this.fileTarget.files[0];
        this.fileTarget.value = '';
        if (!file) return;
        if (file.size > 1048576) { this.statusTarget.textContent = 'Максимальний розмір файлу — 1 МБ.'; return; }
        try {
            const rows = parseImportedQuestions(await file.text());
            const collection = this.application.getControllerForElementAndIdentifier(this.collectionTarget, 'form-collection');
            if (this.collectionTarget.querySelector('[data-form-collection-target="list"]').children.length + rows.length > 50) {
                this.statusTarget.textContent = 'У тесті може бути до 50 запитань.'; return;
            }
            for (const row of rows) {
                collection.add(new Event('click'));
                const item = collection.listTarget.lastElementChild;
                item.querySelector('[name$="[text]"]').value = row.text;
                item.querySelector('[name$="[kind]"]').value = row.kind;
                const answerElement = item.querySelector('[data-controller="form-collection"]');
                // New controllers connect on the next microtask after inserting the prototype.
                await Promise.resolve();
                const answers = this.application.getControllerForElementAndIdentifier(answerElement, 'form-collection');
                answers.listTarget.replaceChildren();
                for (const option of row.answers) {
                    answers.add(new Event('click'));
                    const answer = answers.listTarget.lastElementChild;
                    answer.querySelector('[name$="[text]"]').value = option.text;
                    answer.querySelector('[type="checkbox"]').checked = option.correct;
                }
            }
            this.statusTarget.textContent = `Імпортовано запитань: ${rows.length}`;
        } catch (error) { this.statusTarget.textContent = error.message || 'Не вдалося прочитати файл. Спробуйте ще раз.'; }
    }
}
