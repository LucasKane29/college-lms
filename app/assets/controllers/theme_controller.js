import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['button'];

    connect() {
        let dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        try {
            const saved = localStorage.getItem('college-lms-theme');
            if (saved) dark = saved === 'dark';
        } catch { /* Storage is optional. */ }
        this.render(dark);
    }

    toggle() {
        const dark = !document.documentElement.classList.contains('dark');
        this.render(dark);
        try { localStorage.setItem('college-lms-theme', dark ? 'dark' : 'light'); } catch { /* Storage is optional. */ }
    }

    render(dark) {
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        this.buttonTargets.forEach(button => {
            button.setAttribute('aria-pressed', String(dark));
            button.setAttribute('aria-label', dark ? 'Увімкнути світлу тему' : 'Увімкнути темну тему');
        });
    }
}
