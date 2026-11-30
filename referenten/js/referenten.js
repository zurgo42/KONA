/**
 * MinD-Referentenliste - Moderne JavaScript-Funktionalität
 * Verwendet ES6+ Features
 */

(function() {
    'use strict';

    /**
     * Modal-Funktionalität
     */
    class ModalManager {
        constructor() {
            this.modal = document.getElementById('detailModal');
            this.modalBody = document.getElementById('modalBody');
            this.closeBtn = document.querySelector('.modal-close');

            this.init();
        }

        init() {
            if (!this.modal) return;

            // Event Listeners
            this.closeBtn?.addEventListener('click', () => this.close());
            this.modal.addEventListener('click', (e) => {
                if (e.target === this.modal) this.close();
            });

            // ESC-Taste zum Schließen
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && this.modal.style.display === 'block') {
                    this.close();
                }
            });
        }

        open() {
            if (this.modal) {
                this.modal.style.display = 'block';
                document.body.style.overflow = 'hidden';
            }
        }

        close() {
            if (this.modal) {
                this.modal.style.display = 'none';
                document.body.style.overflow = '';
            }
        }

        setContent(html) {
            if (this.modalBody) {
                this.modalBody.innerHTML = html;
            }
        }

        showLoading() {
            this.setContent('<div class="loading">Lade Daten...</div>');
        }

        showError(message) {
            this.setContent(`<div class="alert alert-error"><p>${message}</p></div>`);
        }
    }

    /**
     * Vortrag-Details laden
     */
    class VortragLoader {
        constructor(modalManager) {
            this.modalManager = modalManager;
            this.init();
        }

        init() {
            // Details-Buttons
            document.querySelectorAll('.details-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const id = btn.dataset.id;
                    const mnr = btn.dataset.mnr;
                    this.loadVortrag(id, mnr);
                });
            });

            // Info-Links im Formular
            document.querySelectorAll('.info-link').forEach(link => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    const id = link.dataset.id;
                    const mnr = link.dataset.mnr;
                    this.loadVortrag(id, mnr);
                });
            });
        }

        async loadVortrag(id, mnr) {
            try {
                this.modalManager.showLoading();
                this.modalManager.open();

                const response = await fetch(`referenten.php?steuer=17&ID=${id}&MNr=${mnr}`);

                if (!response.ok) {
                    throw new Error('Fehler beim Laden der Daten');
                }

                const html = await response.text();
                this.modalManager.setContent(html);

            } catch (error) {
                console.error('Fehler:', error);
                this.modalManager.showError('Die Daten konnten nicht geladen werden.');
            }
        }
    }

    /**
     * Formular-Validierung
     */
    class FormValidator {
        constructor() {
            this.forms = document.querySelectorAll('.referenten-form');
            this.init();
        }

        init() {
            this.forms.forEach(form => {
                form.addEventListener('submit', (e) => {
                    if (!this.validateForm(form)) {
                        e.preventDefault();
                    }
                });

                // Echtzeit-Validierung
                form.querySelectorAll('input, textarea, select').forEach(field => {
                    field.addEventListener('blur', () => this.validateField(field));
                });
            });
        }

        validateForm(form) {
            let isValid = true;

            form.querySelectorAll('[required]').forEach(field => {
                if (!this.validateField(field)) {
                    isValid = false;
                }
            });

            return isValid;
        }

        validateField(field) {
            const value = field.value.trim();
            let isValid = true;
            let message = '';

            // Required-Check
            if (field.hasAttribute('required') && !value) {
                isValid = false;
                message = 'Dieses Feld ist erforderlich.';
            }

            // Email-Validierung
            if (field.type === 'email' && value) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(value)) {
                    isValid = false;
                    message = 'Bitte eine gültige E-Mail-Adresse eingeben.';
                }
            }

            // PLZ-Validierung
            if (field.name === 'PLZ' && value && !/^\d{5}$/.test(value)) {
                isValid = false;
                message = 'PLZ muss 5-stellig sein.';
            }

            // Geburtsjahr-Validierung
            if (field.name === 'Gebj' && value && !/^\d{4}$/.test(value)) {
                isValid = false;
                message = 'Bitte ein 4-stelliges Jahr eingeben.';
            }

            this.setFieldStatus(field, isValid, message);
            return isValid;
        }

        setFieldStatus(field, isValid, message) {
            const formGroup = field.closest('.form-group');
            if (!formGroup) return;

            // Entferne alte Fehlermeldungen
            const oldError = formGroup.querySelector('.error-message');
            if (oldError) oldError.remove();

            // Entferne alte Klassen
            field.classList.remove('is-valid', 'is-invalid');

            if (!isValid) {
                field.classList.add('is-invalid');
                const errorDiv = document.createElement('div');
                errorDiv.className = 'error-message';
                errorDiv.style.color = '#dc3545';
                errorDiv.style.fontSize = '0.875rem';
                errorDiv.style.marginTop = '0.25rem';
                errorDiv.textContent = message;
                formGroup.appendChild(errorDiv);
            } else if (field.value.trim()) {
                field.classList.add('is-valid');
            }
        }
    }

    /**
     * Zeichen-Zähler
     */
    class CharacterCounter {
        constructor() {
            this.init();
        }

        init() {
            document.querySelectorAll('.char-counter').forEach(counter => {
                const targetId = counter.dataset.for;
                const field = document.getElementById(targetId);

                if (field && field.hasAttribute('maxlength')) {
                    const maxLength = parseInt(field.getAttribute('maxlength'));

                    const updateCounter = () => {
                        const currentLength = field.value.length;
                        counter.textContent = `(${currentLength}/${maxLength})`;

                        if (currentLength > maxLength * 0.9) {
                            counter.style.color = '#dc3545';
                        } else {
                            counter.style.color = '#6c757d';
                        }
                    };

                    field.addEventListener('input', updateCounter);
                    updateCounter();
                }
            });
        }
    }

    /**
     * Smooth Scroll für Anker-Links
     */
    class SmoothScroll {
        constructor() {
            this.init();
        }

        init() {
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', (e) => {
                    const href = anchor.getAttribute('href');
                    if (href === '#') return;

                    const target = document.querySelector(href);
                    if (target) {
                        e.preventDefault();
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });
        }
    }

    /**
     * Tabelle: Sortierung per Klick auf die Überschrift (auf-/abwärts), Stichwortsuche
     */
    class TableSort {
        constructor() {
            this.table = document.getElementById('refTabelle');
            if (!this.table) return;
            this.tbody = this.table.querySelector('tbody');
            this.col = -1;
            this.dir = 1;
            this.init();
        }

        init() {
            const headers = this.table.querySelectorAll('thead th');
            headers.forEach((th, index) => {
                if (th.classList.contains('nosort')) return;
                th.classList.add('sortierbar');
                th.title = 'Klicken zum Sortieren (auf-/absteigend)';
                th.addEventListener('click', () => this.sortBy(index, this.col === index ? -this.dir : 1));
            });

            // Mobile Sortierung (Überschriftenzeile ist dort ausgeblendet)
            const sel = document.getElementById('sortMobil');
            const dirBtn = document.getElementById('sortMobilRichtung');
            if (sel) sel.addEventListener('change', () => this.sortBy(parseInt(sel.value, 10), this.dir));
            if (dirBtn) dirBtn.addEventListener('click', () => {
                const c = this.col >= 0 ? this.col : parseInt(sel.value, 10);
                this.sortBy(c, -this.dir);
            });

            // Suche
            const suche = document.getElementById('listeSuche');
            if (suche) {
                suche.addEventListener('input', () => this.filter(suche.value));
                this.filter('');
            }
        }

        wert(row, index) {
            const cell = row.children[index];
            if (!cell) return '';
            if (cell.dataset.wert !== undefined) {
                return cell.dataset.wert === '' ? null : parseFloat(cell.dataset.wert);
            }
            return cell.textContent.trim();
        }

        sortBy(index, dir) {
            this.col = index;
            this.dir = dir;
            const rows = Array.from(this.tbody.querySelectorAll('tr'));
            const numerisch = this.table.querySelectorAll('thead th')[index]?.dataset.sort === 'num';

            rows.sort((a, b) => {
                let x = this.wert(a, index);
                let y = this.wert(b, index);
                if (numerisch) {
                    // Leere Werte (z. B. unbekannte Entfernung) stets ans Ende
                    if (x === null || x === '' || (typeof x === 'string' && isNaN(parseFloat(x)))) return 1;
                    if (y === null || y === '' || (typeof y === 'string' && isNaN(parseFloat(y)))) return -1;
                    return (parseFloat(x) - parseFloat(y)) * dir;
                }
                return String(x).localeCompare(String(y), 'de') * dir;
            });
            rows.forEach(row => this.tbody.appendChild(row));

            this.table.querySelectorAll('thead th').forEach((th, i) => {
                th.classList.remove('sort-auf', 'sort-ab');
                if (i === index) th.classList.add(dir === 1 ? 'sort-auf' : 'sort-ab');
            });
            const dirBtn = document.getElementById('sortMobilRichtung');
            if (dirBtn) dirBtn.textContent = dir === 1 ? '▲' : '▼';
            const sel = document.getElementById('sortMobil');
            if (sel && sel.querySelector('option[value="' + index + '"]')) sel.value = String(index);
        }

        filter(text) {
            const worte = text.toLowerCase().split(/\s+/).filter(Boolean);
            let sichtbar = 0;
            const rows = this.tbody.querySelectorAll('tr');
            rows.forEach(row => {
                const hay = row.dataset.suche || row.textContent.toLowerCase();
                const treffer = worte.every(w => hay.includes(w));
                row.hidden = !treffer;
                if (treffer) sichtbar++;
            });
            const z = document.getElementById('suchZaehler');
            if (z) z.textContent = worte.length ? sichtbar + ' von ' + rows.length : '';
            const k = document.getElementById('keineTreffer');
            if (k) k.hidden = sichtbar !== 0;
        }
    }

    /**
     * Rundmail: Auswahl, Zähler, Sicherheitsabfrage
     */
    class MailAuswahl {
        constructor() {
            this.form = document.getElementById('mailForm') || document.getElementById('abgleichForm');
            if (!this.form) return;
            const alle = document.getElementById('alleWaehlen');
            const boxen = () => Array.from(this.form.querySelectorAll('.empf:not(:disabled)'));
            const zaehle = () => {
                const n = boxen().filter(b => b.checked).length;
                const z = document.getElementById('mailGewaehlt');
                if (z) z.textContent = n + ' ausgewählt';
            };
            if (alle) alle.addEventListener('change', () => { boxen().forEach(b => b.checked = alle.checked); zaehle(); });
            this.form.addEventListener('change', zaehle);
            zaehle();
            this.form.addEventListener('submit', (e) => {
                const n = boxen().filter(b => b.checked).length;
                if (n === 0) { e.preventDefault(); alert('Bitte mindestens einen Empfänger auswählen.'); return; }
                if (e.submitter && e.submitter.dataset.confirm) {
                    if (!confirm(n + ' Person(en): ' + e.submitter.dataset.confirm)) e.preventDefault();
                    return;
                }
                if (e.submitter && e.submitter.value === 'loeschen') {
                    if (!confirm(n + ' Referent(en) ohne Vorträge endgültig löschen? (Personen mit Vorträgen werden nicht gelöscht.)')) e.preventDefault();
                    return;
                }
                if (!confirm('Mail an ' + n + ' Referent(en) wirklich senden?')) e.preventDefault();
            });
        }
    }

    /**
     * Utility: Debounce-Funktion
     */
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    /**
     * Auto-Save für Formulare (optional)
     */
    class FormAutoSave {
        constructor() {
            this.storageKey = 'referenten_form_autosave';
            this.init();
        }

        init() {
            const form = document.querySelector('.referenten-form');
            if (!form) return;

            // Lade gespeicherte Daten
            this.loadFormData(form);

            // Speichere bei Änderungen
            const saveData = debounce(() => this.saveFormData(form), 1000);

            form.querySelectorAll('input, textarea, select').forEach(field => {
                // Nicht bei Passwort-Feldern oder CSRF-Tokens
                if (field.type !== 'password' && field.name !== 'csrf_token') {
                    field.addEventListener('input', saveData);
                }
            });

            // Lösche bei Submit
            form.addEventListener('submit', () => this.clearFormData());
        }

        saveFormData(form) {
            const data = {};
            const formData = new FormData(form);

            for (let [key, value] of formData.entries()) {
                if (key !== 'csrf_token' && key !== 'steuer') {
                    data[key] = value;
                }
            }

            try {
                localStorage.setItem(this.storageKey, JSON.stringify(data));
            } catch (e) {
                console.warn('Auto-Save fehlgeschlagen:', e);
            }
        }

        loadFormData(form) {
            try {
                const savedData = localStorage.getItem(this.storageKey);
                if (!savedData) return;

                const data = JSON.parse(savedData);

                Object.entries(data).forEach(([key, value]) => {
                    const field = form.elements[key];
                    if (field && !field.value) {
                        field.value = value;
                    }
                });
            } catch (e) {
                console.warn('Auto-Load fehlgeschlagen:', e);
            }
        }

        clearFormData() {
            try {
                localStorage.removeItem(this.storageKey);
            } catch (e) {
                console.warn('Clear Auto-Save fehlgeschlagen:', e);
            }
        }
    }

    /**
     * Initialisierung
     */
    document.addEventListener('DOMContentLoaded', () => {
        // Initialisiere alle Komponenten
        const modalManager = new ModalManager();
        const vortragLoader = new VortragLoader(modalManager);
        const formValidator = new FormValidator();
        const characterCounter = new CharacterCounter();
        const smoothScroll = new SmoothScroll();
        const tableSort = new TableSort();
        const mailAuswahl = new MailAuswahl();
        // Auto-Save optional aktivieren
        // const formAutoSave = new FormAutoSave();

        console.log('MinD-Referentenliste initialisiert');
    });

})();


// Dark-Mode-Umschalter
document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('themeToggle');
    if (!btn) { return; }
    btn.addEventListener('click', function () {
        var an = document.documentElement.classList.toggle('dark-mode');
        try { localStorage.setItem('refDarkMode', an ? '1' : '0'); } catch (e) {}
    });
});
