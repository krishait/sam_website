// Small progressive enhancements. The site works without JS.
(() => {
    'use strict';
    document.documentElement.classList.add('js');

    // Dangerous admin actions ask first. Registered before every other submit handler,
    // so a "Cancel" stops the double-submit lock and AJAX handlers too.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (!window.confirm(form.dataset.confirm)) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        });
    });

    document.querySelectorAll('button[data-confirm-click]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            if (!window.confirm(btn.dataset.confirmClick)) e.preventDefault();
        });
    });

    // News editor: tiny tag buttons + preview
    const editor = document.querySelector('[data-editor]');
    if (editor) {
        const wrap = (open, close) => {
            const { selectionStart: s, selectionEnd: e2, value } = editor;
            editor.value = value.slice(0, s) + open + value.slice(s, e2) + close + value.slice(e2);
            editor.focus();
            editor.selectionStart = s + open.length;
            editor.selectionEnd = e2 + open.length;
        };
        document.querySelectorAll('[data-editor-bar] [data-wrap]').forEach((b) => {
            b.addEventListener('click', () => wrap(`<${b.dataset.wrap}>`, `</${b.dataset.wrap}>`));
        });
        document.querySelector('[data-editor-bar] [data-link]')?.addEventListener('click', () => {
            const href = window.prompt('https://');
            if (href && /^(https?:\/\/|\/(?!\/))/.test(href)) wrap(`<a href="${href.replace(/"/g, '&quot;')}">`, '</a>');
        });
        const box = document.querySelector('[data-preview-box]');
        document.querySelector('[data-preview]')?.addEventListener('click', () => {
            // Parsed without running anything: scripts and on* handlers are dropped (the server cleans it again on save).
            const doc = new DOMParser().parseFromString(editor.value, 'text/html');
            doc.querySelectorAll('script,style,iframe,object,embed').forEach((n) => n.remove());
            doc.querySelectorAll('*').forEach((n) => [...n.attributes].forEach((a) => { if (/^on/i.test(a.name)) n.removeAttribute(a.name); }));
            box.replaceChildren(...doc.body.childNodes);
            box.hidden = false;
        });
    }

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

    // ---------- Shop / inventory ----------

    // Item cards open in a sheet; the content is the same server-rendered page (?partial=1).
    const sheet = document.querySelector('[data-sheet]');
    if (sheet && typeof sheet.showModal === 'function') {
        const body = sheet.querySelector('[data-sheet-body]');
        sheet.querySelector('[data-sheet-close]').addEventListener('click', () => sheet.close());
        sheet.addEventListener('click', (e) => { if (e.target === sheet) sheet.close(); });
        document.querySelectorAll('a[data-modal]').forEach((link) => {
            link.addEventListener('click', async (e) => {
                if (e.ctrlKey || e.metaKey || e.shiftKey) return;
                e.preventDefault();
                body.innerHTML = '<p class="sheet__loading">…</p>';
                sheet.showModal();
                try {
                    const url = new URL(link.href);
                    url.searchParams.set('partial', '1');
                    const res = await fetch(url, { credentials: 'same-origin' });
                    if (!res.ok) throw new Error(String(res.status));
                    body.innerHTML = await res.text();
                    enhance(body);
                } catch (err) {
                    window.location.href = link.href; // fall back to the full page
                }
            });
        });
    }

    function enhance(root) {
        // +/- buttons around number inputs
        root.querySelectorAll('.stepper').forEach((st) => {
            const input = st.querySelector('input');
            st.querySelectorAll('[data-step]').forEach((b) => {
                b.addEventListener('click', () => {
                    const min = Number(input.min || 1);
                    const max = Number(input.max || 999999);
                    const v = Math.min(max, Math.max(min, (Number(input.value) || min) + Number(b.dataset.step)));
                    input.value = v;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                });
            });
        });

        // Live totals in the buy form
        root.querySelectorAll('[data-buy-form]').forEach((form) => {
            const price = Number(form.dataset.price);
            const perPack = Number(form.dataset.perPack);
            const packs = form.querySelector('[name="packs"]');
            const items = form.querySelector('[data-total-items]');
            const total = form.querySelector('[data-total-price]');
            const warn = form.querySelector('[data-no-funds]');
            const submit = form.querySelector('[type="submit"]');
            const update = () => {
                const n = Math.max(1, Number(packs.value) || 1);
                items.textContent = fmt.format(n * perPack).replace(/ /g, ' ');
                if (total) total.textContent = fmt.format(n * price).replace(/ /g, ' ');
                const cur = form.querySelector('[name="currency"]:checked');
                const short = cur ? Number(cur.dataset.balance) < n * price : false;
                if (warn) warn.hidden = !short;
                submit.disabled = short;
            };
            form.addEventListener('input', update);
            form.addEventListener('change', update);
            update();
        });

        // Refund preview in the sell form
        root.querySelectorAll('[data-sell-form]').forEach((form) => {
            const unit = Number(form.dataset.unit);
            const qty = form.querySelector('[name="qty"]');
            const out = form.querySelector('[data-refund]');
            form.addEventListener('input', () => {
                out.textContent = fmt.format(Math.floor(unit * Math.max(1, Number(qty.value) || 1))).replace(/ /g, ' ');
            });
        });

        // Sending to the game can take a few seconds: say so
        root.querySelectorAll('[data-send-form]').forEach((form) => {
            form.addEventListener('submit', () => {
                const b = form.querySelector('[type="submit"]');
                if (b.dataset.busyText) b.textContent = b.dataset.busyText;
                setTimeout(() => { b.disabled = true; }, 0);
            });
        });

        root.querySelectorAll('form').forEach((form) => {
            form.addEventListener('submit', () => {
                form.querySelectorAll('button[type="submit"]').forEach((b) => setTimeout(() => { b.disabled = true; }, 0));
            });
        });
    }
    // PayPal: quick amounts and live price in USD
    document.querySelectorAll('[data-paypal-form]').forEach((form) => {
        const price = Number(form.dataset.price);
        const input = form.querySelector('[name="coins"]');
        const out = form.querySelector('[data-usd]');
        const update = () => { out.textContent = '$' + (Math.max(0, Number(input.value) || 0) * price).toFixed(2); };
        form.querySelectorAll('[data-coins]').forEach((b) => b.addEventListener('click', () => { input.value = b.dataset.coins; update(); }));
        input.addEventListener('input', update);
    });

    // Strength meter / steppers on pages that are not item sheets
    document.querySelectorAll('.stepper').forEach((st) => { if (!st.closest('[data-sheet], .sheet-page')) enhance(st.parentElement); });

    // Telegram returns the signed login data in the URL fragment (#tgAuthResult=...),
    // which never reaches the server on its own: pass it on with the CSRF-protected form.
    const tgForm = document.querySelector('[data-tg-form]');
    if (tgForm) {
        const m = window.location.hash.match(/tgAuthResult=([A-Za-z0-9\-_=+/%]+)/);
        if (m) {
            tgForm.querySelector('[name="payload"]').value = decodeURIComponent(m[1]);
            history.replaceState(null, '', window.location.pathname + window.location.search);
            tgForm.submit();
        } else {
            const st = document.querySelector('[data-tg-status]');
            if (st) st.textContent = st.dataset.failed || '—';
        }
    }

    // Live countdowns (giveaway end)
    document.querySelectorAll('[data-countdown]').forEach((el) => {
        let left = Number(el.dataset.countdown);
        const tick = () => {
            if (left <= 0) return;
            left -= 1;
            const d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), mi = Math.floor(left % 3600 / 60), s = left % 60;
            el.textContent = `${d > 0 ? d + 'd ' : ''}${String(h).padStart(2, '0')}:${String(mi).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        };
        tick();
        setInterval(tick, 1000);
    });

    // Admin item editor: icon picker (the text field still works without JS) and live rarity preview
    const picker = document.querySelector('[data-icon-picker]');
    const iconInput = document.querySelector('[data-icon-input]');
    if (picker && iconInput) {
        const preview = document.querySelector('[data-icon-preview]');
        const search = picker.querySelector('[data-icon-search]');
        const count = picker.querySelector('[data-icon-count]');
        const buttons = [...picker.querySelectorAll('[data-icon]')];
        const filter = () => {
            const q = search.value.trim().toLowerCase();
            let n = 0;
            buttons.forEach((b) => {
                const show = q === '' || b.dataset.icon.toLowerCase().includes(q);
                b.hidden = !show;
                if (show) n += 1;
            });
            count.textContent = `${n} / ${buttons.length}`;
        };
        document.querySelector('[data-icon-picker-open]')?.addEventListener('click', () => {
            picker.showModal();
            search.focus();
            filter();
            picker.querySelector('.icon-grid__btn.is-active')?.scrollIntoView({ block: 'center' });
        });
        picker.querySelector('[data-icon-picker-close]')?.addEventListener('click', () => picker.close());
        picker.addEventListener('click', (e) => { if (e.target === picker) picker.close(); });
        search.addEventListener('input', filter);
        buttons.forEach((b) => b.addEventListener('click', () => {
            buttons.forEach((x) => x.classList.toggle('is-active', x === b));
            iconInput.value = b.dataset.icon;
            if (preview) preview.src = `/assets/${b.dataset.icon}`;
            picker.close();
        }));
        iconInput.addEventListener('change', () => {
            if (preview && /^(items|items_new)\/[\w\-.]+\.png$/.test(iconInput.value.trim())) preview.src = `/assets/${iconInput.value.trim()}`;
        });
    }
    const raritySelect = document.querySelector('[data-rarity-select]');
    raritySelect?.addEventListener('change', () => {
        const head = document.querySelector('.admin .product__head');
        if (head) head.className = `product__head rarity--${raritySelect.value}`;
    });

    // Full-page item views (no JS sheet) get the same behaviour.
    if (document.querySelector('.sheet-page')) enhance(document.querySelector('.sheet-page'));

    // Prevent double submit
    document.querySelectorAll('form:not([data-case-form])').forEach((form) => {
        form.addEventListener('submit', () => {
            form.querySelectorAll('button[type="submit"]').forEach((b) => {
                setTimeout(() => { b.disabled = true; }, 0);
            });
        });
    });
})();
