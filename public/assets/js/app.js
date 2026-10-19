// Small progressive enhancements. The site works without JS.
(() => {
    'use strict';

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

    // Prevent double submit
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', () => {
            form.querySelectorAll('button[type="submit"]').forEach((b) => {
                setTimeout(() => { b.disabled = true; }, 0);
            });
        });
    });
})();
