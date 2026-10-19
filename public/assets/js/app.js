// Small progressive enhancements. The site works without JS.
(() => {
    'use strict';
    document.documentElement.classList.add('js');

    // Mobile menu
    const toggle = document.querySelector('[data-nav-toggle]');
    const nav = document.querySelector('[data-nav]');
    if (toggle && nav) {
        toggle.addEventListener('click', () => {
            const open = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', String(open));
        });
    }

    // Close alerts
    document.querySelectorAll('[data-dismiss]').forEach((btn) => {
        btn.addEventListener('click', () => btn.closest('.alert')?.remove());
    });

    // Show / hide password
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = btn.parentElement.querySelector('input');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.classList.toggle('is-on', show);
        });
    });

    // Password strength hint
    const pass = document.querySelector('[data-password]');
    const meter = document.querySelector('[data-strength] span');
    if (pass && meter) {
        const colors = ['#ef6b6b', '#ef6b6b', '#f0b04a', '#a3d977', '#5fd08d'];
        pass.addEventListener('input', () => {
            const v = pass.value;
            let score = 0;
            if (v.length >= 8) score++;
            if (v.length >= 12) score++;
            if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
            if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) score++;
            meter.style.width = v ? `${Math.max(1, score) * 25}%` : '0';
            meter.style.background = colors[score];
        });
    }

    // Bonus server: save as soon as it is picked
    document.querySelectorAll('[data-autosubmit]').forEach((select) => {
        select.addEventListener('change', () => select.form.submit());
    });

    // Opening cases without a page reload (the forms also work without JS)
    const dialog = document.querySelector('[data-prize-dialog]');
    const fmt = new Intl.NumberFormat('uk-UA');
    document.querySelectorAll('[data-case-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            if (!dialog || typeof dialog.showModal !== 'function') return; // old browser: normal POST
            event.preventDefault();
            const card = form.closest('[data-case]');
            const button = form.querySelector('button');
            button.disabled = true;
            card.classList.add('is-opening');
            try {
                const [res] = await Promise.all([
                    fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    }),
                    new Promise((r) => setTimeout(r, 900)), // let the chest shake a little
                ]);
                const data = await res.json();
                if (!data.ok) throw new Error(data.error || 'Error');
                showPrize(data.prize);
                updateCard(card, button, data);
            } catch (err) {
                button.disabled = false;
                showError(err.message);
            } finally {
                card.classList.remove('is-opening');
            }
        });
    });

    function updateCard(card, button, data) {
        const count = card.querySelector('[data-case-count]');
        if (count && data.remaining !== null) count.textContent = data.remaining;
        const left = data.remaining === null ? 0 : data.remaining;
        button.disabled = left <= 0;
        if (left <= 0) card.classList.remove('is-ready');
        if (data.currency && data.balance !== null) {
            const el = document.querySelector(`[data-balance="${data.currency}"]`);
            if (el) el.textContent = fmt.format(data.balance).replace(/ /g, ' ');
        }
        if (data.type === 'vip') {
            // The cooldown text is rendered by the server: refresh once the prize window is closed.
            dialog.addEventListener('close', () => window.location.reload(), { once: true });
        }
    }

    function showPrize(prize) {
        dialog.className = `prize prize--${prize.rarity}`;
        dialog.querySelector('[data-prize-title]').textContent = prize.title;
        dialog.querySelector('[data-prize-subtitle]').textContent = prize.subtitle;
        const icon = dialog.querySelector('[data-prize-icon]');
        icon.textContent = '';
        if (prize.icon.startsWith('/assets/')) {
            const img = document.createElement('img');
            img.src = prize.icon;
            img.alt = '';
            icon.append(img);
        } else {
            icon.textContent = prize.icon === 'gold' ? '✦' : prize.icon === 'coins' ? '◉' : '❓';
        }
        dialog.showModal();
    }

    function showError(message) {
        const box = document.createElement('div');
        box.className = 'alert alert--error';
        box.setAttribute('role', 'alert');
        const text = document.createElement('span');
        text.textContent = message;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'alert__close';
        close.textContent = '×';
        close.addEventListener('click', () => box.remove());
        box.append(text, close);
        document.querySelector('#cases .case-grid')?.before(box);
    }

    // Prevent double submit
    document.querySelectorAll('form:not([data-case-form])').forEach((form) => {
        form.addEventListener('submit', () => {
            form.querySelectorAll('button[type="submit"]').forEach((b) => {
                setTimeout(() => { b.disabled = true; }, 0);
            });
        });
    });
})();
