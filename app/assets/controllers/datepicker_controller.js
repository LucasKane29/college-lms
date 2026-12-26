import { Controller } from '@hotwired/stimulus';
import '../lib/flatpickr/flatpickr.min.js';
import '../lib/flatpickr/uk.js';

const formats = {
    date: {value: 'Y-m-d', display: 'd.m.Y', placeholder: 'дд.мм.рррр'},
    datetime: {value: 'Y-m-d\\TH:i', display: 'd.m.Y H:i', placeholder: 'дд.мм.рррр гг:хх'},
    time: {value: 'H:i', display: 'H:i', placeholder: 'гг:хх'},
};

export default class extends Controller {
    static targets = ['toggle'];
    static values = {mode: {type: String, default: 'date'}, seconds: Boolean};

    connect() {
        if (this.picker) return;
        this.input = this.element.querySelector('input');
        if (!this.input || this.input.disabled || this.input.readOnly) return;

        const format = formats[this.modeValue];
        const showTime = this.modeValue !== 'date';
        const seconds = showTime && this.secondsValue;
        const suffix = seconds ? ':S' : '';
        this.originalId = this.input.id;
        this.picker = window.flatpickr(this.input, {
            locale: {
                ...window.flatpickr.l10ns.uk,
                yearAriaLabel: 'Рік',
                monthAriaLabel: 'Місяць',
                hourAriaLabel: 'Години',
                minuteAriaLabel: 'Хвилини',
                scrollTitle: 'Прокрутіть для зміни',
                toggleTitle: 'Натисніть для перемикання',
                weekAbbreviation: 'Тиж.',
            },
            dateFormat: format.value + suffix,
            altFormat: format.display + suffix,
            ariaDateFormat: 'j F Y',
            altInput: true,
            allowInput: true,
            disableMobile: true,
            static: true,
            ignoredFocusElements: [this.toggleTarget],
            monthSelectorType: 'dropdown',
            enableTime: showTime,
            noCalendar: this.modeValue === 'time',
            enableSeconds: seconds,
            time_24hr: true,
            minuteIncrement: 1,
            defaultHour: 0,
            minDate: this.modeValue !== 'time' ? this.input.min || undefined : undefined,
            maxDate: this.modeValue !== 'time' ? this.input.max || undefined : undefined,
            minTime: this.modeValue === 'time' ? this.input.min || undefined : undefined,
            maxTime: this.modeValue === 'time' ? this.input.max || undefined : undefined,
            onYearChange: () => this.updateYear(),
            onMonthChange: () => this.updateYear(),
            onOpen: () => this.opened(),
            onClose: () => this.toggleTarget.setAttribute('aria-expanded', 'false'),
        });

        const visible = this.picker.altInput;
        visible.className = 'datepicker-input';
        if (this.originalId) {
            this.input.removeAttribute('id');
            visible.id = this.originalId;
        }
        for (const name of ['aria-label', 'aria-describedby', 'aria-invalid', 'autocomplete']) {
            const value = this.input.getAttribute(name);
            if (value !== null) visible.setAttribute(name, value);
        }
        visible.placeholder = format.placeholder + (seconds ? ':сс' : '');
        visible.lang = 'uk';
        this.picker.calendarContainer.lang = 'uk';
        if (this.originalId) {
            this.picker.calendarContainer.id = this.originalId + '-picker';
            this.toggleTarget.setAttribute('aria-controls', this.picker.calendarContainer.id);
        }
        this.toggleTarget.hidden = false;

        if (this.modeValue !== 'time') this.localizeCalendar();
        if (showTime) this.localizeTime();

        this.onEscape = (event) => {
            if (event.key !== 'Escape' || !this.picker.isOpen) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            this.picker.close();
            this.toggleTarget.focus();
        };
        visible.addEventListener('keydown', this.onEscape, true);
        this.picker.calendarContainer.addEventListener('keydown', this.onEscape, true);
    }

    localizeCalendar() {
        const picker = this.picker;
        for (const [arrow, label] of [[picker.prevMonthNav, 'Попередній місяць'], [picker.nextMonthNav, 'Наступний місяць']]) {
            arrow.title = label;
            arrow.setAttribute('aria-label', label);
            arrow.setAttribute('role', 'button');
            arrow.tabIndex = 0;
            arrow.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                event.stopPropagation();
                arrow.click();
            });
        }

        this.yearSelect = document.createElement('select');
        this.yearSelect.className = 'datepicker-year';
        this.yearSelect.setAttribute('aria-label', 'Рік');
        // Flatpickr's day-grid key handler must not intercept native select navigation.
        picker.monthNav.addEventListener('keydown', (event) => {
            if (event.target instanceof HTMLSelectElement) event.stopPropagation();
        });
        this.yearSelect.addEventListener('change', (event) => {
            event.stopPropagation();
            picker.changeYear(Number(this.yearSelect.value));
        });
        const originalYear = picker.currentYearElement.parentElement;
        originalYear.hidden = true;
        originalYear.after(this.yearSelect);
        this.updateYear();
    }

    updateYear() {
        if (!this.yearSelect) return;
        const picker = this.picker;
        const thisYear = new Date().getFullYear();
        const minimum = picker.config.minDate?.getFullYear() ?? Math.min(thisYear - 120, picker.currentYear);
        const maximum = picker.config.maxDate?.getFullYear() ?? Math.max(thisYear + 100, picker.currentYear);
        if (this.yearSelect.options[0]?.value !== String(minimum) || this.yearSelect.options[this.yearSelect.length - 1]?.value !== String(maximum)) {
            this.yearSelect.replaceChildren();
            for (let year = minimum; year <= maximum; year++) {
                this.yearSelect.add(new Option(String(year), String(year)));
            }
        }
        this.yearSelect.value = String(picker.currentYear);
    }

    localizeTime() {
        const picker = this.picker;
        picker.hourElement.setAttribute('aria-label', 'Години');
        picker.minuteElement.setAttribute('aria-label', 'Хвилини');
        picker.secondElement?.setAttribute('aria-label', 'Секунди');
        const footer = document.createElement('div');
        footer.className = 'datepicker-footer';
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Готово';
        button.addEventListener('click', () => {
            if (this.modeValue === 'time' && !this.input.value) {
                picker.setDate(this.secondsValue ? '00:00:00' : '00:00', true);
            }
            picker.close();
            this.toggleTarget.focus();
        });
        footer.append(button);
        picker.calendarContainer.append(footer);
    }

    opened() {
        this.updateYear();
        this.toggleTarget.setAttribute('aria-expanded', 'true');
        const calendar = this.picker.calendarContainer;
        calendar.style.left = '';
        const bounds = calendar.getBoundingClientRect();
        const dialog = this.element.closest('dialog')?.getBoundingClientRect();
        const right = Math.min(document.documentElement.clientWidth - 8, dialog ? dialog.right - 8 : Infinity);
        const left = Math.max(8, dialog ? dialog.left + 8 : 8);
        calendar.style.left = `${Math.max(left - bounds.left, Math.min(0, right - bounds.right))}px`;
    }

    toggle() {
        if (this.picker.isOpen) this.picker.close();
        else this.picker.open();
    }

    sync() {
        this.picker?.setDate(this.input.value, false);
    }

    teardown() {
        if (!this.picker) return;
        this.picker.altInput.removeEventListener('keydown', this.onEscape, true);
        this.picker.calendarContainer.removeEventListener('keydown', this.onEscape, true);
        this.picker.destroy();
        if (this.originalId) this.input.id = this.originalId;
        this.toggleTarget.hidden = true;
        this.toggleTarget.setAttribute('aria-expanded', 'false');
        this.toggleTarget.removeAttribute('aria-controls');
        this.yearSelect = null;
        this.picker = null;
    }

    disconnect() { this.teardown(); }
}
