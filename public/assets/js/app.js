// Small progressive enhancements. The site works without JS.
(() => {
    'use strict';
    document.documentElement.classList.add('js');

    // Old links to a reward block of the cabinet (/cabinet#cases ...): the blocks are on «Бонуси» now.
    if (location.pathname === '/cabinet' && /^#(cases|holiday|birthday|pass|mod-reward|comeback|server-bonus|launch|launch-rewards|server-goals|promos)$/.test(location.hash)) {
        location.replace('/bonuses' + location.hash);
        return;
    }

    // Times in the visitor's own time zone and language (ltime() / tz_label() in helpers.php). The page carries
    // <time datetime="ISO" data-local="d.m.Y H:i"> with the server time as text; here it is rewritten through Intl
    // (only the parts the format has: d m Y, D = weekday, H:i), and [data-tz] gets the zone name ("GMT+2", "CET" ...).
    // Without JS the server time and «за часом сервера» stay. Content loaded later (chat, notifications, tabs) too.
    const pageLang = document.documentElement.lang || undefined;
    const localOpts = (f) => {
        const o = {};
        if (f.includes('d')) o.day = '2-digit';
        if (f.includes('m')) o.month = '2-digit';
        if (f.includes('Y')) o.year = 'numeric';
        if (f.includes('D')) o.weekday = 'short';
        if (f.includes('H')) { o.hour = '2-digit'; o.minute = '2-digit'; o.hourCycle = 'h23'; }
        return o;
    };
    const zoneName = (() => {
        try {
            return new Intl.DateTimeFormat(pageLang, { timeZoneName: 'short' }).formatToParts(new Date()).find((p) => p.type === 'timeZoneName')?.value || '';
        } catch (e) { return ''; }
    })();
    const localTimes = (root) => {
        root.querySelectorAll?.('time[data-local]:not([data-done])').forEach((el) => {
            const d = new Date(el.getAttribute('datetime'));
            el.dataset.done = '1';
            if (Number.isNaN(d.getTime())) return;
            try {
                el.textContent = new Intl.DateTimeFormat(pageLang, localOpts(el.dataset.local)).format(d);
                if (zoneName) el.title = zoneName;
            } catch (e) { /* the server text stays */ }
        });
        if (zoneName) root.querySelectorAll?.('[data-tz]:not([data-done])').forEach((el) => { el.dataset.done = '1'; el.textContent = zoneName; });
    };
    localTimes(document);
    if ('MutationObserver' in window) {
        new MutationObserver((list) => list.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType === 1) localTimes(n.parentNode || n); })))
            .observe(document.documentElement, { childList: true, subtree: true });
    }

    // Page-to-page cross-fade (@view-transition in app.css): a skipped transition (fast clicks, resize) is normal,
    // so its rejected promises are not reported as errors.
    const quietTransition = (e) => {
        const vt = e.viewTransition;
        if (vt) [vt.ready, vt.finished, vt.updateCallbackDone].forEach((p) => p?.catch(() => {}));
    };
    window.addEventListener('pageswap', quietTransition);
    window.addEventListener('pagereveal', quietTransition);

    // Small per-user preferences in this browser (keyed by user id, so a shared browser does not mix accounts).
    const uid = document.body.dataset.uid || '';
    const pref = {
        get(key) { try { return uid ? window.localStorage.getItem(`sam3:${uid}:${key}`) : null; } catch { return null; } },
        set(key, value) { try { if (uid) window.localStorage.setItem(`sam3:${uid}:${key}`, value); } catch { /* storage off: nothing to remember */ } },
    };
    // The character items are sent to: the last one chosen is preselected next time, if it is still on the list.
    function rememberCharacter(root) {
        root.querySelectorAll('select[name="character"]').forEach((sel) => {
            if (sel.dataset.remembered) return;
            sel.dataset.remembered = '1';
            const saved = pref.get('character');
            // Values are "<server>:<id>"; older saves hold the bare id.
            const hit = saved && [...sel.options].find((o) => o.value === saved || o.value.endsWith(`:${saved}`));
            // The main character (Кабінет → Головний персонаж) comes preselected from the server and wins.
            const mainSet = [...sel.options].some((o) => o.defaultSelected && o.value !== '');
            if (hit && !mainSet) sel.value = hit.value;
            const save = () => { if (sel.value) pref.set('character', sel.value); };
            sel.addEventListener('change', save);
            sel.form?.addEventListener('submit', save);
        });
    }
    rememberCharacter(document);

    // Back to top: only on long pages, once about a screen has been scrolled.
    const toTop = document.querySelector('[data-to-top]');
    if (toTop) {
        let shown = false;
        const check = () => {
            const long = document.documentElement.scrollHeight > window.innerHeight * 2;
            const show = long && window.scrollY > window.innerHeight * 0.9;
            if (show === shown) return;
            shown = show;
            if (show) {
                toTop.hidden = false;
                requestAnimationFrame(() => toTop.classList.add('is-shown'));
            } else {
                toTop.classList.remove('is-shown');
                toTop.hidden = true;
            }
        };
        let ticking = false;
        window.addEventListener('scroll', () => {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(() => { ticking = false; check(); });
        }, { passive: true });
        window.addEventListener('resize', check, { passive: true });
        toTop.addEventListener('click', () => {
            const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
        });
        check();
    }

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

    // Admin → player → inventory: the confirmation names the new count the admin typed (set) or the whole stack (destroy).
    // The click comes before the submit, so the form's data-confirm read above is already the right text.
    document.querySelectorAll('form[data-inv-form]').forEach((form) => {
        form.querySelectorAll('button[name="do"]').forEach((b) => b.addEventListener('click', () => {
            const to = form.querySelector('[name="quantity"]').value;
            form.dataset.confirm = b.value === 'destroy' ? form.dataset.confirmDestroy : form.dataset.confirmSet.replace(':to', to);
        }));
    });

    document.querySelectorAll('button[data-confirm-click]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            if (!window.confirm(btn.dataset.confirmClick)) e.preventDefault();
        });
    });

    // "Tick all" boxes: data-check-all="<group>" toggles the enabled boxes with data-check="<group>".
    document.querySelectorAll('input[data-check-all]').forEach((all) => {
        all.addEventListener('change', () => {
            document.querySelectorAll(`input[data-check="${all.dataset.checkAll}"]:not(:disabled)`).forEach((b) => { b.checked = all.checked; });
        });
    });

    // Long tick lists (Admin → Re-send): the ticked values go as one field, so PHP's max_input_vars never cuts the POST.
    document.querySelectorAll('form[data-pack-keys]').forEach((form) => {
        form.addEventListener('submit', () => {
            const boxes = [...form.querySelectorAll('input[name="keys[]"]')];
            form.querySelector('input[name="keys_list"]').value = boxes.filter((b) => b.checked).map((b) => b.value).join(',');
            boxes.forEach((b) => b.removeAttribute('name'));
        });
        // "Selected: N rows / M letters" in the send bar.
        const count = form.querySelector('[data-resend-count]');
        if (count) {
            const update = () => {
                const on = [...form.querySelectorAll('input[name="keys[]"]:checked')];
                const letters = on.reduce((s, b) => s + (+b.dataset.letters || 0), 0);
                count.textContent = count.dataset.template.replace(':rows', on.length).replace(':letters', letters);
            };
            form.addEventListener('change', update);
            update();
        }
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
    // Screenshot viewer: opens on the same page, arrows / keys / swipe to go through all pictures
    const lb = document.querySelector('[data-lightbox-dialog]');
    if (lb && typeof lb.showModal === 'function') {
        const links = [...document.querySelectorAll('[data-lightbox-group] [data-lightbox]')];
        const img = lb.querySelector('[data-lb-img]');
        const count = lb.querySelector('[data-lb-count]');
        let i = 0;
        const show = (n) => {
            i = (n + links.length) % links.length;
            img.src = links[i].href;
            img.alt = links[i].querySelector('img')?.alt || '';
            count.textContent = `${i + 1} / ${links.length}`;
        };
        links.forEach((a, n) => a.addEventListener('click', (e) => { e.preventDefault(); show(n); lb.showModal(); }));
        lb.querySelector('[data-lb-prev]').addEventListener('click', () => show(i - 1));
        lb.querySelector('[data-lb-next]').addEventListener('click', () => show(i + 1));
        lb.querySelector('[data-lb-close]').addEventListener('click', () => lb.close());
        lb.addEventListener('click', (e) => { if (e.target === lb) lb.close(); });
        lb.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowLeft') show(i - 1);
            if (e.key === 'ArrowRight') show(i + 1);
        });
        let x0 = null;
        lb.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
        lb.addEventListener('touchend', (e) => {
            if (x0 === null) return;
            const dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 40) show(i + (dx < 0 ? 1 : -1));
            x0 = null;
        });
    }

    // Trailer: the YouTube player is loaded only after a click (no Google requests before that)
    document.querySelectorAll('[data-trailer]').forEach((box) => {
        box.querySelector('[data-trailer-play]')?.addEventListener('click', (e) => {
            e.preventDefault();
            const f = document.createElement('iframe');
            f.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(box.dataset.trailer)}?autoplay=1&rel=0`;
            f.title = 'YouTube';
            f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
            f.allowFullscreen = true;
            f.className = 'trailer__frame';
            box.textContent = '';
            box.append(f);
        });
    });

    // Cabinet characters: refreshed from the game servers in the background (the page itself never waits for them)
    const charSection = document.querySelector('[data-char-section]');
    if (charSection) {
        const syncChars = async (auto) => {
            const form = charSection.querySelector('[data-char-sync]');
            if (!form) return;
            const btn = form.querySelector('button');
            const body = new FormData(form);
            if (auto) body.append('auto', '1');
            btn.disabled = true;
            btn.classList.add('is-busy');
            try {
                const r = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const data = r.ok ? await r.json() : null;
                if (data && data.html) {
                    charSection.innerHTML = data.html;
                    wire();
                }
                const status = charSection.querySelector('[data-char-status]');
                if (data && data.message && status) { status.textContent = data.message; status.hidden = false; }
            } finally {
                const b = charSection.querySelector('[data-char-sync] button');
                if (b) { b.disabled = false; b.classList.remove('is-busy'); }
            }
        };
        const wire = () => {
            charSection.querySelector('[data-char-sync]')?.addEventListener('submit', (e) => { e.preventDefault(); syncChars(false); });
            charSection.querySelectorAll('form[data-confirm]').forEach((f) => f.addEventListener('submit', (e) => {
                if (!window.confirm(f.dataset.confirm)) e.preventDefault();
            }));
        };
        charSection.querySelector('[data-char-sync]')?.addEventListener('submit', (e) => { e.preventDefault(); syncChars(false); });
        syncChars(true);
    }

    // Copy a promo code
    document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = '✔'; } catch { /* no clipboard: the code is visible anyway */ }
    }));

    // Cookie notice: accept without leaving the page
    document.querySelector('[data-cookie-form]')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const f = e.currentTarget;
        await fetch(f.action, { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => null);
        document.querySelector('[data-cookie-bar]')?.remove();
    });

    // Close the menu dropdown when clicking elsewhere
    document.addEventListener('click', (e) => {
        document.querySelectorAll('[data-nav-drop][open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
    });

    // Close alerts
    document.querySelectorAll('[data-dismiss]').forEach((btn) => {
        btn.addEventListener('click', () => btn.closest('.alert')?.remove());
    });

    // Shop cards: price on one line. When it does not fit, the struck-out old price gets smaller, then short (1,2к),
    // then goes (the −N% badge still says it); the actual price is never touched. The full old price stays in its title.
    const fitPrices = () => document.querySelectorAll('.item__price .item__old').forEach((old) => {
        const box = old.parentElement;
        old.hidden = false;
        old.classList.remove('is-small');
        old.textContent = old.title;
        const over = () => box.scrollWidth > box.clientWidth + 1;
        if (over()) old.classList.add('is-small');
        if (over()) old.textContent = old.dataset.short;
        if (over()) old.hidden = true;
    });
    if (document.querySelector('.item__old')) {
        fitPrices();
        let fitTimer;
        window.addEventListener('resize', () => { clearTimeout(fitTimer); fitTimer = setTimeout(fitPrices, 150); });
    }

    // ---------- Notifications: pop-up toasts with a short sound, the bell with the history, polling for new ones ----------
    const toastBox = document.querySelector('[data-toasts]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const soundOn = () => pref.get('sound') !== '0';
    let audio = null;
    // A tone made with WebAudio (no sound file). Browsers only allow it once the visitor has interacted with the site;
    // when the page may not play sound yet, it simply stays silent.
    const beep = (type) => {
        if (!soundOn()) return;
        try {
            audio ??= new (window.AudioContext || window.webkitAudioContext)();
            if (audio.state === 'suspended') audio.resume().catch(() => {});
            if (audio.state !== 'running') return;
            const notes = type === 'error' ? [330, 220] : type === 'warn' ? [440, 392] : [660, 880];
            notes.forEach((hz, i) => {
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                const at = audio.currentTime + i * 0.12;
                osc.type = 'sine';
                osc.frequency.value = hz;
                gain.gain.setValueAtTime(0.0001, at);
                gain.gain.exponentialRampToValueAtTime(0.12, at + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.16);
                osc.connect(gain).connect(audio.destination);
                osc.start(at);
                osc.stop(at + 0.18);
            });
        } catch { /* no audio: fine */ }
    };
    // The first click or key on the page unlocks the sound for the toasts that come later (polling).
    const unlockAudio = () => {
        try { audio ??= new (window.AudioContext || window.webkitAudioContext)(); audio.resume().catch(() => {}); } catch { /* none */ }
    };
    document.addEventListener('pointerdown', unlockAudio, { once: true });
    document.addEventListener('keydown', unlockAudio, { once: true });

    const armToast = (el) => {
        const type = el.dataset.toast || 'info';
        // Errors stay until closed; the rest go after 5 s (7 s for warnings), not while the pointer is over them.
        const life = type === 'error' ? 0 : type === 'warn' ? 7000 : 5000;
        let timer = null;
        const hide = () => {
            el.classList.add('is-leaving');
            setTimeout(() => el.remove(), reduceMotion ? 0 : 250);
        };
        const start = () => { if (life) timer = setTimeout(hide, life); };
        el.addEventListener('mouseenter', () => clearTimeout(timer));
        el.addEventListener('mouseleave', start);
        el.querySelector('[data-dismiss]')?.addEventListener('click', hide);
        start();
    };
    const showToast = (t) => {
        if (!toastBox) return;
        const el = document.createElement('div');
        el.className = `alert alert--${t.type} toast`;
        el.dataset.toast = t.type;
        el.setAttribute('role', t.type === 'error' ? 'alert' : 'status');
        const text = document.createElement('span');
        if (t.link) {
            const a = document.createElement('a');
            a.href = t.link;
            a.textContent = t.message;
            text.append(a);
        } else {
            text.textContent = t.message;
        }
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'alert__close';
        close.dataset.dismiss = '';
        close.setAttribute('aria-label', '×');
        close.textContent = '×';
        el.append(text, close);
        toastBox.append(el);
        armToast(el);
        beep(t.type);
    };
    const pageToasts = [...document.querySelectorAll('[data-toast]')];
    pageToasts.forEach(armToast);
    if (pageToasts.length) beep(pageToasts.some((t) => t.dataset.toast === 'error') ? 'error' : pageToasts[0].dataset.toast);

    const bell = document.querySelector('[data-bell]');
    const bellCount = document.querySelector('[data-bell-count]');
    const notifDialog = document.querySelector('[data-notif-dialog]');
    const setCount = (n) => {
        if (!bellCount) return;
        bellCount.textContent = n > 99 ? '99+' : String(n);
        bellCount.hidden = n < 1;
    };
    const csrf = () => document.querySelector('input[name="_csrf"]')?.value || '';
    const post = (url, data = {}) => {
        const body = new FormData();
        body.append('_csrf', csrf());
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        return fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    };
    if (bell && notifDialog) {
        const list = notifDialog.querySelector('[data-notif-list]');
        const sound = notifDialog.querySelector('[data-notif-sound]');
        sound.checked = soundOn();
        sound.addEventListener('change', () => { pref.set('sound', sound.checked ? '1' : '0'); if (sound.checked) { unlockAudio(); beep('success'); } });
        const load = async (before = 0) => {
            const r = await fetch(`/notifications${before ? `?before=${before}` : ''}`, { credentials: 'same-origin' });
            const html = r.ok ? await r.text() : '';
            if (!before) list.innerHTML = html;
            else { list.querySelector('[data-notif-more]')?.remove(); list.insertAdjacentHTML('beforeend', html); }
        };
        list.addEventListener('click', (e) => {
            const more = e.target.closest('[data-notif-more]');
            if (more) { load(Number(more.dataset.notifMore)); return; }
            const del = e.target.closest('[data-notif-del]');
            if (del) {
                const row = del.closest('[data-notif]');
                post('/notifications/delete', { id: row.dataset.notif });
                row.remove();
            }
        });
        bell.addEventListener('click', async () => {
            notifDialog.showModal();
            await load();
            // Opening the list marks everything read (the highlight stays until the next opening).
            post('/notifications/read');
            setCount(0);
        });
        notifDialog.querySelector('[data-notif-close]').addEventListener('click', () => notifDialog.close());
        notifDialog.addEventListener('click', (e) => { if (e.target === notifDialog) notifDialog.close(); });
        const clear = notifDialog.querySelector('[data-notif-clear]');
        clear.addEventListener('click', async () => {
            if (!window.confirm(clear.dataset.confirmText)) return;
            await post('/notifications/clear');
            await load();
            setCount(0);
        });

        // New background notifications (top-up credited, giveaway win, ...): a light poll while the tab is visible.
        let last = Date.now();
        const poll = async () => {
            if (document.hidden) return;
            last = Date.now();
            try {
                const r = await fetch('/notifications/poll', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!r.ok) return;
                const data = await r.json();
                setCount(data.unread || 0);
                (data.toasts || []).forEach(showToast);
            } catch { /* offline: next time */ }
        };
        setInterval(poll, 45000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden && Date.now() - last > 45000) poll(); });
    }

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
    // 272к, 1,2М like number_short() in PHP (the top bar balances).
    const shortNum = (n) => {
        const lang = document.documentElement.lang || 'uk';
        const [k, m, dec] = lang.startsWith('en') ? ['k', 'M', '.'] : ['к', 'М', ','];
        const f = (v, s) => (v < 10 ? String(Math.round(v * 10) / 10).replace('.', dec) : String(Math.floor(v))) + s;
        return n >= 1e6 ? f(n / 1e6, m) : n >= 1e3 ? f(n / 1e3, k) : String(n);
    };

    // Character page: gold and diamonds (owner and staff), asked after the page is shown.
    const wallet = document.querySelector('[data-wallet]');
    if (wallet) {
        const fail = () => wallet.querySelectorAll('[data-w]').forEach((d) => { d.textContent = '—'; d.title = wallet.dataset.noAnswer; });
        fetch(wallet.dataset.wallet, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => r.json())
            .then((data) => {
                if (!data.ok || !data.wallet) return fail();
                wallet.querySelectorAll('[data-w]').forEach((d) => { d.textContent = fmt.format(data.wallet[d.dataset.w] ?? 0).replace(/ /g, ' '); });
            })
            .catch(fail);
    }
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
                    new Promise((r) => setTimeout(r, form.dataset.caseMany ? 1500 : 900)), // let the chest shake a little
                ]);
                const data = await res.json();
                if (!data.ok) throw new Error(data.error || 'Error');
                if (data.prizes) {
                    showPrizes(data.prizes, form, data.remaining);
                } else {
                    showPrize(data.prize);
                    offerAgain(form, data.remaining);
                }
                updateCard(card, button, data);
            } catch (err) {
                button.disabled = false;
                showError(err.message);
            } finally {
                card.classList.remove('is-opening');
            }
        });
        // The chest picture opens it too: a click on the button, so the same lock applies (a disabled button
        // ignores clicks, and the button is disabled as soon as opening starts).
        form.closest('[data-case]')?.querySelector('.case__chest')?.addEventListener('click', () => {
            form.querySelector('button[type="submit"]')?.click();
        });
    });

    function updateCard(card, button, data) {
        const count = card.querySelector('[data-case-count]');
        if (count && data.remaining !== null) count.textContent = data.remaining;
        const left = data.remaining === null ? 0 : data.remaining;
        button.disabled = left <= 0;
        // The «×10» form: only while there are at least that many (both buttons follow the same count).
        card.querySelectorAll('[data-case-form]').forEach((f) => {
            const need = Number(f.dataset.caseMany || 1);
            const b = f.querySelector('button[type="submit"]');
            if (b) b.disabled = left < need;
            if (f.dataset.caseMany) f.hidden = left < need;
        });
        if (left <= 0) card.classList.remove('is-ready');
        if (data.currency && data.balance !== null) {
            document.querySelectorAll(`[data-balance="${data.currency}"]`).forEach((el) => {
                el.textContent = el.hasAttribute('data-short') ? shortNum(data.balance) : fmt.format(data.balance).replace(/ /g, ' ');
            });
        }
        if (data.type === 'vip') {
            // The cooldown text is rendered by the server: refresh once the prize window is closed.
            dialog.addEventListener('close', () => window.location.reload(), { once: true });
        }
    }

    // "Open another" in the prize window: same form, same flow, only while that chest still has charges.
    const again = dialog?.querySelector('[data-prize-again]');
    let againForm = null;
    function offerAgain(form, remaining) {
        if (!again) return;
        const left = remaining === null ? 0 : remaining;
        againForm = left > 0 ? form : null;
        again.hidden = left <= 0;
        again.disabled = false;
        const n = again.querySelector('[data-prize-again-count]');
        if (n) n.textContent = left;
    }
    again?.addEventListener('click', () => {
        if (!againForm) return;
        const form = againForm;
        againForm = null;
        again.disabled = true;
        dialog.close();
        form.requestSubmit();
    });

    // Mystery ×10: all prizes in one window, revealed one after another (CSS delays by position).
    const many = document.querySelector('[data-prize-many]');
    const manyAgain = many?.querySelector('[data-prize-again]');
    let manyForm = null;
    function prizeIcon(prize) {
        const box = document.createElement('span');
        box.className = 'prize-many__icon';
        if (prize.icon.startsWith('/assets/')) {
            const img = document.createElement('img');
            img.src = prize.icon;
            img.alt = '';
            box.append(img);
        } else {
            box.textContent = prize.icon === 'gold' ? '✦' : prize.icon === 'coins' ? '◉' : '❓';
        }
        return box;
    }
    function showPrizes(prizes, form, remaining) {
        if (!many || typeof many.showModal !== 'function') return;
        const list = many.querySelector('[data-prize-list]');
        list.textContent = '';
        prizes.forEach((p) => {
            const li = document.createElement('li');
            li.className = `prize-many__item prize--${p.rarity}`;
            const name = document.createElement('span');
            name.className = 'prize-many__name';
            name.textContent = p.title;
            li.append(prizeIcon(p), name);
            list.append(li);
        });
        const need = Number(form.dataset.caseMany || 10);
        const left = remaining === null ? 0 : remaining;
        manyForm = left >= need ? form : null;
        if (manyAgain) {
            manyAgain.hidden = left < need;
            manyAgain.disabled = false;
            const n = manyAgain.querySelector('[data-prize-again-count]');
            if (n) n.textContent = left;
        }
        if (many.open) many.close();
        many.classList.remove('is-revealed');
        void many.offsetWidth;
        many.showModal();
        many.classList.add('is-revealed');
        many.querySelector('button[data-prize-close]:not(.sheet__close)')?.focus({ preventScroll: true });
    }
    if (many) {
        many.querySelectorAll('[data-prize-close]').forEach((b) => b.addEventListener('click', () => many.close()));
        many.addEventListener('click', (e) => {
            const r = many.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) many.close();
        });
        manyAgain?.addEventListener('click', () => {
            if (!manyForm) return;
            const form = manyForm;
            manyForm = null;
            manyAgain.disabled = true;
            many.close();
            form.requestSubmit();
        });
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
        if (dialog.open) dialog.close();
        // Restart the reveal animation every time.
        dialog.classList.remove('is-revealed');
        void dialog.offsetWidth;
        dialog.showModal();
        dialog.classList.add('is-revealed');
        dialog.querySelector('button[data-prize-close]:not(.sheet__close)')?.focus({ preventScroll: true });
    }
    if (dialog) {
        dialog.querySelectorAll('[data-prize-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
        // A click on the dark backdrop (outside the window) closes it too; Esc works natively.
        dialog.addEventListener('click', (e) => {
            const r = dialog.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
        });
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

    // ---------- Rules / Privacy / About in a modal (footer, registration form); the links are real pages too ----------
    const infoDialog = document.querySelector('[data-info-dialog]');
    if (infoDialog && typeof infoDialog.showModal === 'function') {
        const infoBody = infoDialog.querySelector('[data-info-body]');
        infoDialog.querySelector('[data-info-close]').addEventListener('click', () => infoDialog.close());
        infoDialog.addEventListener('click', (e) => { if (e.target === infoDialog) infoDialog.close(); });
        document.addEventListener('click', async (e) => {
            // Info pages and players' mini profiles (a[data-profile]) share this modal.
            const link = e.target.closest('a[data-info], a[data-profile]');
            if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            infoBody.innerHTML = '<p class="sheet__loading">…</p>';
            infoDialog.classList.toggle('info-dialog--profile', link.hasAttribute('data-profile'));
            if (!infoDialog.open) infoDialog.showModal();
            try {
                const url = new URL(link.href);
                url.searchParams.set('partial', '1');
                const r = await fetch(url, { credentials: 'same-origin' });
                if (!r.ok) throw new Error(String(r.status));
                infoBody.innerHTML = await r.text();
                infoDialog.scrollTop = 0;
            } catch {
                window.location.href = link.href;
            }
        });
    }

    // VIP rewards: the pressed "Claim" says it is sending (items may go on to a character)
    document.querySelector('[data-vip-claim]')?.addEventListener('submit', (e) => {
        if (e.submitter?.dataset.busyText) e.submitter.textContent = e.submitter.dataset.busyText;
    });

    // ---------- Admin → VIP: "fill" helper and one-field submit ----------
    const vipForm = document.querySelector('[data-vip-form]');
    if (vipForm) {
        const rows = [...vipForm.querySelectorAll('[data-vip-row]')];
        const num = (sel) => Number(vipForm.querySelector(sel).value);
        // Levels from..100: totals keep growing by the step (each step growth% bigger than the last), discounts rise
        // evenly from the level before to the target at level 100. Levels below "from" are not touched.
        vipForm.querySelector('[data-vip-fill]').addEventListener('click', () => {
            const from = Math.min(rows.length, Math.max(1, Math.round(num('[data-fill-from]'))));
            const step = Math.max(1, num('[data-fill-step]'));
            const growth = Math.max(0, num('[data-fill-growth]')) / 100;
            const target = Math.min(95, Math.max(0, Math.round(num('[data-fill-discount]'))));
            const prev = rows[from - 2];
            let at = prev ? Number(prev.querySelector('[data-vip-at]').value) || 0 : 0;
            const startDiscount = prev ? Number(prev.querySelector('[data-vip-discount]').value) || 0 : 0;
            const n = rows.length - from + 1;
            // Weekly chest: per level × level, at most the cap; only empty fields (saved values stay).
            const chestPer = vipForm.querySelector('[data-fill-chest]').value.trim();
            const chestCap = vipForm.querySelector('[data-fill-chest-cap]').value.trim();
            rows.slice(from - 1).forEach((row, k) => {
                at += Math.round(step * (1 + growth) ** k);
                row.querySelector('[data-vip-at]').value = at;
                row.querySelector('[data-vip-discount]').value = Math.round(startDiscount + (target - startDiscount) * (k + 1) / n);
                const chest = row.querySelector('[data-vip-chest]');
                if ((chestPer !== '' || chestCap !== '') && chest.value === '') {
                    const per = chestPer !== '' ? Number(chestPer) : Number(chest.placeholder) / (from + k);
                    chest.value = Math.round(chestCap !== '' ? Math.min(per * (from + k), Number(chestCap)) : per * (from + k));
                }
            });
        });
        // ~1 100 fields are more than PHP's default max_input_vars (1 000): send them as one JSON field instead.
        vipForm.addEventListener('submit', () => {
            const data = {};
            vipForm.querySelectorAll('[name^="levels["]').forEach((f) => {
                const path = f.name.split(/[[\]]+/).filter(Boolean);
                let node = data;
                path.slice(0, -1).forEach((key) => { node = node[key] ??= {}; });
                node[path[path.length - 1]] = f.value;
                f.disabled = true;
            });
            const out = { levels: Object.keys(data.levels || {}).sort((a, b) => a - b).map((i) => {
                const l = data.levels[i];
                return { ...l, rewards: Object.keys(l.rewards || {}).sort((a, b) => a - b).map((k) => l.rewards[k]) };
            }) };
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'payload';
            hidden.value = JSON.stringify(out);
            vipForm.append(hidden);
        });
    }

    // ---------- Admin → battle pass: "random rewards" fills the form (nothing is saved until "Save") ----------
    const bpForm = document.querySelector('[data-bp-form]');
    // Admin → Бойовий пропуск / VIP: reward autofill with settings (partials/reward_fill.php). Coins grow by a step and a
    // percentage per level, items of the chosen rarities every N levels, premium every N levels; the battle pass's paid
    // track is the free one × a multiplier with its own rarities. Nothing is saved until the form is.
    document.querySelectorAll('[data-reward-fill]').forEach((panel) => {
        const form = panel.closest('form');
        const scope = panel.dataset.rewardFill;
        const key = 'sam.rfill.' + scope;
        const ps = [...panel.querySelectorAll('[data-p]')];
        try { // the last settings of this browser
            const saved = JSON.parse(localStorage.getItem(key) || 'null');
            if (saved) ps.forEach((el) => {
                if (el.type === 'checkbox' && el.value !== 'on') el.checked = (saved[el.dataset.p] || []).includes(el.value);
                else if (el.type === 'checkbox') el.checked = !!saved[el.dataset.p];
                else if (saved[el.dataset.p] !== undefined) el.value = saved[el.dataset.p];
            });
        } catch (err) { /* no storage */ }
        const read = () => {
            const o = {};
            ps.forEach((el) => {
                if (el.type === 'checkbox' && el.value !== 'on') { (o[el.dataset.p] ??= []); if (el.checked) o[el.dataset.p].push(el.value); }
                else if (el.type === 'checkbox') o[el.dataset.p] = el.checked;
                else o[el.dataset.p] = el.type === 'number' ? Number(el.value) : el.value;
            });
            return o;
        };
        const listId = scope === 'bp' ? 'bp-items' : 'vip-items';
        const items = [...document.querySelectorAll(`#${listId} option:not([data-hidden])`)].map((o) => ({ id: o.value, rarity: o.dataset.rarity || 'common' }));
        const pool = (rars) => items.filter((it) => (rars || []).includes(it.rarity));
        const pick = (list) => list[Math.floor(Math.random() * list.length)];
        const round = (n) => (n >= 100 ? Math.round(n / 10) * 10 : Math.max(1, Math.round(n)));
        const field = (name) => form.querySelector(`[name="${name}"]`);
        const isEmpty = (base) => !field(`${base}[type]`) || field(`${base}[type]`).value === 'none';
        const set = (base, type, amount, item) => {
            if (!field(`${base}[type]`)) return;
            field(`${base}[type]`).value = type;
            field(`${base}[amount]`).value = amount ?? '';
            field(`${base}[item]`).value = item ?? '';
        };
        panel.querySelector('[data-rf-run]').addEventListener('click', () => {
            const p = read();
            try { localStorage.setItem(key, JSON.stringify(p)); } catch (err) { /* no storage */ }
            const rows = Number(panel.dataset.rows);
            const from = Math.max(1, Math.min(rows, p.from || 1));
            const to = Math.max(from, Math.min(rows, p.to || rows));
            const coins = (lvl, mult = 1) => round((p.coin_base + p.coin_step * (lvl - from)) * (1 + (p.coin_growth || 0) / 100) ** (lvl - from) * mult);
            const qty = () => Math.max(1, p.qty_min + Math.floor(Math.random() * (Math.max(p.qty_min, p.qty_max) - p.qty_min + 1)));
            const itemFor = (rars) => { const list = pool(rars); return list.length ? pick(list) : null; };
            let prevXp = -1;
            for (let lvl = from; lvl <= to; lvl++) {
                const i = lvl - 1;
                const prem = p.prem_every > 0 && lvl % p.prem_every === 0;
                const itemLvl = p.item_every > 0 && (lvl - from) % p.item_every === 0;
                if (scope === 'bp') {
                    const xp = field(`levels[${i}][xp]`);
                    if (xp && (!p.only_empty || xp.value === '')) {
                        if (xp.value === '' || Number(xp.value) <= prevXp || !p.only_empty) xp.value = Math.max(lvl * p.xp, prevXp + 1);
                    }
                    prevXp = Number(xp?.value || prevXp);
                    const free = `levels[${i}][free]`;
                    const paid = `levels[${i}][paid]`;
                    const freeItem = itemLvl ? itemFor(p.rar) : null;
                    // the paid track: an item where the free one has coins (and the other way round), when items are on
                    const paidItem = !itemLvl && p.item_every > 0 ? itemFor(p.rar_paid) : null;
                    if (!p.only_empty || isEmpty(free)) {
                        if (prem) set(free, 'premium', p.prem_days);
                        else if (freeItem) set(free, 'item', qty(), freeItem.id);
                        else set(free, p.coin_type, coins(lvl));
                    }
                    if (!p.only_empty || isEmpty(paid)) {
                        if (prem) set(paid, 'premium', p.paid_prem_days || p.prem_days);
                        else if (paidItem) set(paid, 'item', qty(), paidItem.id);
                        else set(paid, p.coin_type, coins(lvl, p.paid_mult || 1));
                    }
                } else {
                    // VIP: reward 1 = coins, reward 2 = an item (every N levels), reward 3 = premium (every N levels)
                    const r = (k) => `levels[${i}][rewards][${k}]`;
                    if (!p.only_empty || isEmpty(r(0))) set(r(0), p.coin_type, coins(lvl));
                    const it = itemLvl ? itemFor(p.rar) : null;
                    if (it && (!p.only_empty || isEmpty(r(1)))) set(r(1), 'item', qty(), it.id);
                    else if (!it && !p.only_empty) set(r(1), 'none'); // filling over: no item on this level
                    if (prem && (!p.only_empty || isEmpty(r(2)))) set(r(2), 'premium', p.prem_days);
                    else if (!prem && !p.only_empty) set(r(2), 'none');
                }
            }
            const note = panel.querySelector('[data-rf-note]');
            if (note) note.hidden = false;
        });
    });
    // ---------- Avatar dialog (cabinet, settings): click your avatar ----------
    const avDialog = document.querySelector('[data-avatar-dialog]');
    if (avDialog && typeof avDialog.showModal === 'function') {
        const avBody = avDialog.querySelector('[data-avatar-body]');
        const avStatus = (text) => {
            const s = avBody.querySelector('[data-avatar-status]');
            if (s) { s.textContent = text; s.hidden = !text; }
        };
        // Opened by the server (?pick=1: no-JS link or an upload error): turn it into a real modal.
        if (avDialog.hasAttribute('open')) { avDialog.close(); avDialog.showModal(); }
        document.querySelectorAll('[data-avatar-open]').forEach((a) => a.addEventListener('click', (e) => {
            if (e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            avStatus('');
            avDialog.showModal();
        }));
        avDialog.querySelector('[data-avatar-close]').addEventListener('click', (e) => { e.preventDefault(); avDialog.close(); });
        avDialog.addEventListener('click', (e) => { if (e.target === avDialog) avDialog.close(); });
        // Tabs and pages: load only the dialog content.
        avBody.addEventListener('click', async (e) => {
            const link = e.target.closest('a[data-avatar-nav]');
            if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            const from = new URL(link.href);
            const url = new URL('/settings', location.origin);
            url.searchParams.set('partial', 'avatars');
            url.searchParams.set('back', from.pathname);
            ['av', 'ap'].forEach((k) => { if (from.searchParams.get(k)) url.searchParams.set(k, from.searchParams.get(k)); });
            avBody.setAttribute('aria-busy', 'true');
            try {
                const r = await fetch(url, { credentials: 'same-origin' });
                if (r.ok) avBody.innerHTML = await r.text();
            } finally {
                avBody.removeAttribute('aria-busy');
            }
        });
        // A picture: saved by the server (it checks the choice), then swapped in on the page.
        avBody.addEventListener('submit', async (e) => {
            const form = e.target.closest('form[data-avatar-pick]');
            if (!form) return; // the upload form is a normal POST
            e.preventDefault();
            const btn = form.querySelector('button');
            if (btn.disabled) return;
            btn.disabled = true;
            try {
                const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const data = r.ok ? await r.json() : null;
                if (!data || !data.ok) throw new Error((data && data.error) || 'Error');
                document.querySelectorAll('img[data-my-avatar]').forEach((img) => { img.src = data.url; });
                avBody.querySelectorAll('.avatar-pick__item.is-current').forEach((it) => {
                    it.classList.remove('is-current');
                    it.querySelector('button').disabled = false;
                });
                form.classList.add('is-current');
                avDialog.close();
            } catch (err) {
                btn.disabled = false;
                avStatus(err.message);
            }
        });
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
        rememberCharacter(root);
        // − / + around number inputs: a tap steps by one, holding the button (half a second) goes to the minimum / maximum.
        root.querySelectorAll('.stepper').forEach((st) => {
            const input = st.querySelector('input');
            const set = (step) => {
                const min = Number(input.min || 1);
                let max = Number(input.max || 999999);
                // Buying: the maximum is also what the chosen balance can pay for.
                const product = st.closest('.product');
                const buy = st.closest('[data-buy-form]') || product?.querySelector('[data-buy-form]');
                const price = buy ? Number(buy.dataset.price) : 0;
                const cur = (product || buy)?.querySelector('[name="currency"]')?.selectedOptions[0];
                if (step === 'max' && price > 0 && cur) max = Math.max(min, Math.min(max, Math.floor(Number(cur.dataset.balance) / price)));
                const v = step === 'min' ? min : step === 'max' ? max
                    : Math.min(max, Math.max(min, (Number(input.value) || min) + Number(step)));
                input.value = v;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            };
            st.querySelectorAll('[data-step]').forEach((b) => {
                let timer = 0;
                let held = false;
                const stop = () => { clearTimeout(timer); timer = 0; };
                b.addEventListener('pointerdown', (e) => {
                    if (e.button !== 0 || !['-1', '1'].includes(b.dataset.step)) return;
                    held = false;
                    stop();
                    timer = setTimeout(() => { held = true; set(b.dataset.step === '1' ? 'max' : 'min'); navigator.vibrate?.(15); }, 500);
                });
                ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => b.addEventListener(ev, stop));
                b.addEventListener('contextmenu', (e) => e.preventDefault()); // a long press on a phone must not open a menu
                b.addEventListener('click', (e) => {
                    if (held) { held = false; e.preventDefault(); return; } // the hold already went to min / max
                    set(b.dataset.step);
                });
            });
        });

        // Live totals in the buy form
        root.querySelectorAll('[data-buy-form]').forEach((form) => {
            let price = Number(form.dataset.price);
            const perPack = Number(form.dataset.perPack);
            // The amount, the pay-with select and the buy button sit in the bar after the form (form="…"): look in the whole item.
            const box = form.closest('.product') || form;
            const packs = box.querySelector('[name="packs"]');
            const items = form.querySelector('[data-total-items]');
            const totals = box.querySelectorAll('[data-total-price]'); // the total line and the buy button
            const warn = form.querySelector('[data-no-funds]');
            const submit = [...form.elements].find((el) => el.type === 'submit');
            const coins = form.closest('.product')?.querySelectorAll('.js-pay-coin') ?? [];
            // Payment currency: the one this user chose last time, if this item takes it; else the first one.
            const currency = box.querySelector('[data-currency-select]');
            if (currency) {
                const saved = pref.get('currency');
                if (saved && [...currency.options].some((o) => o.value === saved)) currency.value = saved;
                currency.addEventListener('change', () => pref.set('currency', currency.value));
            }
            // Where to put the items (site inventory / a character): the last choice, if that character is still offered.
            const buyTo = box.querySelector('[data-buy-to]');
            if (buyTo) {
                const savedTo = pref.get('buyTo');
                // The main character (Кабінет → Головний персонаж) comes preselected from the server and wins.
                const mainSet = [...buyTo.options].some((o) => o.defaultSelected && o.value !== 'inventory');
                if (!mainSet && savedTo && [...buyTo.options].some((o) => o.value === savedTo)) buyTo.value = savedTo;
                buyTo.addEventListener('change', () => pref.set('buyTo', buyTo.value));
                // A character's B-Coins are its server's (data-wallet): only that coin and G-Coins can pay for it.
                const fitCoins = () => {
                    const wallet = buyTo.selectedOptions[0]?.dataset.wallet;
                    if (!currency || !wallet) return;
                    let firstOk = null;
                    [...currency.options].forEach((o) => {
                        const ok = o.value === 'goldcoins' || o.value === wallet;
                        o.hidden = !ok;
                        o.disabled = !ok;
                        if (ok && !firstOk) firstOk = o;
                    });
                    if (currency.selectedOptions[0]?.disabled && firstOk) {
                        // the character's B-Coins first when they cover it, as on the first view
                        const bc = [...currency.options].find((o) => o.value === wallet);
                        currency.value = bc && Number(bc.dataset.balance) >= Number(bc.dataset.price) ? bc.value : firstOk.value;
                    }
                };
                buyTo.addEventListener('change', () => { fitCoins(); update(); });
                fitCoins();
            }
            const update = () => {
                const n = Math.max(1, Number(packs.value) || 1);
                // An item may have its own B-Coin price: each currency option carries its price.
                const opt = currency?.selectedOptions[0];
                if (opt?.dataset.price) { price = Number(opt.dataset.price); form.dataset.price = String(price); }
                items.textContent = fmt.format(n * perPack).replace(/ /g, ' ');
                totals.forEach((t) => { t.textContent = fmt.format(n * price).replace(/ /g, ' '); });
                const cur = currency?.selectedOptions[0];
                if (cur?.dataset.icon) coins.forEach((c) => { c.src = cur.dataset.icon; c.classList.toggle('coin--b', cur.dataset.tag === 'BC'); c.classList.toggle('coin--g', cur.dataset.tag === 'GC'); });
                if (cur?.dataset.tag) box.querySelectorAll('[data-pay-tag]').forEach((t) => { t.textContent = cur.dataset.tag; });
                const short = cur ? Number(cur.dataset.balance) < n * price : false;
                if (warn) warn.hidden = !short;
                submit.disabled = short;
            };
            box.addEventListener('input', update);
            box.addEventListener('change', update);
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
            form.addEventListener('submit', (e) => {
                const b = e.submitter || form.querySelector('[type="submit"]');
                if (b?.dataset.busyText) b.textContent = b.dataset.busyText;
            });
        });

        // Inventory item: one amount for sending and selling. Sending has its own limit per request; selling asks first.
        root.querySelectorAll('.item-act').forEach((form) => {
            const qty = form.querySelector('[name="qty"]');
            form.querySelector('[data-send-limit]')?.addEventListener('click', (e) => {
                if ((Number(qty.value) || 1) > Number(form.dataset.sendMax)) { e.preventDefault(); window.alert(e.currentTarget.dataset.sendLimit); }
            });
            form.querySelector('[data-sell-confirm]')?.addEventListener('click', (e) => {
                const n = Math.max(1, Number(qty.value) || 1);
                const sum = form.querySelector('[data-refund]')?.textContent || '';
                const text = e.currentTarget.dataset.sellConfirm.replace(':n', String(n)).replace(':sum', sum);
                if (!window.confirm(text)) e.preventDefault();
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

    // Telegram sign-in relayed through the main domain (one bot = one domain): go on to the domain the sign-in
    // started on, keeping Telegram's signed data in the fragment; that domain checks its state and the signature.
    const tgRelay = document.querySelector('[data-tg-relay]');
    if (tgRelay && /^https:\/\/[a-z0-9.-]+\/auth\/telegram\/callback\?state=[a-f0-9]+$/.test(tgRelay.dataset.tgRelay)) {
        window.location.replace(tgRelay.dataset.tgRelay + window.location.hash);
    }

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

    // Event banners: a closed one stays hidden for that event (id, start and end: a changed event shows again)
    document.querySelectorAll('[data-event-banner]').forEach((el) => {
        const key = 'eventHidden:' + el.dataset.eventBanner;
        try { if (localStorage.getItem(key)) el.hidden = true; } catch (e) { /* storage blocked: always shown */ }
        el.querySelector('[data-event-hide]')?.addEventListener('click', () => {
            el.hidden = true;
            try { localStorage.setItem(key, '1'); } catch (e) { /* storage blocked */ }
        });
    });

    // Admin → Events: only the settings of the chosen type (all of them without JS)
    document.querySelectorAll('[data-event-form]').forEach((form) => {
        const type = form.querySelector('[data-event-type]');
        // A hidden fieldset is also disabled: its fields are neither checked by the browser nor sent
        const sync = () => form.querySelectorAll('[data-event-params]').forEach((f) => { f.hidden = f.disabled = f.dataset.eventParams !== type.value; });
        type.addEventListener('change', sync);
        sync();
    });

    // Live countdowns (giveaway end, event banners)
    document.querySelectorAll('[data-countdown]').forEach((el) => {
        let left = Number(el.dataset.countdown);
        const tick = () => {
            if (left <= 0) return;
            left -= 1;
            const d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), mi = Math.floor(left % 3600 / 60), s = left % 60;
            // Same format as duration_text() in PHP: days in the page language (<html data-days-fmt=":n дн">).
            const days = d > 0 ? (document.documentElement.dataset.daysFmt || ':nd').replace(':n', String(d)) + ' ' : '';
            el.textContent = `${days}${String(h).padStart(2, '0')}:${String(mi).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        };
        tick();
        setInterval(tick, 1000);
    });

    // Admin → Магазин: bulk actions on the ticked items
    const bulk = document.querySelector('[data-bulk]');
    if (bulk) {
        const items = [...document.querySelectorAll('[data-bulk-item]')];
        const all = document.querySelector('[data-bulk-all]');
        const count = bulk.querySelector('[data-bulk-count]');
        const submit = bulk.querySelector('[data-bulk-submit]');
        const action = bulk.querySelector('[data-bulk-action]');
        const sync = () => {
            const n = items.filter((i) => i.checked).length;
            count.textContent = String(n);
            submit.disabled = n === 0;
            bulk.querySelectorAll('[data-bulk-for]').forEach((el) => { el.hidden = !el.dataset.bulkFor.split(' ').includes(action?.value); });
        };
        items.forEach((i) => i.addEventListener('change', sync));
        all?.addEventListener('change', () => { items.forEach((i) => { i.checked = all.checked; }); sync(); });
        action?.addEventListener('change', sync);
        bulk.addEventListener('submit', (e) => {
            if (action?.value === 'delete' && !window.confirm(submit.dataset.confirmDelete)) e.preventDefault();
        });
        sync();
    }

    // Admin item picker (partials/item_picker.php): a ☰ button next to reward item fields (shop items: the value is
    // «ID · name») and in-game itemid fields (data-item-pick: the value is the id, and the form gets 'item-picked').
    const ip = document.querySelector('[data-ip]');
    if (ip && typeof ip.showModal === 'function') {
        const q = ip.querySelector('[data-ip-q]');
        const cats = [...ip.querySelectorAll('[data-ip-cat]')];
        const rarity = ip.querySelector('[data-ip-rarity]');
        const icon = ip.querySelector('[data-ip-icon]');
        const list = ip.querySelector('[data-ip-list]');
        const count = ip.querySelector('[data-ip-count]');
        const pageEl = ip.querySelector('[data-ip-page]');
        const prev = ip.querySelector('[data-ip-prev]');
        const next = ip.querySelector('[data-ip-next]');
        let target = null;
        let src = 'shop';
        let page = 1;
        let timer = 0;
        let seq = 0;
        const cat = () => cats.find((c) => c.dataset.src === src);
        const load = async () => {
            const my = ++seq;
            const params = new URLSearchParams({ src, q: q.value.trim(), cat: cat().value, rarity: rarity.value, icon: icon.checked ? '1' : '', page: String(page) });
            list.setAttribute('aria-busy', 'true');
            const r = await fetch(`/admin/item-picker?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (my !== seq) return;
            list.removeAttribute('aria-busy');
            if (!r.ok) { count.textContent = String(r.status); return; }
            const data = await r.json();
            const pages = Math.max(1, Math.ceil(data.total / data.per));
            count.textContent = `${data.total}`;
            pageEl.textContent = `${page} / ${pages}`;
            prev.disabled = page <= 1;
            next.disabled = page >= pages;
            list.replaceChildren(...data.items.map((it) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = `item-picker__item rarity--${it.rarity}`;
                const img = document.createElement('img');
                img.src = it.icon; img.alt = ''; img.width = 40; img.height = 40; img.loading = 'lazy';
                const text = document.createElement('span');
                text.className = 'item-picker__text';
                const name = document.createElement('strong');
                name.textContent = it.name;
                const meta = document.createElement('small');
                meta.textContent = `#${it.id}${it.cat ? ' · ' + it.cat : ''}${it.alt ? ' · ' + it.alt : ''}`;
                text.append(name, meta);
                b.append(img, text);
                b.addEventListener('click', () => {
                    if (!target) return;
                    target.value = it.value;
                    target.dispatchEvent(new Event('input', { bubbles: true }));
                    target.dispatchEvent(new Event('change', { bubbles: true }));
                    if (it.game) target.form?.dispatchEvent(new CustomEvent('item-picked', { detail: it.game }));
                    ip.close();
                    target.focus();
                });
                return b;
            }));
        };
        const reload = () => { page = 1; clearTimeout(timer); timer = setTimeout(load, 250); };
        [q, rarity, icon, ...cats].forEach((el) => el.addEventListener(el === q ? 'input' : 'change', reload));
        prev.addEventListener('click', () => { if (page > 1) { page -= 1; load(); } });
        next.addEventListener('click', () => { page += 1; load(); });
        ip.addEventListener('click', (e) => { if (e.target === ip) ip.close(); });
        const open = (input, mode) => {
            target = input;
            src = mode;
            cats.forEach((c) => { c.hidden = c.dataset.src !== mode; });
            const v = input.value.trim();
            q.value = /^\d+$/.test(v) ? v : '';
            page = 1;
            ip.showModal();
            load();
            q.focus();
        };
        const enhance = (input, mode) => {
            if (input.dataset.ipReady) return;
            input.dataset.ipReady = '1';
            const wrap = document.createElement('span');
            wrap.className = 'item-pick-wrap';
            input.parentNode.insertBefore(wrap, input);
            wrap.appendChild(input);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'item-pick-btn';
            btn.title = ip.querySelector('.item-picker__title').textContent;
            btn.setAttribute('aria-label', btn.title);
            btn.innerHTML = '&#9776;';
            btn.addEventListener('click', () => open(input, mode));
            wrap.appendChild(btn);
        };
        document.querySelectorAll('input[name$="[item]"]').forEach((i) => enhance(i, 'shop'));
        document.querySelectorAll('input[data-item-pick]').forEach((i) => enhance(i, 'game'));
    }

    // Simple modals: a button [data-dialog-open="<dialog id>"] opens it; [data-dialog-close] or a click on the backdrop closes.
    document.addEventListener('click', (e) => {
        const opener = e.target.closest('[data-dialog-open]');
        if (opener) {
            e.preventDefault();
            const dlg = document.getElementById(opener.dataset.dialogOpen);
            if (dlg && typeof dlg.showModal === 'function' && !dlg.open) dlg.showModal();
            return;
        }
        const closer = e.target.closest('[data-dialog-close]');
        if (closer) { closer.closest('dialog')?.close(); return; }
        if (e.target instanceof HTMLDialogElement && e.target.matches('.install-dialog, .launch-dialog, .rules-dialog')) e.target.close();
    });
    // /#launch (the launch notification, the way back after logging in) opens the pre-registration modal.
    const launchModal = document.getElementById('launch-modal');
    if (launchModal && typeof launchModal.showModal === 'function' && location.hash === '#launch') {
        launchModal.showModal();
    }

    // Cabinet, shop and inventory pages: after a form that reloads the page (claim a reward, buy, sell, send…) the page
    // comes back at the same place instead of the top or the #anchor of the redirect. Only for a page reload right after such a form on the
    // same page; opening the cabinet any other way (the bottom bar, a link) starts at the top.
    const keepKey = 'sam.keepScroll';
    if (/^\/(cabinet|game\/bonuses|shop|inventory)(\/|$)/.test(location.pathname)) {
        document.addEventListener('submit', (e) => {
            const f = e.target;
            if (e.defaultPrevented || !(f instanceof HTMLFormElement) || (f.method || '').toLowerCase() !== 'post') return;
            try { sessionStorage.setItem(keepKey, JSON.stringify({ path: location.pathname, y: Math.round(window.scrollY), at: Date.now() })); } catch (err) { /* no storage */ }
        });
        let keep = null;
        try { keep = JSON.parse(sessionStorage.getItem(keepKey) || 'null'); sessionStorage.removeItem(keepKey); } catch (err) { keep = null; }
        if (keep && keep.path === location.pathname && Date.now() - keep.at < 30000) {
            if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
            if (location.hash) history.replaceState(null, '', location.pathname + location.search);
            const go = () => window.scrollTo(0, keep.y);
            go();
            window.addEventListener('load', go, { once: true }); // after images, and after a #anchor jump
        }
    }

    // Items per page differ on phones and computers (Admin → Магазин): the server reads the screen kind from the sam_vw
    // cookie. Kept up to date here; when the shop / inventory page was counted for the other kind (first visit, phone
    // turned or window resized across 768 px) it is loaded once more, at most once per address and kind.
    const vwKind = () => (window.innerWidth < 768 ? 'p' : 'd');
    const setVw = () => { document.cookie = `sam_vw=${vwKind()}; path=/; max-age=31536000; SameSite=Lax`; };
    setVw();
    // The grid's columns go to the sam_cols cookie too: the server rounds the count to full rows (ShopSettings::fitRows).
    // Only when there is more than one page does a wrong count show (a part-empty last row on a full page).
    const perGrid = document.querySelector('[data-per-device]');
    const gridCols = () => (perGrid ? getComputedStyle(perGrid).gridTemplateColumns.split(' ').filter(Boolean).length : 0);
    const recount = () => {
        if (!perGrid) return;
        const cols = gridCols();
        if (cols > 0) document.cookie = `sam_cols=${cols}; path=/; max-age=31536000; SameSite=Lax`;
        const kindOk = perGrid.dataset.perDevice === vwKind();
        const colsOk = Number(perGrid.dataset.perCols) === cols || Number(perGrid.dataset.perPages || 1) <= 1;
        if (kindOk && colsOk) return;
        // Once per page, screen kind and column change (what the server counted for → what is shown): never a loop.
        const mark = 'sam.vwReload:' + location.pathname + location.search + ':' + perGrid.dataset.perDevice + perGrid.dataset.perCols + '>' + vwKind() + cols;
        try { if (sessionStorage.getItem(mark)) return; sessionStorage.setItem(mark, '1'); } catch (err) { return; }
        location.reload();
    };
    window.samRecount = recount; // the view switch calls it after changing the grid
    recount();
    let vwTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(vwTimer);
        vwTimer = setTimeout(() => { setVw(); recount(); }, 400);
    });

    // Shop / inventory: grid, list or compact items (partials/item_views.php). The player's choice is kept in this
    // browser and in a cookie, so the server renders the page in that view at once (no jump from the default view).
    document.querySelectorAll('[data-item-views]').forEach((sw) => {
        const scope = sw.dataset.itemViews;
        const grid = document.querySelector(`[data-view-grid="${scope}"]`);
        const allowed = (sw.dataset.allowed || '').split(',');
        const key = 'sam.view.' + scope;
        const apply = (view) => {
            if (!allowed.includes(view)) return;
            if (grid) {
                allowed.forEach((v) => grid.classList.remove('item-grid--' + v));
                grid.classList.add('item-grid--' + view);
            }
            sw.querySelectorAll('[data-view-set]').forEach((b) => {
                const on = b.dataset.viewSet === view;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        };
        const remember = (view) => { document.cookie = `sam_view_${scope}=${view}; path=/; max-age=31536000; SameSite=Lax`; };
        let saved = null;
        try { saved = localStorage.getItem(key); } catch (err) { saved = null; }
        if (saved && allowed.includes(saved)) remember(saved); // choices made before the cookie existed
        if (saved && saved !== sw.dataset.default) {
            apply(saved);
            window.samRecount?.(); // the saved view has other columns than the page was counted for
        }
        sw.addEventListener('click', (e) => {
            const b = e.target.closest('[data-view-set]');
            if (!b) return;
            apply(b.dataset.viewSet);
            try { localStorage.setItem(key, b.dataset.viewSet); } catch (err) { /* no storage */ }
            remember(b.dataset.viewSet);
            window.samRecount?.(); // other columns: the page is counted again (full rows)
        });
    });

    // Shop on phones: the sort list opens the chosen order; the search window puts the cursor in the field.
    document.querySelectorAll('select[data-nav-select]').forEach((sel) => {
        sel.addEventListener('change', () => { if (sel.value) window.location.href = sel.value; });
    });
    document.querySelectorAll('dialog').forEach((dlg) => {
        const field = dlg.querySelector('[data-autofocus]');
        if (!field) return;
        new MutationObserver(() => { if (dlg.open) setTimeout(() => field.focus(), 30); }).observe(dlg, { attributes: true, attributeFilter: ['open'] });
    });
    // Sticky category strip on phones sits right under the top bar (its height differs between pages and phones).
    const topbarEl = document.querySelector('.topbar, .gamebar');
    const catsEl = document.querySelector('.shop-layout > .shop-cats'); // the shop strip: the group strip sticks under it
    const setTopbarH = () => {
        if (topbarEl) document.documentElement.style.setProperty('--topbar-h', `${topbarEl.offsetHeight}px`);
        if (catsEl) document.documentElement.style.setProperty('--cats-h', `${catsEl.offsetHeight}px`);
    };
    setTopbarH();
    window.addEventListener('resize', setTopbarH);

    // Scrolling tab strips (shop / inventory categories and others on phones): the active tab in view, centred when it
    // can be. Only the strip scrolls, never the page.
    document.querySelectorAll('.tabs').forEach((strip) => {
        const tab = strip.querySelector('.is-active');
        if (!tab || strip.scrollWidth <= strip.clientWidth) return;
        const s = strip.getBoundingClientRect();
        const t = tab.getBoundingClientRect();
        strip.scrollLeft = Math.max(0, strip.scrollLeft + (t.left - s.left) - (s.width - t.width) / 2);
    });

    // Battle pass: open on the marked column (the last claimed level, else the first reward to take) as the first in view.
    document.querySelectorAll('[data-pass-scroll]').forEach((row) => {
        const col = row.querySelector('[data-pass-focus]');
        if (col) row.scrollLeft = Math.max(0, row.scrollLeft + col.getBoundingClientRect().left - row.getBoundingClientRect().left);
    });

    // Home block map: the block whose top passed the middle of the screen is the current one; the map shows from the
    // second block on (CSS shows it only on wide screens).
    const homeMap = document.querySelector('[data-home-map]');
    if (homeMap) {
        const blocks = [...document.querySelectorAll('[data-home-block]')];
        const dots = [...homeMap.querySelectorAll('[data-home-map-dot]')];
        let queued = false;
        const update = () => {
            queued = false;
            const mid = window.innerHeight / 2;
            let cur = blocks[0];
            blocks.forEach((b) => { if (b.getBoundingClientRect().top <= mid) cur = b; });
            dots.forEach((d) => {
                const on = d.dataset.homeMapDot === cur.id;
                d.classList.toggle('is-active', on);
                if (on) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current');
            });
            homeMap.classList.toggle('is-visible', cur !== blocks[0]);
        };
        const queue = () => { if (!queued) { queued = true; requestAnimationFrame(update); } };
        window.addEventListener('scroll', queue, { passive: true });
        window.addEventListener('resize', queue);
        update();
    }

    // New server launch banner: days / hours / minutes / seconds left (data-launch-left: seconds by the server clock,
    // turned into a moment of this device, so a wrong device clock or a sleeping tab does not matter); at the launch the
    // page reloads once and the banner says the server is open.
    document.querySelectorAll('[data-launch-left]').forEach((el) => {
        const at = Date.now() + Number(el.dataset.launchLeft) * 1000;
        const parts = { d: el.querySelector('[data-launch-d]'), h: el.querySelector('[data-launch-h]'), m: el.querySelector('[data-launch-m]'), s: el.querySelector('[data-launch-s]') };
        let timer = 0;
        const tick = () => {
            const left = Math.max(0, Math.floor((at - Date.now()) / 1000));
            const v = { d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60 };
            Object.keys(parts).forEach((k) => { if (parts[k]) parts[k].textContent = String(v[k]).padStart(2, '0'); });
            if (left === 0) {
                clearInterval(timer);
                // A short random delay: not every open tab asks the server in the same second.
                if (Number(el.dataset.launchLeft) > 0) setTimeout(() => location.reload(), 1500 + Math.random() * 3000);
            }
        };
        tick();
        timer = setInterval(tick, 1000);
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

    // Admin: send to a character (search characters and game items; the plain fields work without JS)
    const sendForm = document.querySelector('[data-send-form]');
    if (sendForm) {
        const debounce = (fn, ms = 250) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
        const getJson = async (url) => {
            const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            return r.ok ? r.json() : {};
        };
        const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };

        // Character
        const charSearch = sendForm.querySelector('[data-char-search]');
        const charServer = sendForm.querySelector('[data-char-server]');
        const charList = sendForm.querySelector('[data-char-results]');
        const charId = sendForm.querySelector('[data-char-id]');
        const charLabel = sendForm.querySelector('[data-char-label]');
        const charCluster = sendForm.querySelector('[data-char-cluster]');
        const findChars = debounce(async () => {
            const q = charSearch.value.trim();
            charList.textContent = '';
            if (q.length < 2) { charList.hidden = true; return; }
            const data = await getJson(`/admin/characters?q=${encodeURIComponent(q)}&server=${charServer.value}`);
            (data.characters || []).forEach((c) => {
                const li = el('li');
                const b = el('button', 'pick-list__btn');
                b.type = 'button';
                b.append(el('strong', '', c.name), el('span', 'muted', ` · ${c.level} · ${c.server}${c.account ? ' · @' + c.account : ''} · ${c.id}`));
                b.addEventListener('click', () => {
                    charId.value = c.id;
                    if (charCluster) charCluster.value = c.cluster;
                    charLabel.textContent = '';
                    charLabel.append(el('strong', '', c.name), document.createTextNode(` · ${c.level} · ${c.server}${c.account ? ' · @' + c.account : ''}`));
                    charLabel.hidden = false;
                    charList.hidden = true;
                });
                li.append(b);
                charList.append(li);
            });
            if (!charList.children.length) charList.append(el('li', 'muted pick-list__empty', '—'));
            charList.hidden = false;
        });
        charSearch.addEventListener('input', findChars);
        charServer.addEventListener('change', findChars);
        charId.addEventListener('input', () => { charLabel.hidden = true; if (charCluster) charCluster.value = charServer.value; });

        // Items
        const rows = sendForm.querySelector('[data-item-rows]');
        const tpl = document.querySelector('[data-item-row-template]');
        const itemSearch = sendForm.querySelector('[data-item-search]');
        const itemList = sendForm.querySelector('[data-item-results]');
        const maxRows = 10;
        const renumber = () => {
            [...rows.querySelectorAll('[data-item-row]')].forEach((r, i) => {
                r.querySelector('[data-row-id]').name = `items[${i}][id]`;
                r.querySelector('[data-row-count]').name = `items[${i}][count]`;
            });
        };
        const fillRow = (row, it) => {
            row.className = `send-item rarity--${it ? it.rarity : 'common'}`;
            row.querySelector('[data-row-icon]').src = it ? it.icon : '/assets/items/default.png';
            row.querySelector('[data-row-name]').textContent = it ? `${it.name} (${it.stack > 1 ? '×' + it.stack : '1'})` : '—';
            if (it) row.querySelector('[data-row-id]').value = it.id;
        };
        const wireRow = (row) => {
            row.querySelector('[data-row-remove]').addEventListener('click', () => {
                if (rows.querySelectorAll('[data-item-row]').length > 1) row.remove();
                else { row.querySelector('[data-row-id]').value = ''; row.querySelector('[data-row-count]').value = 1; fillRow(row, null); }
                renumber();
            });
            const idInput = row.querySelector('[data-row-id]');
            idInput.addEventListener('change', async () => {
                const id = idInput.value.trim();
                if (!/^\d{1,10}$/.test(id)) { fillRow(row, null); return; }
                const data = await getJson(`/admin/game-items?q=${id}`);
                const it = (data.items || []).find((x) => String(x.id) === id);
                fillRow(row, it || null);
                if (!it) row.querySelector('[data-row-name]').textContent = '?';
            });
        };
        rows.querySelectorAll('[data-item-row]').forEach(wireRow);
        const addItem = (it) => {
            let row = [...rows.querySelectorAll('[data-item-row]')].find((r) => r.querySelector('[data-row-id]').value.trim() === '');
            if (!row) {
                if (rows.querySelectorAll('[data-item-row]').length >= maxRows) return;
                row = tpl.content.firstElementChild.cloneNode(true);
                rows.append(row);
                wireRow(row);
            }
            fillRow(row, it);
            renumber();
            row.querySelector('[data-row-count]').focus();
        };
        const findItems = debounce(async () => {
            const q = itemSearch.value.trim();
            itemList.textContent = '';
            if (q.length < 2 && !/^\d+$/.test(q)) { itemList.hidden = true; return; }
            const data = await getJson(`/admin/game-items?q=${encodeURIComponent(q)}`);
            (data.items || []).forEach((it) => {
                const li = el('li');
                const b = el('button', `pick-list__btn pick-list__item rarity--${it.rarity}`);
                b.type = 'button';
                const ic = el('span', 'item__icon item__icon--sm');
                const img = el('img');
                img.src = it.icon; img.alt = ''; img.width = 40; img.height = 40; img.loading = 'lazy';
                ic.append(img);
                const label = el('span', 'item__name', it.name);
                if (it.alt) label.append(el('small', 'muted', ` · ${it.alt}`));
                b.append(ic, label, el('span', 'muted', `#${it.id}`));
                b.addEventListener('click', () => { addItem(it); itemList.hidden = true; itemSearch.value = ''; });
                li.append(b);
                itemList.append(li);
            });
            if (!itemList.children.length) itemList.append(el('li', 'muted pick-list__empty', '—'));
            itemList.hidden = false;
        });
        itemSearch.addEventListener('input', findItems);
        itemSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
        charSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
        document.addEventListener('click', (e) => {
            if (!e.target.closest('[data-item-picker]')) itemList.hidden = true;
            if (!e.target.closest('[data-char-picker]')) charList.hidden = true;
        });
    }

    // Admin: any itemid field with data-item-pick gets search by name or id (the field still takes a plain id)
    document.querySelectorAll('input[data-item-pick]').forEach((input) => {
        const make = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
        const wrap = make('div', 'item-pick');
        input.parentNode.insertBefore(wrap, input);
        wrap.append(input);
        input.setAttribute('autocomplete', 'off');
        const list = make('ul', 'pick-list pick-list--items');
        list.hidden = true;
        const preview = make('div', 'item-pick__preview');
        preview.hidden = true;
        wrap.append(list, preview);
        const show = (it) => {
            preview.textContent = '';
            if (!it) { preview.hidden = true; return; }
            const ic = make('span', `item__icon item__icon--sm rarity--${it.rarity}`);
            const img = make('img'); img.src = it.icon; img.alt = ''; img.width = 32; img.height = 32;
            ic.append(img);
            const name = make('span', `item-pick__name rarity--${it.rarity}`, it.name);
            if (it.alt) name.append(make('small', 'muted', ` · ${it.alt}`));
            preview.append(ic, name, make('span', 'muted', `#${it.id} · ×${it.stack}`));
            preview.hidden = false;
        };
        const lookup = async (q) => {
            const r = await fetch(`/admin/game-items?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            return r.ok ? ((await r.json()).items || []) : [];
        };
        // "item-picked" (detail = the game item) when the admin picks or types another id; not for the id the page opened with.
        let announced = input.value.trim();
        const announce = (it) => {
            if (!it || String(it.id) === announced) return;
            announced = String(it.id);
            input.dispatchEvent(new CustomEvent('item-picked', { bubbles: true, detail: it }));
        };
        const exact = async (tell = false) => {
            const v = input.value.trim();
            if (!/^\d{1,10}$/.test(v)) { show(null); return; }
            const it = (await lookup(v)).find((x) => String(x.id) === v) || null;
            show(it);
            if (tell) announce(it);
        };
        let timer;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const q = input.value.trim();
                list.textContent = '';
                if (q === '' || q === '-1' || (q.length < 2 && !/^\d+$/.test(q))) { list.hidden = true; show(null); return; }
                (await lookup(q)).forEach((it) => {
                    const li = make('li');
                    const b = make('button', `pick-list__btn pick-list__item rarity--${it.rarity}`);
                    b.type = 'button';
                    const ic = make('span', 'item__icon item__icon--sm');
                    const img = make('img'); img.src = it.icon; img.alt = ''; img.width = 32; img.height = 32; img.loading = 'lazy';
                    ic.append(img);
                    const label = make('span', 'item__name', it.name);
                    if (it.alt) label.append(make('small', 'muted', ` · ${it.alt}`));
                    b.append(ic, label, make('span', 'muted', `#${it.id}`));
                    b.addEventListener('click', () => {
                        input.value = it.id;
                        list.hidden = true;
                        show(it);
                        announce(it);
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    li.append(b);
                    list.append(li);
                });
                if (!list.children.length) list.append(make('li', 'muted pick-list__empty', '—'));
                list.hidden = false;
            }, 250);
        });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !list.hidden) { e.preventDefault(); list.querySelector('button')?.click(); }
            if (e.key === 'Escape') list.hidden = true;
        });
        input.addEventListener('blur', () => setTimeout(() => { list.hidden = true; if (/^\d{1,10}$/.test(input.value.trim())) exact(true); }, 200));
        exact();
    });

    // Admin shop item: picking a game item fills name, icon, stack and rarity from data/game_items.json. A field the
    // admin has typed into is left alone; the "Fill from game" button overwrites everything.
    const itemForm = document.querySelector('[data-shop-item-form]');
    if (itemForm) {
        const fillBtn = itemForm.querySelector('[data-game-fill]');
        let last = null;
        const fields = (it) => {
            const out = [];
            Object.entries(it.names || {}).forEach(([lang, name]) => {
                const f = itemForm.querySelector(`[name="name[${lang}]"]`);
                if (f && name) out.push([f, name]);
            });
            const icon = itemForm.querySelector('[name="icon"]');
            if (icon && it.icon_path) out.push([icon, it.icon_path, (v) => v === '' || /default\.png$/.test(v)]);
            const stack = itemForm.querySelector('[name="max_stack"]');
            if (stack) out.push([stack, String(it.stack), (v) => v === '' || v === '1']);
            const rarity = itemForm.querySelector('[name="rarity"]');
            if (rarity) out.push([rarity, it.rarity, (v) => v === 'common']);
            return out;
        };
        const fill = (it, force) => {
            fields(it).forEach(([f, value, isBlank]) => {
                const v = f.value.trim();
                const blank = v === '' || (isBlank && isBlank(v)) || v === f.dataset.auto;
                if (!force && !blank) return;
                f.value = value;
                f.dataset.auto = value;
                f.dispatchEvent(new Event('change', { bubbles: true }));
            });
        };
        itemForm.addEventListener('item-picked', (e) => {
            last = e.detail;
            fill(last, false);
            if (fillBtn) fillBtn.hidden = false;
        });
        fillBtn?.addEventListener('click', async () => {
            if (!last) {
                const id = itemForm.querySelector('[name="itemid"]').value.trim();
                const r = await fetch(`/admin/game-items?q=${encodeURIComponent(id)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                last = r.ok ? ((await r.json()).items || []).find((x) => String(x.id) === id) || null : null;
            }
            if (last) fill(last, true);
        });
    }

    // Chat: live updates by polling, sending and deleting without a reload (the forms work without JS too)
    const chat = document.querySelector('[data-chat]');
    if (chat) {
        const c = chat.dataset.chat;
        const log = chat.querySelector('[data-chat-log]');
        const list = chat.querySelector('[data-chat-list]');
        const form = chat.querySelector('[data-chat-form]');
        const status = chat.querySelector('[data-chat-status]');
        let last = Number(chat.dataset.last) || 0;
        let first = Number(chat.dataset.first) || 0;
        let busy = false;
        const nearBottom = () => log.scrollHeight - log.scrollTop - log.clientHeight < 120;
        const toBottom = () => { log.scrollTop = log.scrollHeight; };
        const getJson = async (url) => {
            const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            return r.ok ? r.json() : null;
        };
        const wireDeletes = (root) => root.querySelectorAll('[data-chat-delete]').forEach((f) => {
            if (f.dataset.wired) return;
            f.dataset.wired = '1';
            f.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!window.confirm(document.documentElement.lang === 'en' ? 'Delete the message?' : (document.documentElement.lang === 'ru' ? 'Удалить сообщение?' : 'Видалити повідомлення?'))) return;
                const r = await fetch(f.action, { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (r.ok) f.closest('[data-msg]')?.remove();
            });
        });
        const poll = async () => {
            if (busy || document.hidden) return;
            busy = true;
            try {
                const data = await getJson(`/chat/${c}/feed?after=${last}`);
                if (data && data.count > 0) {
                    const stick = nearBottom();
                    list.insertAdjacentHTML('beforeend', data.html);
                    // a message may already be on the page (sent from here): drop duplicates
                    const seen = new Set();
                    list.querySelectorAll('[data-msg]').forEach((m) => { if (seen.has(m.dataset.msg)) m.remove(); else seen.add(m.dataset.msg); });
                    last = data.last;
                    chat.querySelector('[data-chat-empty]')?.remove();
                    wireDeletes(list);
                    if (stick) toBottom();
                }
            } finally {
                busy = false;
            }
        };
        wireDeletes(list);
        // Translation of a message into the page language (Google Translate on the server, cached there)
        list.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-chat-translate]');
            if (!b || b.disabled) return;
            b.disabled = true;
            const body = new FormData();
            body.append('_csrf', document.querySelector('input[name="_csrf"]')?.value || '');
            body.append('id', b.dataset.chatTranslate);
            const r = await fetch('/chat/translate', { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => null);
            const data = r ? await r.json().catch(() => null) : null;
            const p = document.createElement('p');
            p.className = 'msg__translated';
            p.textContent = data && data.ok ? data.text : ((data && data.error) || 'Error');
            b.replaceWith(p);
        });
        toBottom();
        setInterval(poll, 4000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

        chat.querySelector('[data-chat-older]')?.addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const data = await getJson(`/chat/${c}/feed?before=${first}`);
            if (!data) return;
            const h = log.scrollHeight;
            list.insertAdjacentHTML('afterbegin', data.html);
            log.scrollTop += log.scrollHeight - h;
            first = data.first || first;
            wireDeletes(list);
            if (data.count < 40) btn.remove();
        });

        if (form) {
            const input = form.querySelector('[data-chat-input]');
            const file = form.querySelector('[data-chat-file]');
            file?.addEventListener('change', () => { status.textContent = file.files[0] ? `📎 ${file.files[0].name}` : ''; });
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
            });
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (input.value.trim() === '' && !(file && file.files.length)) return;
                const btn = form.querySelector('button[type="submit"]');
                btn.disabled = true;
                status.textContent = '';
                try {
                    const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const data = await r.json().catch(() => null);
                    if (r.ok && data && data.ok) {
                        input.value = '';
                        if (file) file.value = '';
                        await poll();
                        toBottom();
                    } else {
                        status.textContent = (data && data.error) || 'Error';
                    }
                } finally {
                    btn.disabled = false;
                    input.focus();
                }
            });
        }
    }

    // Chat: user name suggestions for "new private chat" / group members
    const userList = document.getElementById('chat-user-list');
    document.querySelectorAll('[data-chat-user-search]').forEach((inp) => {
        let t;
        inp.addEventListener('input', () => {
            clearTimeout(t);
            t = setTimeout(async () => {
                if (inp.value.trim().length < 2 || !userList) return;
                const r = await fetch(`/chat/users?q=${encodeURIComponent(inp.value.trim())}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const data = r.ok ? await r.json() : { users: [] };
                userList.textContent = '';
                (data.users || []).forEach((u) => {
                    const o = document.createElement('option');
                    o.value = u.username;
                    o.label = u.name !== u.username ? u.name : '';
                    userList.append(o);
                });
            }, 250);
        });
    });

    // Full-page item views (no JS sheet) get the same behaviour.
    if (document.querySelector('.sheet-page')) enhance(document.querySelector('.sheet-page'));

    // Prevent double submit of forms that really reload the page. Forms handled by script (fetch) and
    // <form method="dialog"> are left alone: locking them is what kept the prize window's button disabled.
    document.querySelectorAll('form').forEach((form) => {
        if (form.method === 'dialog' || form.hasAttribute('data-case-form')) return;
        form.addEventListener('submit', (e) => {
            setTimeout(() => {
                if (e.defaultPrevented) return;
                form.querySelectorAll('button[type="submit"]:not([disabled])').forEach((b) => { b.disabled = true; b.dataset.locked = '1'; });
            }, 0);
        });
    });
    // Home hero video (Admin → Налаштування сайту → Фон): loaded only on wide screens (or phones too when the admin
    // allows it) and without reduced motion; shown once it really plays, removed on an error - the image stays.
    // Height of the sticky top bar as --topbar-h (set through the CSSOM - the CSP allows no inline style attributes),
    // kept in step with resizes (wrapping menu, rotation): the full-screen hero and the anchor offset (scroll-padding-top) use it.
    // (an open phone menu makes the bar taller for a moment: that height is not kept)
    const topbar = document.querySelector('.topbar, .gamebar');
    if (topbar) {
        const setTopbar = () => {
            if (!topbar.querySelector('.nav.is-open')) document.documentElement.style.setProperty('--topbar-h', `${topbar.offsetHeight}px`);
        };
        setTopbar();
        if ('ResizeObserver' in window) new ResizeObserver(setTopbar).observe(topbar);
    }

    // Admin sidebar (partials/admin_nav.php): collapsed groups remembered in this browser, the current item scrolled
    // into view inside the sidebar, a quick filter, and on narrow screens a drawer behind «Меню».
    const adminSide = document.querySelector('[data-admin-side]');
    if (adminSide) {
        const KEY = 'sam.adminNav.closed';
        let closed = [];
        try { closed = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { closed = []; }
        const groups = [...adminSide.querySelectorAll('details[data-group]')];
        groups.forEach((g) => {
            if (closed.includes(g.dataset.group) && !g.querySelector('.is-active')) g.open = false;
            g.addEventListener('toggle', () => {
                if (adminSide.dataset.filtering) return;
                const now = groups.filter((x) => !x.open).map((x) => x.dataset.group);
                try { localStorage.setItem(KEY, JSON.stringify(now)); } catch (e) { /* private mode */ }
            });
        });
        const active = adminSide.querySelector('.is-active');
        if (active) adminSide.scrollTop = Math.max(0, active.offsetTop - adminSide.clientHeight / 2);
        const filter = adminSide.querySelector('[data-admin-filter]');
        filter?.addEventListener('input', () => {
            const q = filter.value.trim().toLowerCase();
            adminSide.dataset.filtering = q ? '1' : '';
            let any = false;
            groups.forEach((g) => {
                let shown = 0;
                g.querySelectorAll('.admin-side__link').forEach((a) => {
                    const hit = !q || a.textContent.toLowerCase().includes(q) || g.querySelector('summary').textContent.toLowerCase().includes(q);
                    a.hidden = !hit;
                    shown += hit ? 1 : 0;
                });
                g.hidden = shown === 0;
                if (q && shown) g.open = true;
                any = any || shown > 0;
            });
            if (!q) groups.forEach((g) => { g.open = !closed.includes(g.dataset.group) || !!g.querySelector('.is-active'); });
            adminSide.querySelector('[data-admin-none]').hidden = any;
        });
        filter?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { const first = adminSide.querySelector('.admin-side__link:not([hidden])'); if (first) window.location.href = first.href; }
        });
        const backdrop = document.querySelector('.admin-side__backdrop');
        const openBtn = document.querySelector('[data-admin-menu]');
        const setOpen = (on) => {
            adminSide.classList.toggle('is-open', on);
            if (backdrop) backdrop.hidden = !on;
            openBtn?.setAttribute('aria-expanded', String(on));
            if (on) { if (active) adminSide.scrollTop = Math.max(0, active.offsetTop - adminSide.clientHeight / 2); filter?.focus(); }
        };
        openBtn?.addEventListener('click', () => setOpen(true));
        document.querySelectorAll('[data-admin-close]').forEach((b) => b.addEventListener('click', () => setOpen(false)));
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && adminSide.classList.contains('is-open')) setOpen(false); });
    }

    // Home «Класи героїв»: per class a looped "look" video and two attack videos (Admin → Відео класів).
    // Nothing loads until the section is near the screen, and then only the selected class. Phones (narrow or touch)
    // and reduced motion show the poster with a play button: a video starts only on a tap there. An attack plays once,
    // then the look video comes back. Videos are muted; the speaker button turns the sound on.
    const classBoxes = [...document.querySelectorAll('[data-class-video]')];
    if (classBoxes.length) {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const handheld = window.matchMedia('(max-width: 760px), (pointer: coarse)').matches;
        const section = document.getElementById('classes') || classBoxes[0];
        let near = false;
        let sound = false;
        const boxOf = (n) => classBoxes.find((b) => b.dataset.classVideo === String(n));
        const selected = () => boxOf((document.querySelector('.classes__radio:checked')?.id || 'cls-1').replace('cls-', ''));
        const play = (box, slot) => {
            const data = JSON.parse(box.dataset.videos);
            const v = box.querySelector('video');
            const d = data[slot] || data.main;
            if (!d) return;
            box.dataset.slot = data[slot] ? slot : 'main';
            v.loop = box.dataset.slot === 'main';
            v.muted = !sound;
            v.poster = d.poster || box.dataset.fallbackPoster;
            if (v.getAttribute('src') !== d.src) {
                v.preload = 'auto';
                v.src = d.src;
            }
            v.currentTime = 0;
            v.play()?.catch(() => box.querySelector('[data-cv-play]').hidden = false);
            box.querySelector('[data-cv-play]').hidden = true;
            box.querySelectorAll('[data-cv-slot]').forEach((b) => b.classList.toggle('is-active', b.dataset.cvSlot === box.dataset.slot));
            box.dataset.started = '1';
        };
        const activate = () => {
            const cur = selected();
            classBoxes.forEach((b) => { if (b !== cur) b.querySelector('video').pause(); });
            if (!cur || !near) return;
            if (cur.dataset.started) {
                cur.querySelector('video').play()?.catch(() => {});
            } else if (reduce || handheld) {
                cur.querySelector('[data-cv-play]').hidden = false; // poster first, a tap starts it
            } else {
                play(cur, 'main');
            }
        };
        classBoxes.forEach((box) => {
            const v = box.querySelector('video');
            box.querySelector('[data-cv-controls]').hidden = false;
            v.addEventListener('ended', () => { if (box.dataset.slot !== 'main') play(box, 'main'); });
            v.addEventListener('error', () => { box.querySelector('[data-cv-play]').hidden = false; });
            box.querySelector('[data-cv-play]').addEventListener('click', () => play(box, box.dataset.slot || 'main'));
            box.querySelectorAll('[data-cv-slot]').forEach((b) => b.addEventListener('click', () => play(box, b.dataset.cvSlot)));
            box.querySelector('[data-cv-sound]').addEventListener('click', () => {
                sound = !sound;
                classBoxes.forEach((x) => {
                    x.querySelector('video').muted = !sound;
                    const s = x.querySelector('[data-cv-sound]');
                    s.setAttribute('aria-pressed', String(sound));
                    s.innerHTML = sound ? '&#128266;' : '&#128263;';
                });
            });
        });
        document.querySelectorAll('.classes__radio').forEach((r) => r.addEventListener('change', activate));
        if ('IntersectionObserver' in window) {
            new IntersectionObserver((entries) => {
                near = entries.some((e) => e.isIntersecting);
                if (near) activate();
                else classBoxes.forEach((b) => b.querySelector('video').pause());
            }, { rootMargin: '300px 0px' }).observe(section);
        } else {
            near = true;
            activate();
        }
    }

    // Admin → Відео класів → «Створити постери»: a frame (about 1 s in) of every video without a poster, grabbed here
    // in the browser (the server has no video tools) and sent as a WebP; the page reloads at the end.
    // Frames are tried at 35 %, 50 %, 20 %, 70 % and 10 % of the clip: the first one that is not too dark wins
    // (attack clips often start from black).
    // A server without range requests cannot seek: then the clip is played (muted) and frames are taken on the way.
    const grabFrame = (src) => new Promise((resolve, reject) => {
        const v = document.createElement('video');
        const c = document.createElement('canvas');
        const tries = [0.35, 0.5, 0.2, 0.7, 0.1];
        let i = 0;
        let best = null;
        let playing = false;
        const light = () => {
            c.width = v.videoWidth;
            c.height = v.videoHeight;
            const ctx = c.getContext('2d');
            ctx.drawImage(v, 0, 0);
            const px = ctx.getImageData(0, 0, c.width, c.height).data;
            let sum = 0;
            for (let p = 0; p < px.length; p += 400) sum += px[p] * 0.299 + px[p + 1] * 0.587 + px[p + 2] * 0.114;
            return sum / (px.length / 400);
        };
        const done = () => { v.pause(); c.toBlob((b) => (b ? resolve(b) : reject(new Error('canvas'))), 'image/webp', 0.85); };
        v.muted = true;
        v.preload = 'auto';
        v.addEventListener('error', () => reject(new Error('video')));
        v.addEventListener('loadedmetadata', () => { v.currentTime = (v.duration || 2) * tries[0]; });
        v.addEventListener('seeked', () => {
            if (playing) return;
            if (v.currentTime < 0.05 && tries[i] * (v.duration || 2) > 0.5) { // the seek did not happen: play instead
                playing = true;
                v.play().catch(() => reject(new Error('play')));
                return;
            }
            const l = light();
            if (!best || l > best.l) best = { l, t: v.currentTime };
            if (l < 40 && ++i < tries.length) { v.currentTime = (v.duration || 2) * tries[i]; return; }
            if (l < 40 && best.t !== v.currentTime) { i = tries.length; v.currentTime = best.t; return; }
            done();
        });
        v.addEventListener('timeupdate', () => {
            if (!playing || v.currentTime < (v.duration || 2) * 0.2) return;
            if (light() >= 40 || v.currentTime > (v.duration || 2) * 0.7) done();
        });
        v.src = src;
    });
    document.querySelectorAll('[data-cv-posters]').forEach((posterBtn) => {
        posterBtn.addEventListener('click', async () => {
            document.querySelectorAll('[data-cv-posters]').forEach((b) => { b.disabled = true; });
            const status = document.querySelector('[data-cv-posters-status]');
            const slots = [...document.querySelectorAll(posterBtn.dataset.cvPosters === 'all' ? '[data-cv-video]' : '[data-cv-need-poster]')];
            let done = 0;
            for (const s of slots) {
                status.textContent = `${done} / ${slots.length}`;
                try {
                    const blob = await grabFrame(s.dataset.src);
                    const fd = new FormData();
                    fd.append('_csrf', posterBtn.dataset.csrf);
                    fd.append('do', 'poster');
                    fd.append('class', s.dataset.class);
                    fd.append('slot', s.dataset.slot);
                    fd.append('poster', blob, 'poster.webp');
                    const r = await fetch(posterBtn.dataset.url, { method: 'POST', body: fd, credentials: 'same-origin' });
                    if (r.ok) done++;
                } catch (e) { /* the slot stays without a poster; the class art is used meanwhile */ }
            }
            status.textContent = `${done} / ${slots.length}`;
            window.location.reload();
        });
    });

    const heroVideo = document.querySelector('[data-hero-video]');
    if (heroVideo) {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const narrow = window.matchMedia('(max-width: 760px)').matches;
        if (reduce || (narrow && heroVideo.dataset.mobile !== '1')) {
            heroVideo.remove();
        } else {
            heroVideo.addEventListener('playing', () => heroVideo.classList.add('is-playing'));
            heroVideo.addEventListener('error', () => heroVideo.remove());
            heroVideo.muted = true;
            heroVideo.src = heroVideo.dataset.src;
            heroVideo.play()?.catch(() => {}); // autoplay refused: the poster / image stays
        }
    }

    // File inputs with a size limit (data-max-bytes): say it at once instead of a failed upload.
    document.querySelectorAll('input[type="file"][data-max-bytes]').forEach((input) => {
        input.addEventListener('change', () => {
            const max = Number(input.dataset.maxBytes);
            const big = [...(input.files || [])].some((f) => max > 0 && f.size > max);
            input.setCustomValidity(big ? (input.dataset.tooBig || 'Too big') : '');
            if (big) input.reportValidity();
        });
    });

    // Sliders show their value next to the label (<b data-range-out> in the same label).
    document.querySelectorAll('label input[type="range"]').forEach((r) => {
        const out = r.closest('label')?.querySelector('[data-range-out]');
        if (out) r.addEventListener('input', () => { out.textContent = r.value; });
    });

    // Falling particles (Admin → Сайт → Ефекти): snow, other shapes or the admin's pictures, on a canvas that never takes
    // clicks. fall(canvas, cfg, box): box = draw inside the canvas's own box (the admin preview), else over the window.
    const fall = (canvas, cfg, box) => {
        const ctx = canvas.getContext('2d');
        const dpr = Math.min(2, window.devicePixelRatio || 1);
        const phone = !box && window.matchMedia('(max-width: 767px)').matches;
        const images = (cfg.images || []).map((src) => { const im = new Image(); im.src = src; return im; });
        const mixShapes = ['dot', 'flake', 'crystal'];
        let parts = [];
        let raf = 0;
        let w = 0;
        let h = 0;
        const rnd = (a, b) => a + Math.random() * (b - a);
        const make = (top) => {
            const shape = cfg.shape === 'mix' ? mixShapes[Math.floor(Math.random() * 3)] : cfg.shape;
            return {
                x: rnd(0, w), y: top ? rnd(-h, 0) : rnd(0, h), r: rnd(cfg.min, cfg.max) / 2, shape,
                img: images.length ? images[Math.floor(Math.random() * images.length)] : null,
                vy: rnd(0.5, 1.2) * cfg.speed, sway: rnd(0, Math.PI * 2), a: rnd(0.55, 1) * cfg.opacity,
                rot: rnd(0, Math.PI * 2), vr: cfg.spin && shape !== 'dot' ? rnd(-0.03, 0.03) : 0,
            };
        };
        const arm = (r, branches) => { // one arm of a snowflake, pointing up
            ctx.moveTo(0, 0); ctx.lineTo(0, -r);
            for (const [at, len] of branches) {
                ctx.moveTo(0, -r * at); ctx.lineTo(-r * len, -r * (at + len));
                ctx.moveTo(0, -r * at); ctx.lineTo(r * len, -r * (at + len));
            }
        };
        const shapes = {
            dot: (r) => { ctx.beginPath(); ctx.arc(0, 0, r, 0, Math.PI * 2); ctx.fill(); },
            flake: (r) => {
                ctx.beginPath();
                for (let k = 0; k < 6; k++) { arm(r, [[0.55, 0.28]]); ctx.rotate(Math.PI / 3); }
                ctx.lineWidth = Math.max(1, r / 4); ctx.stroke();
            },
            crystal: (r) => {
                ctx.beginPath();
                for (let k = 0; k < 6; k++) { arm(r, [[0.35, 0.22], [0.65, 0.18]]); ctx.rotate(Math.PI / 3); }
                ctx.lineWidth = Math.max(1, r / 5); ctx.stroke();
                ctx.beginPath(); ctx.arc(0, 0, r * 0.18, 0, Math.PI * 2); ctx.fill();
            },
            star: (r) => {
                ctx.beginPath();
                for (let k = 0; k < 10; k++) {
                    const rr = k % 2 ? r * 0.45 : r;
                    const t = (k * Math.PI) / 5 - Math.PI / 2;
                    ctx.lineTo(Math.cos(t) * rr, Math.sin(t) * rr);
                }
                ctx.closePath(); ctx.fill();
            },
            heart: (r) => {
                ctx.beginPath();
                ctx.moveTo(0, r * 0.9);
                ctx.bezierCurveTo(-r * 1.2, 0, -r * 0.7, -r, 0, -r * 0.4);
                ctx.bezierCurveTo(r * 0.7, -r, r * 1.2, 0, 0, r * 0.9);
                ctx.fill();
            },
            leaf: (r) => {
                ctx.beginPath(); ctx.ellipse(0, 0, r, r * 0.5, 0, 0, Math.PI * 2); ctx.fill();
                ctx.globalAlpha *= 0.5; ctx.beginPath(); ctx.moveTo(-r, 0); ctx.lineTo(r, 0); ctx.lineWidth = Math.max(1, r / 8); ctx.stroke();
            },
        };
        const resize = () => {
            w = box ? canvas.clientWidth : window.innerWidth;
            h = box ? canvas.clientHeight : window.innerHeight;
            canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr);
            const n = Math.round(cfg.count * (phone ? 0.5 : 1) * Math.min(1, w / 1400 + 0.3));
            while (parts.length < n) parts.push(make(false));
            parts.length = n;
        };
        const draw = () => {
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, w, h);
            ctx.fillStyle = cfg.color; ctx.strokeStyle = cfg.color; ctx.lineCap = 'round';
            for (const p of parts) {
                p.sway += 0.01 + p.r * 0.002;
                p.y += p.vy * (0.6 + Math.min(p.r, 8) * 0.25);
                p.x += cfg.wind * (0.5 + Math.min(p.r, 8) * 0.15) + Math.sin(p.sway) * 0.35;
                p.rot += p.vr;
                if (p.y - p.r * 2 > h) Object.assign(p, make(true), { y: -p.r * 2 });
                if (p.x > w + p.r * 2) p.x = -p.r * 2; else if (p.x < -p.r * 2) p.x = w + p.r * 2;
                ctx.setTransform(dpr, 0, 0, dpr, p.x * dpr, p.y * dpr);
                if (p.rot) ctx.rotate(p.rot);
                ctx.globalAlpha = p.a;
                if (p.shape === 'custom') {
                    if (p.img?.complete && p.img.naturalWidth) {
                        const k = (p.r * 2) / Math.max(p.img.naturalWidth, p.img.naturalHeight);
                        const iw = p.img.naturalWidth * k;
                        const ih = p.img.naturalHeight * k;
                        ctx.drawImage(p.img, -iw / 2, -ih / 2, iw, ih);
                    }
                } else (shapes[p.shape] || shapes.dot)(p.r);
            }
            raf = window.requestAnimationFrame(draw);
        };
        resize();
        const onResize = () => resize();
        window.addEventListener('resize', onResize);
        return {
            start: () => { if (!raf) raf = window.requestAnimationFrame(draw); },
            stop: () => { window.cancelAnimationFrame(raf); raf = 0; ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, canvas.width, canvas.height); },
            destroy() { this.stop(); window.removeEventListener('resize', onResize); },
        };
    };

    // On the site: nothing for visitors who ask for less motion; phones get about half (or none, by the admin); a player
    // may switch it off (kept in this browser). A hidden tab does not draw.
    (() => {
        const canvas = document.querySelector('canvas.snow[data-snow]');
        if (!canvas) return;
        let cfg;
        try { cfg = JSON.parse(canvas.dataset.snow); } catch (err) { return; }
        const toggle = document.querySelector('[data-snow-toggle]');
        const phone = window.matchMedia('(max-width: 767px)').matches;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || (phone && !cfg.phones)) { canvas.remove(); toggle?.remove(); return; }
        let off = false;
        try { off = localStorage.getItem('sam.snow') === 'off'; } catch (err) { off = false; }
        const fx = fall(canvas, cfg, false);
        const showToggle = () => {
            if (!toggle) return;
            const label = off ? toggle.dataset.off : toggle.dataset.on;
            toggle.title = label; toggle.setAttribute('aria-label', label); toggle.classList.toggle('is-off', off);
        };
        document.addEventListener('visibilitychange', () => { if (document.hidden || off) fx.stop(); else fx.start(); });
        toggle?.addEventListener('click', () => {
            off = !off;
            try { localStorage.setItem('sam.snow', off ? 'off' : 'on'); } catch (err) { /* no storage */ }
            canvas.hidden = off;
            if (off) fx.stop(); else fx.start();
            showToggle();
        });
        showToggle();
        canvas.hidden = off;
        if (!off) fx.start();
    })();

    // Admin → Ефекти: the preview follows the form before saving.
    (() => {
        const canvas = document.querySelector('[data-fx-preview]');
        const form = document.querySelector('[data-fx-form]');
        if (!canvas || !form) return;
        let images = [];
        try { images = JSON.parse(canvas.dataset.images || '[]'); } catch (err) { images = []; }
        let fx = null;
        const read = () => {
            const v = (n) => form.elements[n]?.value;
            const shape = form.querySelector('input[name="shape"]:checked')?.value || 'dot';
            return {
                shape: shape === 'custom' && !images.length ? 'dot' : shape, spin: form.elements.spin?.checked, images,
                count: Math.max(5, Math.min(400, Number(v('count')) || 80)) * 0.6, min: Number(v('size_min')) || 2,
                max: Math.max(Number(v('size_min')) || 2, Number(v('size_max')) || 5), speed: Number(v('speed')) || 1,
                wind: Number(v('wind')) || 0, opacity: Number(v('opacity')) || 0.8, color: v('color') || '#ffffff',
            };
        };
        const restart = () => { fx?.destroy(); fx = fall(canvas, read(), true); fx.start(); };
        form.addEventListener('input', restart);
        form.addEventListener('change', restart);
        restart();
    })();
    // News / guides lists: items without a translation into the page language yet are translated on the server (then
    // cached there for everybody) and put in place.
    document.querySelectorAll('[data-tr-warm]').forEach(async (el) => {
        const body = new FormData();
        body.append('_csrf', el.dataset.csrf || '');
        body.append('kind', el.dataset.trWarm);
        body.append('ids', el.dataset.ids || '');
        const r = await fetch('/content/translate', { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => null);
        const data = r && r.ok ? await r.json().catch(() => null) : null;
        Object.entries(data?.items || {}).forEach(([id, t]) => {
            const item = document.querySelector(`[data-tr-item="${id}"]`);
            if (!item) return;
            const title = item.querySelector('[data-tr-title]');
            const excerpt = item.querySelector('[data-tr-excerpt]');
            if (title && t.title) title.textContent = t.title;
            if (excerpt) excerpt.textContent = t.excerpt;
        });
    });

    // Admin item form: the game currency buttons put "<kind>:1000" into itemid (the amount is then edited there).
    document.querySelectorAll('[data-itemid-fill]').forEach((b) => b.addEventListener('click', () => {
        const input = b.closest('.field')?.querySelector('input[name="itemid"]');
        if (!input) return;
        input.value = b.dataset.itemidFill;
        input.focus();
        input.setSelectionRange(input.value.indexOf(':') + 1, input.value.length);
    }));

    // ---------- Wheel of fortune (/wheel): the server rolls the sector, the disc spins to it ----------
    document.querySelectorAll('[data-wheel]').forEach((wheel) => {
        const form = wheel.querySelector('[data-wheel-form]');
        const btn = wheel.querySelector('[data-wheel-btn]');
        const disc = wheel.querySelector('[data-wheel-disc]');
        const result = wheel.querySelector('[data-wheel-result]');
        const left = wheel.querySelector('[data-wheel-left]');
        const n = parseInt(wheel.dataset.sectors, 10) || 1;
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let angle = 0;
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (btn.disabled) return;
            btn.disabled = true;
            result.textContent = '';
            result.classList.remove('is-won', 'is-empty');
            try {
                const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const data = await r.json().catch(() => null);
                if (!data || !data.ok) throw new Error((data && data.error) || 'Error');
                const step = 360 / n;
                const center = data.sector * step + step / 2; // clockwise from the top
                const jitter = (Math.random() - 0.5) * step * 0.6;
                const target = (360 - center + jitter + 360) % 360;
                angle += (reduce ? 360 : 360 * 6) + ((target - (angle % 360)) + 360) % 360;
                disc.style.transform = `rotate(${angle}deg)`;
                setTimeout(() => {
                    result.textContent = data.text;
                    result.classList.add(data.won ? 'is-won' : 'is-empty');
                    left.textContent = data.left;
                    const list = document.querySelector('.wheel-history__list');
                    if (list && data.row) {
                        list.insertAdjacentHTML('afterbegin', data.row);
                    } else if (data.row) {
                        const box = document.querySelector('.wheel-history');
                        box?.querySelector('p.muted')?.remove();
                        box?.insertAdjacentHTML('beforeend', `<ul class="wheel-history__list">${data.row}</ul>`);
                    }
                    const st = data.state;
                    if (st.free > 0) { btn.textContent = btn.dataset.free; btn.disabled = false; }
                    else if (st.paid > 0) { btn.textContent = btn.dataset.paid; btn.disabled = false; }
                    else { btn.disabled = true; }
                }, reduce ? 200 : 4300);
            } catch (err) {
                result.textContent = err.message;
                result.classList.add('is-empty');
                btn.disabled = false;
            }
        });
    });
    // Coming back with the browser's Back button must not leave buttons locked.
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) document.querySelectorAll('button[data-locked]').forEach((b) => { b.disabled = false; delete b.dataset.locked; });
    });

    // Predictions with odds: «можливий виграш» = stake × the chosen guild's multiplier, updated as the player types.
    document.querySelectorAll('[data-pred-win]').forEach((out) => {
        const form = out.closest('form');
        const guild = form?.querySelector('select[name="guild"]');
        const stake = form?.querySelector('input[name="stake"]');
        if (!guild || !stake) return;
        const show = () => {
            const x = Number(guild.selectedOptions[0]?.dataset.odds || 0);
            const win = Math.floor(Number(stake.value || 0) * x);
            out.textContent = x > 0 && win > 0 ? (out.dataset.text || '').replace(':n', win.toLocaleString('uk-UA')).replace(':x', String(x)) : '';
        };
        guild.addEventListener('change', show);
        stake.addEventListener('input', show);
        show();
    });

    // Inventory → «Відправити вибране»: a tap picks a stack (instead of opening it), the form queues them for the
    // background sender; the queue panel refreshes itself while something is queued or sending.
    const bulkSend = document.querySelector('[data-bulk-send]');
    if (bulkSend) {
        const bsPicked = new Set();
        const bsCount = bulkSend.querySelector('[data-bulk-count]');
        const bsSubmit = bulkSend.querySelector('[data-bulk-submit]');
        const bsOpener = document.querySelector('[data-bulk-open]');
        const bsTiles = () => [...document.querySelectorAll('a[data-slot][data-sendable]')];
        const bsSync = () => {
            bulkSend.querySelectorAll('input[name="slot[]"]').forEach((i) => i.remove());
            bsPicked.forEach((id) => bulkSend.insertAdjacentHTML('beforeend', `<input type="hidden" name="slot[]" value="${Number(id)}">`));
            bsCount.textContent = (bsCount.dataset.text || '').replace(':n', String(bsPicked.size));
            bsSubmit.disabled = bsPicked.size === 0;
            bsTiles().forEach((a) => a.classList.toggle('is-picked', bsPicked.has(a.dataset.slot)));
        };
        const bsSetMode = (on) => {
            document.body.classList.toggle('is-bulk', on);
            bulkSend.hidden = !on;
            if (bsOpener) bsOpener.closest('.bulk-open').hidden = on;
            if (!on) bsPicked.clear();
            bsSync();
        };
        bsOpener?.addEventListener('click', () => bsSetMode(true));
        bulkSend.querySelector('[data-bulk-close]')?.addEventListener('click', () => bsSetMode(false));
        bulkSend.querySelector('[data-bulk-all]')?.addEventListener('click', () => { bsTiles().forEach((a) => bsPicked.add(a.dataset.slot)); bsSync(); });
        document.addEventListener('click', (e) => {
            if (!document.body.classList.contains('is-bulk')) return;
            const a = e.target.closest('a[data-slot]');
            if (!a) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            if (!a.hasAttribute('data-sendable')) return; // site-only items cannot go to a character
            bsPicked.has(a.dataset.slot) ? bsPicked.delete(a.dataset.slot) : bsPicked.add(a.dataset.slot);
            bsSync();
        }, true);
        bulkSend.addEventListener('submit', () => { bsSubmit.disabled = true; });
    }
    // «Черга» (shop / inventory toolbar): the bulk send queue in a window. The badge = stacks still queued or being sent
    // (hidden at 0); refreshed every few seconds while something runs or the window is open. #send-queue opens it.
    const sqBtn = document.querySelector('[data-sendq-open]');
    const sqDlg = document.querySelector('[data-sendq-dialog]');
    if (sqBtn && sqDlg && typeof sqDlg.showModal === 'function') {
        const sqBody = sqDlg.querySelector('[data-sendq-body]');
        const sqBadge = sqBtn.querySelector('[data-sendq-count]');
        let sqTimer = 0;
        const sqLoad = async () => {
            clearTimeout(sqTimer);
            try {
                const r = await fetch('/inventory/queue', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!r.ok) return;
                const d = await r.json();
                sqBody.innerHTML = d.html;
                sqBadge.textContent = d.active;
                sqBadge.hidden = d.active === 0;
                if (d.active > 0 || sqDlg.open) sqTimer = setTimeout(sqLoad, d.active > 0 ? 4000 : 15000);
            } catch (err) { sqTimer = setTimeout(sqLoad, 10000); }
        };
        sqBtn.addEventListener('click', () => { sqBody.innerHTML = '<p class="sheet__loading">…</p>'; sqDlg.showModal(); sqLoad(); });
        sqDlg.addEventListener('click', (e) => { if (e.target === sqDlg) sqDlg.close(); });
        if (location.hash === '#send-queue') { sqDlg.showModal(); sqLoad(); }
        else if (Number(sqBtn.dataset.active) > 0) sqTimer = setTimeout(sqLoad, 4000);
    }
    // Installable site + web push (public/sw.js caches nothing). Settings → «Сповіщення на телефоні» turns push on/off.
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    }
    const pushBtn = document.querySelector('[data-push-toggle]');
    if (pushBtn) {
        const state = document.querySelector('[data-push-state]');
        const key = document.body.dataset.pushKey || '';
        const say = (text) => { if (state) { state.textContent = text; state.hidden = !text; } };
        const keyBytes = () => {
            const s = (key + '='.repeat((4 - key.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
            return Uint8Array.from(atob(s), (c) => c.charCodeAt(0));
        };
        const post = (url, data) => {
            const body = new FormData();
            Object.entries(data).forEach(([k, v]) => body.append(k, v));
            body.append('_csrf', pushBtn.dataset.csrf || '');
            return fetch(url, { method: 'POST', body, credentials: 'same-origin' });
        };
        const show = (on) => {
            pushBtn.hidden = false;
            pushBtn.textContent = on ? pushBtn.dataset.off : pushBtn.dataset.on;
            pushBtn.classList.toggle('btn--primary', !on);
            pushBtn.classList.toggle('btn--ghost', on);
            pushBtn.dataset.state = on ? 'on' : 'off';
            say(on ? pushBtn.dataset.isOn : pushBtn.dataset.isOff);
        };
        if (!key || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            say(pushBtn.dataset.unsupported);
        } else {
            navigator.serviceWorker.ready.then(async (reg) => {
                show(!!(await reg.pushManager.getSubscription()) && Notification.permission === 'granted');
                pushBtn.addEventListener('click', async () => {
                    pushBtn.disabled = true;
                    try {
                        const sub = await reg.pushManager.getSubscription();
                        if (pushBtn.dataset.state === 'on') {
                            if (sub) {
                                await post('/push/unsubscribe', { endpoint: sub.endpoint });
                                await sub.unsubscribe();
                            }
                            show(false);
                        } else {
                            if (await Notification.requestPermission() !== 'granted') {
                                say(pushBtn.dataset.denied);
                                return;
                            }
                            const s = sub || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes() });
                            const j = s.toJSON();
                            const r = await post('/push/subscribe', { endpoint: j.endpoint, p256dh: j.keys?.p256dh || '', auth: j.keys?.auth || '' });
                            show(r.ok);
                        }
                    } catch (err) {
                        say(pushBtn.dataset.unsupported);
                    } finally {
                        pushBtn.disabled = false;
                    }
                });
            });
        }
    }

    // Settings tabs: one group of cards at a time; #tab-<name> or a card's id (#password) picks the tab.
    (() => {
        const nav = document.querySelector('[data-settings-tabs]');
        if (!nav) return;
        const groups = [...document.querySelectorAll('[data-settings-tab]')];
        const links = [...nav.querySelectorAll('[data-settings-tab-link]')];
        const tabOf = (hash) => {
            const id = (hash || '').replace(/^#/, '');
            if (id.startsWith('tab-')) return id.slice(4);
            const el = id ? document.getElementById(id) : null;
            const g = el ? el.closest('[data-settings-tab]') : null;
            return g ? g.dataset.settingsTab : 'profile';
        };
        const show = (tab, scrollTo) => {
            if (!groups.some((g) => g.dataset.settingsTab === tab)) tab = 'profile';
            groups.forEach((g) => { g.hidden = g.dataset.settingsTab !== tab; });
            links.forEach((a) => {
                const on = a.dataset.settingsTabLink === tab;
                a.classList.toggle('is-active', on);
                if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
            });
            if (scrollTo) { const el = document.getElementById(scrollTo); if (el) el.scrollIntoView({ block: 'start' }); }
        };
        nav.hidden = false;
        const first = location.hash.replace(/^#/, '');
        show(tabOf(location.hash), first && !first.startsWith('tab-') ? first : null);
        links.forEach((a) => a.addEventListener('click', (e) => {
            e.preventDefault();
            history.replaceState(null, '', a.getAttribute('href'));
            show(a.dataset.settingsTabLink);
        }));
        window.addEventListener('hashchange', () => { const h = location.hash.replace(/^#/, ''); show(tabOf(location.hash), h && !h.startsWith('tab-') ? h : null); });
    })();

    // Admin → Магазин: an item opens in a side panel (its edit page in an iframe); a save there refreshes the list on close.
    (() => {
        const dlg = document.querySelector('[data-shop-panel-dialog]');
        if (!dlg) return;
        const frame = dlg.querySelector('[data-shop-panel-frame]');
        let loads = 0;
        frame.addEventListener('load', () => { loads++; });
        document.querySelectorAll('a[data-shop-panel]').forEach((a) => a.addEventListener('click', (e) => {
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 || typeof dlg.showModal !== 'function') return;
            e.preventDefault();
            loads = 0;
            frame.src = a.getAttribute('href') + '?panel=1';
            dlg.showModal();
        }));
        dlg.addEventListener('close', () => {
            const saved = loads > 1; // the form was sent at least once
            frame.src = 'about:blank';
            if (saved) location.reload();
        });
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    })();
})();
