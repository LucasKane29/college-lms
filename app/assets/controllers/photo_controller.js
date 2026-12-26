import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['file', 'image', 'fallback', 'remove', 'clear', 'error'];
    choose() { this.fileTarget.click(); }
    preview() {
        const file = this.fileTarget.files[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 4 * 1024 * 1024) {
            this.errorTarget.textContent = 'Дозволені JPG, PNG або WebP до 4 МБ.';
            this.fileTarget.value = '';
            return;
        }
        this.revoke();
        this.url = URL.createObjectURL(file);
        this.imageTarget.src = this.url;
        this.imageTarget.hidden = false;
        this.fallbackTarget.hidden = true;
        this.clearTarget.hidden = false;
        this.removeTarget.checked = false;
        this.errorTarget.textContent = '';
    }
    clear() {
        this.revoke();
        this.fileTarget.value = '';
        this.imageTarget.removeAttribute('src');
        this.imageTarget.hidden = true;
        this.fallbackTarget.hidden = false;
        this.clearTarget.hidden = true;
        this.removeTarget.checked = true;
    }
    disconnect() { this.revoke(); }
    revoke() { if (this.url) { URL.revokeObjectURL(this.url); this.url = null; } }
}
