/* AI Smart Exam — shared vanilla JS (no dependencies)
   All initialisers are guarded so the same file is safe on every page. */
(() => {
    'use strict';

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    /* ---------- Mobile navigation ---------- */
    const shell = document.querySelector('[data-shell]');
    const navToggle = document.querySelector('[data-nav-toggle]');
    const navScrim = document.querySelector('[data-nav-scrim]');

    const setNav = (open) => {
        if (!shell) return;
        shell.classList.toggle('nav-open', open);
        navToggle?.setAttribute('aria-expanded', String(open));
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) {
            shell.querySelector('.sidebar .nav-link, .sidebar .logout-btn')?.focus({ preventScroll: true });
        } else {
            navToggle?.focus({ preventScroll: true });
        }
    };

    navToggle?.addEventListener('click', () => setNav(!shell?.classList.contains('nav-open')));
    navScrim?.addEventListener('click', () => setNav(false));
    shell?.querySelectorAll('.sidebar a, .sidebar button').forEach((el) => {
        el.addEventListener('click', () => {
            if (shell.classList.contains('nav-open')) setNav(false);
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && shell?.classList.contains('nav-open')) setNav(false);
    });
    window.matchMedia('(min-width: 1025px)').addEventListener('change', (event) => {
        if (event.matches && shell?.classList.contains('nav-open')) setNav(false);
    });

    /* ---------- Error summary focus ---------- */
    const errorSummary = document.querySelector('[data-error-summary]');
    if (errorSummary) {
        window.requestAnimationFrame(() => errorSummary.focus({ preventScroll: false }));
    }

    /* ---------- Dismissible alerts ---------- */
    document.querySelectorAll('[data-dismiss]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = button.closest('.alert');
            if (!target) return;
            target.style.opacity = '0';
            target.style.transform = 'translateY(-4px)';
            target.style.transition = 'opacity .16s ease, transform .16s ease';
            window.setTimeout(() => target.remove(), 170);
        });
    });

    /* ---------- Native dialogs ---------- */
    const closeDialog = (dialog) => {
        if (dialog?.open) dialog.close();
    };
    document.querySelectorAll('[data-dialog-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = document.getElementById(button.dataset.dialogOpen);
            if (dialog instanceof HTMLDialogElement) dialog.showModal();
        });
    });
    document.querySelectorAll('.dialog').forEach((dialog) => {
        dialog.querySelectorAll('[data-dialog-close]').forEach((button) => {
            button.addEventListener('click', () => closeDialog(dialog));
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) closeDialog(dialog);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && dialog.open) closeDialog(dialog);
        });
    });

    /* ---------- File dropzone + upload feedback ---------- */
    document.querySelectorAll('[data-dropzone]').forEach((zone) => {
        const input = zone.querySelector('input[type="file"]');
        if (!input) return;
        const title = zone.querySelector('[data-file-title]');
        const meta = zone.querySelector('[data-file-meta]');
        const error = zone.parentElement?.querySelector('[data-file-error]');
        const maxMb = Number(zone.dataset.maxMb || 15);
        const allowed = (zone.dataset.accept || '.pdf,.md,.markdown,.json').split(',');

        const setError = (message) => {
            if (!error) return;
            error.textContent = message;
            error.hidden = !message;
            zone.classList.toggle('invalid', Boolean(message));
        };

        const validate = (file) => {
            if (!file) return 'Pilih file terlebih dahulu.';
            const ext = `.${file.name.split('.').pop().toLowerCase()}`;
            if (!allowed.includes(ext)) return `Format ${ext} tidak didukung. Gunakan PDF, MD, Markdown, atau JSON.`;
            if (file.size > maxMb * 1024 * 1024) return `Ukuran file melebihi batas ${maxMb} MB.`;
            return '';
        };

        const showFile = (file) => {
            if (!file) return;
            const message = validate(file);
            if (message) {
                setError(message);
                input.value = '';
                return;
            }
            setError('');
            title.textContent = file.name;
            meta.textContent = `${(file.size / 1024 / 1024).toFixed(2)} MB · Siap diperiksa`;
            zone.classList.add('has-file');
        };

        input.addEventListener('change', () => showFile(input.files[0]));

        ['dragenter', 'dragover'].forEach((name) => {
            zone.addEventListener(name, (event) => {
                event.preventDefault();
                zone.classList.add('is-dragging');
            });
        });
        ['dragleave', 'drop'].forEach((name) => {
            zone.addEventListener(name, (event) => {
                event.preventDefault();
                zone.classList.remove('is-dragging');
            });
        });
        zone.addEventListener('drop', (event) => {
            const file = event.dataTransfer?.files?.[0];
            if (!file) return;
            try {
                const transfer = new DataTransfer();
                transfer.items.add(file);
                input.files = transfer.files;
            } catch (e) {
                setError('Browser tidak mendukung tarik-lepas. Gunakan tombol pilih file.');
                return;
            }
            showFile(file);
        });

        const form = zone.closest('form');
        form?.addEventListener('submit', (event) => {
            const message = validate(input.files[0]);
            if (message) {
                event.preventDefault();
                setError(message);
                input.focus();
                return;
            }
            const submit = form.querySelector('[data-submitting]');
            const bar = form.querySelector('[data-upload-progress]');
            if (submit) {
                submit.classList.add('is-loading');
                submit.setAttribute('aria-disabled', 'true');
                const label = submit.querySelector('[data-submit-label]');
                if (label) label.textContent = 'Membaca dokumen…';
            }
            if (bar) bar.hidden = false;
        });
    });

    /* ---------- Search + chip filtering ---------- */
    document.querySelectorAll('[data-filter-scope]').forEach((scope) => {
        const search = scope.querySelector('[data-search]');
        const items = Array.from(scope.querySelectorAll('[data-filter-item]'));
        const chips = Array.from(scope.querySelectorAll('[data-filter]'));
        const empty = scope.querySelector('[data-filter-empty]');
        const count = scope.querySelector('[data-result-count]');
        let active = 'all';

        const apply = () => {
            const query = (search?.value || '').trim().toLowerCase();
            let visible = 0;
            items.forEach((item) => {
                const matchChip = active === 'all' || item.dataset.status === active || (item.dataset.tags || '').split(',').includes(active);
                const text = (item.dataset.searchText || item.textContent || '').toLowerCase();
                const matchQuery = query === '' || text.includes(query);
                const show = matchChip && matchQuery;
                item.hidden = !show;
                if (show) visible++;
            });
            if (empty) empty.hidden = visible > 0;
            if (count) count.textContent = `${visible} dari ${items.length}`;
        };

        chips.forEach((chip) => {
            chip.addEventListener('click', () => {
                active = chip.dataset.filter;
                chips.forEach((item) => {
                    const on = item === chip;
                    item.classList.toggle('active', on);
                    item.setAttribute('aria-pressed', String(on));
                });
                apply();
            });
        });
        search?.addEventListener('input', apply);
        apply();
    });

    /* ---------- Password visibility toggles ---------- */
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.passwordToggle || '');
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute('aria-label', `${show ? 'Sembunyikan' : 'Tampilkan'} password`);
            const label = button.querySelector('[data-toggle-label]');
            if (label) label.textContent = show ? 'Sembunyikan' : 'Tampilkan';
        });
    });

    /* ---------- Duration presets ---------- */
    document.querySelectorAll('[data-duration]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = document.getElementById(button.dataset.durationTarget || 'duration_minutes');
            if (!target) return;
            target.value = button.dataset.duration;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            button.closest('.duration-presets')?.querySelectorAll('[data-duration]').forEach((item) => {
                item.classList.toggle('active', item === button);
            });
        });
    });

    /* ---------- Textarea counters ---------- */
    document.querySelectorAll('[data-counter]').forEach((textarea) => {
        const target = document.getElementById(textarea.dataset.counter);
        if (!target) return;
        const update = () => {
            const max = Number(textarea.getAttribute('maxlength') || 0);
            target.textContent = max
                ? `${textarea.value.length.toLocaleString('id-ID')} / ${max.toLocaleString('id-ID')} karakter`
                : `${textarea.value.length.toLocaleString('id-ID')} karakter`;
        };
        textarea.addEventListener('input', update);
        update();
    });

    /* ---------- Prevent double submits ---------- */
    document.querySelectorAll('form[data-once]').forEach((form) => {
        form.addEventListener('submit', () => {
            const submit = form.querySelector('[type="submit"]');
            if (!submit) return;
            window.setTimeout(() => {
                submit.classList.add('is-loading');
                submit.setAttribute('aria-disabled', 'true');
            }, 0);
        });
    });

    /* ---------- Smooth anchor focus for issue jumps ---------- */
    document.querySelectorAll('a[href^="#"]').forEach((link) => {
        link.addEventListener('click', () => {
            const id = link.getAttribute('href')?.slice(1);
            const target = id ? document.getElementById(id) : null;
            if (!target) return;
            target.setAttribute('tabindex', '-1');
            target.focus({ preventScroll: true });
        });
    });

    /* ---------- Respect reduced motion for smooth scrolling ---------- */
    if (reduceMotion.matches) {
        document.documentElement.style.scrollBehavior = 'auto';
    }
})();
