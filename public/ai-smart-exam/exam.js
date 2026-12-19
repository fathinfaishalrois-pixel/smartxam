/* AI Smart Exam — exam room behaviour (page-specific, no dependencies)
   Preserves the existing server contract: answers[id], submit route, timer auto-submit. */
(() => {
    'use strict';

    const form = document.getElementById('exam-form');
    if (!form) return;

    const timer = document.getElementById('exam-timer');
    const timerValue = document.getElementById('timer-value');
    const cards = Array.from(document.querySelectorAll('[data-question-card]'));
    const navButtons = Array.from(document.querySelectorAll('.palette-btn'));
    const answerInputs = Array.from(document.querySelectorAll('[data-answer-input]'));
    const answeredCount = document.getElementById('answered-count');
    const answeredCountSide = document.getElementById('answered-count-side');
    const progress = document.getElementById('exam-progress');
    const progressBar = document.getElementById('exam-progress-bar');
    const progressSide = document.getElementById('exam-progress-side');
    const progressBarSide = document.getElementById('exam-progress-bar-side');
    const palette = document.querySelector('[data-palette]');
    const paletteToggle = document.querySelector('[data-palette-toggle]');
    const dialog = document.getElementById('submit-dialog');
    const confirmSubmit = document.querySelector('[data-confirm-submit]');
    const submitSummary = document.getElementById('submit-summary');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const examId = form.dataset.examId || 'default';
    const attemptId = form.dataset.attemptId || 'default';
    const flagKey = `aise.flags.${examId}.${attemptId}`;

    let remaining = Math.max(0, Number(timer?.dataset.seconds || 0));
    let submitting = false;
    let confirmed = false;
    let flagged = new Set();

    try {
        const stored = JSON.parse(window.localStorage.getItem(flagKey) || '[]');
        if (Array.isArray(stored)) flagged = new Set(stored.map(String));
    } catch (error) {
        flagged = new Set();
    }

    const persistFlags = () => {
        try {
            window.localStorage.setItem(flagKey, JSON.stringify([...flagged]));
        } catch (error) {
            /* storage may be unavailable; in-memory flags still work */
        }
    };

    const cardAnswered = (card) => {
        const inputs = Array.from(card.querySelectorAll('[data-answer-input]'));
        if (!inputs.length) return false;
        if (inputs[0].type === 'radio') return inputs.some((input) => input.checked);
        return inputs.some((input) => input.value.trim() !== '');
    };

    const unansweredCount = () => cards.filter((card) => !cardAnswered(card)).length;

    const paintFlags = () => {
        cards.forEach((card) => {
            const id = String(card.dataset.questionId);
            const on = flagged.has(id);
            card.querySelector('[data-flag]')?.setAttribute('aria-pressed', String(on));
            const nav = navButtons.find((button) => button.dataset.target === card.id);
            nav?.classList.toggle('is-flagged', on);
        });
    };

    const refreshProgress = () => {
        let answered = 0;
        cards.forEach((card) => {
            const done = cardAnswered(card);
            if (done) answered++;
            const nav = navButtons.find((button) => button.dataset.target === card.id);
            nav?.classList.toggle('is-answered', done);
            const badge = card.querySelector('[data-answered-badge]');
            if (badge) badge.hidden = !done;
        });

        const percent = cards.length ? Math.round((answered / cards.length) * 100) : 0;
        if (answeredCount) answeredCount.textContent = String(answered);
        if (answeredCountSide) answeredCountSide.textContent = String(answered);
        [progress, progressSide].forEach((el) => el?.setAttribute('aria-valuenow', String(answered)));
        if (progressBar) progressBar.style.width = `${percent}%`;
        if (progressBarSide) progressBarSide.style.width = `${percent}%`;

        if (submitSummary) {
            const left = cards.length - answered;
            submitSummary.textContent = left > 0
                ? `Masih ada ${left} dari ${cards.length} soal yang belum dijawab.`
                : `Semua ${cards.length} soal sudah dijawab.`;
        }
    };

    const setCurrent = (index) => {
        cards.forEach((card, i) => {
            const on = i === index;
            card.classList.toggle('is-active', on);
            if (on) card.setAttribute('aria-current', 'true');
            else card.removeAttribute('aria-current');
        });
        navButtons.forEach((button, i) => {
            const on = i === index;
            button.classList.toggle('is-current', on);
            if (on) button.setAttribute('aria-current', 'true');
            else button.removeAttribute('aria-current');
        });
    };

    const closePalette = () => {
        if (!palette?.classList.contains('is-open')) return;
        palette.classList.remove('is-open');
        paletteToggle?.setAttribute('aria-expanded', 'false');
    };

    const openQuestion = (index, shouldScroll = true) => {
        const target = cards[index];
        if (!target) return;
        setCurrent(index);
        if (shouldScroll) {
            target.scrollIntoView({
                behavior: reduceMotion.matches ? 'auto' : 'smooth',
                block: 'start',
            });
            target.focus({ preventScroll: true });
        }
        if (window.matchMedia('(max-width: 900px)').matches) closePalette();
    };

    navButtons.forEach((button, index) => {
        button.addEventListener('click', () => openQuestion(index));
    });
    document.querySelectorAll('[data-go-to]').forEach((button) => {
        button.addEventListener('click', () => openQuestion(Number(button.dataset.goTo)));
    });
    answerInputs.forEach((input) => {
        input.addEventListener(input.tagName === 'TEXTAREA' ? 'input' : 'change', refreshProgress);
    });

    document.querySelectorAll('[data-flag]').forEach((button) => {
        button.addEventListener('click', () => {
            const id = String(button.dataset.flag);
            if (flagged.has(id)) flagged.delete(id);
            else flagged.add(id);
            persistFlags();
            paintFlags();
            refreshProgress();
        });
    });

    paletteToggle?.addEventListener('click', () => {
        if (!palette) return;
        const open = !palette.classList.contains('is-open');
        palette.classList.toggle('is-open', open);
        paletteToggle.setAttribute('aria-expanded', String(open));
        if (open) palette.querySelector('.palette-btn')?.focus({ preventScroll: true });
    });

    const renderTimer = () => {
        const minutes = Math.floor(remaining / 60);
        const seconds = remaining % 60;
        if (timerValue) {
            timerValue.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
        }
        timer?.classList.toggle('is-urgent', remaining <= 300);
        timer?.setAttribute('aria-label', `Sisa waktu ${minutes} menit ${seconds} detik`);
    };

    const submitWithoutConfirm = () => {
        if (submitting) return;
        submitting = true;
        confirmed = true;
        form.submit();
    };

    form.addEventListener('submit', (event) => {
        if (confirmed) return;
        event.preventDefault();
        refreshProgress();
        if (dialog && typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            const left = unansweredCount();
            const message = left > 0
                ? `Masih ada ${left} soal yang belum dijawab. Tetap kumpulkan?`
                : 'Kumpulkan jawaban dan akhiri sesi ini?';
            if (window.confirm(message)) submitWithoutConfirm();
        }
    });

    confirmSubmit?.addEventListener('click', () => {
        if (dialog?.open) dialog.close();
        submitWithoutConfirm();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closePalette();
    });

    renderTimer();
    paintFlags();
    refreshProgress();
    if (cards.length) openQuestion(0, false);

    if (remaining <= 0) {
        submitWithoutConfirm();
        return;
    }

    const timerInterval = window.setInterval(() => {
        remaining = Math.max(0, remaining - 1);
        renderTimer();
        if (remaining <= 0) {
            window.clearInterval(timerInterval);
            submitWithoutConfirm();
        }
    }, 1000);
})();
