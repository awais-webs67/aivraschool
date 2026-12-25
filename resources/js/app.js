/**
 * Skooline UI behaviour — small, dependency-free helpers wired with data attributes.
 */

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ------------------------------------------------------------------ Drawers
 * <button data-drawer-open="#menu">  opens <div id="menu" class="drawer drawer-right">
 * Anything with [data-drawer-close] inside the drawer closes it, as do Escape,
 * the backdrop and any link inside it.
 */
let lastOpener = null;

const openDrawer = (drawer, opener) => {
    drawer.setAttribute('data-open', '');
    drawer.removeAttribute('aria-hidden');
    document.body.classList.add('overflow-hidden');
    document.querySelectorAll(`[data-drawer-open="#${drawer.id}"]`).forEach((b) => b.setAttribute('aria-expanded', 'true'));
    lastOpener = opener;
    setTimeout(() => drawer.querySelector('[data-drawer-close], a, button')?.focus({ preventScroll: true }), 60);
};

const closeDrawer = (drawer) => {
    if (!drawer.hasAttribute('data-open')) return;
    drawer.removeAttribute('data-open');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('overflow-hidden');
    document.querySelectorAll(`[data-drawer-open="#${drawer.id}"]`).forEach((b) => b.setAttribute('aria-expanded', 'false'));
    lastOpener?.focus({ preventScroll: true });
    lastOpener = null;
};

document.querySelectorAll('.drawer').forEach((d) => d.setAttribute('aria-hidden', 'true'));

document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-drawer-open]');
    if (opener) {
        const drawer = document.querySelector(opener.dataset.drawerOpen);
        if (drawer) {
            drawer.hasAttribute('data-open') ? closeDrawer(drawer) : openDrawer(drawer, opener);
        }
        return;
    }

    const insideDrawer = event.target.closest('.drawer[data-open]');
    if (insideDrawer && (event.target.closest('[data-drawer-close]') || event.target.closest('a[href]'))) {
        closeDrawer(insideDrawer);
    }
});

// Close an open drawer when the screen grows past the breakpoint where it is hidden.
window.addEventListener('resize', () => {
    if (window.innerWidth >= 1024) document.querySelectorAll('.drawer[data-open]').forEach(closeDrawer);
});

/* ------------------------------------------------------------------ Toggles & menus */
document.addEventListener('click', (event) => {
    // Toggle any element: <button data-toggle="#target"> (adds/removes [hidden])
    const toggle = event.target.closest('[data-toggle]');
    if (toggle) {
        const target = document.querySelector(toggle.dataset.toggle);
        if (target) {
            const open = target.hasAttribute('hidden');
            target.toggleAttribute('hidden', !open);
            toggle.setAttribute('aria-expanded', String(open));
            if (open) target.querySelector('input, select, textarea')?.focus();
        }
    }

    // Dropdown menus: <button data-menu="#list">; clicking elsewhere closes them.
    const menuButton = event.target.closest('[data-menu]');
    document.querySelectorAll('[data-menu]').forEach((button) => {
        const list = document.querySelector(button.dataset.menu);
        if (!list) return;
        const shouldOpen = button === menuButton && list.hasAttribute('hidden');
        if (button !== menuButton && list.contains(event.target)) return;
        list.toggleAttribute('hidden', !shouldOpen);
        button.setAttribute('aria-expanded', String(shouldOpen));
    });

    // Expand a shortened list: <button data-expand="#list" data-expanded-label="Show fewer">
    const expand = event.target.closest('[data-expand]');
    if (expand) {
        const target = document.querySelector(expand.dataset.expand);
        if (target) {
            const open = target.classList.toggle('is-open');
            expand.dataset.collapsedLabel ??= expand.textContent;
            expand.textContent = open ? expand.dataset.expandedLabel : expand.dataset.collapsedLabel;
            target.querySelectorAll('[data-reveal]').forEach((el) => el.classList.add('is-visible'));
        }
    }

    // Copy text: <button data-copy="text to copy">
    const copy = event.target.closest('[data-copy]');
    if (copy && navigator.clipboard) {
        navigator.clipboard.writeText(copy.dataset.copy).then(() => {
            const original = copy.innerHTML;
            copy.textContent = 'Copied';
            setTimeout(() => (copy.innerHTML = original), 1500);
        });
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.drawer[data-open]').forEach(closeDrawer);
    document.querySelectorAll('[data-menu]').forEach((button) => {
        document.querySelector(button.dataset.menu)?.setAttribute('hidden', '');
        button.setAttribute('aria-expanded', 'false');
    });
});

// Confirm before submitting: <form data-confirm="Are you sure?">
document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});

/* ------------------------------------------------------------------ Page loading feedback
 * A thin bar at the top as soon as a link is clicked or a form is sent, and a spinner on the
 * button that sent it (also stops double submits). Links and forms that download a file: data-no-progress.
 */
const progress = document.createElement('div');
progress.className = 'page-progress';
progress.setAttribute('aria-hidden', 'true');
document.body.append(progress);
let progressTimer;

const startProgress = () => {
    progress.classList.add('is-loading');
    clearTimeout(progressTimer);
    progressTimer = setTimeout(stopProgress, 15000);
};
const stopProgress = () => {
    progress.classList.remove('is-loading');
    document.querySelectorAll('.btn.is-busy').forEach((b) => {
        b.classList.remove('is-busy');
        b.disabled = false;
    });
};

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if ((link.target && link.target !== '_self') || link.hasAttribute('download') || 'noProgress' in link.dataset) return;
    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) return;
    if (url.pathname === window.location.pathname && url.search === window.location.search) return; // same page / #anchor
    startProgress();
});

document.addEventListener('submit', (event) => {
    if (event.defaultPrevented || event.target.target === '_blank' || 'noProgress' in event.target.dataset) return;
    startProgress();
    const button = event.submitter;
    if (button?.classList.contains('btn')) {
        // Disable after the browser has read the button's name/value.
        setTimeout(() => {
            button.classList.add('is-busy');
            button.disabled = true;
        }, 0);
    }
});

// Back/forward cache restores the old page: clear any loading state.
window.addEventListener('pageshow', stopProgress);

/* ------------------------------------------------------------------ Effects */

// Header gets a shadow once the page is scrolled: <header data-scroll-header>
const scrollHeader = document.querySelector('[data-scroll-header]');
if (scrollHeader) {
    const update = () => scrollHeader.toggleAttribute('data-scrolled', window.scrollY > 8);
    window.addEventListener('scroll', update, { passive: true });
    update();
}

// Count numbers up when they come into view: <span data-count="1248">1,248</span>
const animateCount = (el) => {
    const target = parseFloat(el.dataset.count);
    const suffix = el.dataset.countSuffix || '';
    if (Number.isNaN(target) || reducedMotion) return;
    const start = performance.now();
    const duration = 1200;
    const step = (now) => {
        const p = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - p, 3);
        el.textContent = Math.round(target * eased).toLocaleString('en') + suffix;
        if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
};

// Fade elements in as they scroll into view: <div data-reveal style="--delay: 100ms">
if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                entry.target.querySelectorAll('[data-count]').forEach(animateCount);
                if (entry.target.matches('[data-count]')) animateCount(entry.target);
                observer.unobserve(entry.target);
            });
        },
        { rootMargin: '0px 0px -8% 0px', threshold: 0.12 },
    );
    document.querySelectorAll('[data-reveal], [data-count]').forEach((el) => observer.observe(el));
} else {
    document.querySelectorAll('[data-reveal]').forEach((el) => el.classList.add('is-visible'));
}

/* ------------------------------------------------------------------ Currency picker
 * Prices: <span data-price="4500">PKR 4,500</span>
 * Options come from <script type="application/json" id="currency-data">.
 */
const currencyData = document.getElementById('currency-data');
if (currencyData) {
    // base: billing currency; currencies: [{code, name, rate, decimals}]; default: "auto" or a code
    const { base, currencies, default: preferred = 'auto' } = JSON.parse(currencyData.textContent);
    const byCode = Object.fromEntries(currencies.map((c) => [c.code, c]));
    const regionCurrency = {
        US: 'USD', GB: 'GBP', CA: 'CAD', AU: 'AUD', NZ: 'NZD', IN: 'INR', PK: 'PKR', BD: 'BDT', LK: 'LKR', NP: 'NPR',
        AE: 'AED', SA: 'SAR', QA: 'QAR', KW: 'KWD', OM: 'OMR', BH: 'BHD', TR: 'TRY', EG: 'EGP', NG: 'NGN', KE: 'KES',
        ZA: 'ZAR', GH: 'GHS', MY: 'MYR', SG: 'SGD', ID: 'IDR', PH: 'PHP', CN: 'CNY', JP: 'JPY', ZW: 'USD',
        DE: 'EUR', FR: 'EUR', IT: 'EUR', ES: 'EUR', NL: 'EUR', IE: 'EUR', BE: 'EUR', AT: 'EUR', PT: 'EUR', FI: 'EUR', GR: 'EUR',
    };

    const formatAmount = (value, code) => {
        const c = byCode[code];
        const digits = value > 0 && value < 10 && !Number.isInteger(value) ? Math.min(2, c.decimals) : 0;
        try {
            return new Intl.NumberFormat('en', { style: 'currency', currency: code, currencyDisplay: 'code', minimumFractionDigits: digits, maximumFractionDigits: digits })
                .format(value).replace(/\u00a0/g, ' ');
        } catch {
            return `${code} ${value.toFixed(digits)}`;
        }
    };

    // A plan's own price for that currency (data-price-usd="29") wins over converting with the rate.
    const priceFor = (el, code) => {
        const fixed = el.dataset[`price${code.charAt(0)}${code.slice(1).toLowerCase()}`];
        return fixed !== undefined && fixed !== '' ? parseFloat(fixed) : parseFloat(el.dataset.price) * byCode[code].rate;
    };

    const apply = (code) => {
        if (!byCode[code]) code = base;
        document.querySelectorAll('[data-price]').forEach((el) => (el.textContent = formatAmount(priceFor(el, code), code)));
        document.querySelectorAll('[data-currency-label]').forEach((el) => (el.textContent = code));
        document.querySelectorAll('[data-currency]').forEach((el) => el.setAttribute('aria-checked', String(el.dataset.currency === code)));
        document.querySelectorAll('[data-currency-note]').forEach((el) => el.toggleAttribute('hidden', code === base));
    };

    let saved = null;
    try { saved = localStorage.getItem('skooline.currency'); } catch {}
    if (!saved || !byCode[saved]) {
        if (preferred !== 'auto' && byCode[preferred]) {
            saved = preferred;
        } else {
            const region = (navigator.language || '').split('-')[1];
            saved = regionCurrency[region] && byCode[regionCurrency[region]] ? regionCurrency[region] : base;
        }
    }
    apply(saved);

    document.addEventListener('click', (event) => {
        const option = event.target.closest('[data-currency]');
        if (!option) return;
        apply(option.dataset.currency);
        try { localStorage.setItem('skooline.currency', option.dataset.currency); } catch {}
    });
}

/* ------------------------------------------------------------------ Saved secrets
 * <button data-reveal-secret="STRIPE_SECRET" data-url="..."> asks for the PIN and shows the full
 * value for 30 seconds next to it (<code data-secret-value="STRIPE_SECRET">).
 */
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-reveal-secret]');
    if (!button) return;

    const name = button.dataset.revealSecret;
    const output = document.querySelector(`[data-secret-value="${name}"]`);
    const pin = window.prompt('Enter your PIN to show this value');
    if (!pin || !output) return;

    try {
        const response = await fetch(button.dataset.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ name, pin }),
        });
        const data = await response.json();
        if (!response.ok) return window.alert(data.error || data.message || 'Could not show the value.');

        const masked = output.textContent;
        output.textContent = data.value;
        output.classList.add('select-all');
        setTimeout(() => {
            output.textContent = masked;
            output.classList.remove('select-all');
        }, 30000);
    } catch {
        window.alert('Could not reach the server. Try again.');
    }
});

/* ------------------------------------------------------------------ AI setup
 * [data-ai-test] runs a tiny test call, [data-ai-models] loads the provider's model list,
 * [data-ai-test-all] tests every switched-on provider one after another.
 */
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;
const escapeHtml = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

const runAiTest = async (button) => {
    const key = button.dataset.key;
    const result = document.querySelector(`[data-ai-result="${key}"]`);
    const badge = document.querySelector(`[data-ai-badge="${key}"]`);
    button.classList.add('is-busy');
    button.disabled = true;
    result.textContent = 'Testing…';
    try {
        const response = await fetch(button.dataset.aiTest, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
        const data = await response.json();
        if (data.ok) {
            result.innerHTML = `<span class="font-semibold text-success">✓ Working</span> · ${data.ms} ms · replied "${escapeHtml(data.reply)}"`;
            badge.className = 'badge badge-success';
            badge.textContent = 'Working';
        } else {
            result.innerHTML = `<span class="font-semibold text-danger">✗ ${escapeHtml(data.title || 'Error')}</span> — ${escapeHtml(data.explanation || data.message || '')}`
                + (data.detail ? `<span class="mt-1 block font-mono break-words">${escapeHtml(data.detail)}</span>` : '');
            badge.className = 'badge badge-danger';
            badge.textContent = data.title || 'Error';
        }
    } catch {
        result.textContent = 'Could not reach the server.';
    } finally {
        button.classList.remove('is-busy');
        button.disabled = false;
    }
};

document.addEventListener('click', async (event) => {
    const test = event.target.closest('[data-ai-test]');
    if (test) return runAiTest(test);

    if (event.target.closest('[data-ai-test-all]')) {
        for (const button of document.querySelectorAll('[data-ai-enabled] [data-ai-test]:not([disabled])')) {
            await runAiTest(button);
        }
        return;
    }

    const load = event.target.closest('[data-ai-models]');
    if (load) {
        const status = document.querySelector(`[data-ai-models-status="${load.dataset.target}"]`);
        status.textContent = 'Loading…';
        try {
            const data = await (await fetch(load.dataset.aiModels, { headers: { Accept: 'application/json' } })).json();
            if (!data.ok) {
                status.textContent = `${data.title}: ${data.explanation}`;
                return;
            }
            document.getElementById(load.dataset.target).innerHTML = data.models.map((m) => `<option value="${escapeHtml(m)}">`).join('');
            status.textContent = `${data.models.length} models available — click the model field to choose.`;
        } catch {
            status.textContent = 'Could not load models.';
        }
    }
});

/* ------------------------------------------------------------------ School AI assistant
 * Keeps the conversation in the page (sent back with each question) and shows a Confirm card
 * when the assistant proposes a change.
 */
const chat = document.querySelector('[data-ai-chat]');
if (chat) {
    const list = chat.querySelector('[data-ai-messages]');
    const form = chat.querySelector('[data-ai-form]');
    const input = chat.querySelector('[data-ai-input]');
    const history = [];

    const bubble = (role, html) => {
        const row = document.createElement('div');
        row.className = role === 'user' ? 'flex justify-end' : 'flex gap-3';
        row.innerHTML = role === 'user'
            ? `<div class="max-w-[42rem] rounded-lg rounded-tr-none bg-ink px-4 py-3 text-sm whitespace-pre-line text-white">${html}</div>`
            : `<span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand text-white">✦</span><div class="ai-prose max-w-[42rem] min-w-0 rounded-lg rounded-tl-none border border-line bg-white px-4 py-3 text-sm">${html}</div>`;
        list.append(row);
        list.scrollTop = list.scrollHeight;
        return row;
    };

    const actionCard = (action) => {
        const card = document.createElement('div');
        card.className = 'ml-11 max-w-[42rem] rounded-lg border border-brand/40 bg-brand-tint/40 p-4';
        card.innerHTML = `<p class="text-xs font-semibold tracking-wide text-brand-text uppercase">Suggested change</p>
            <p class="mt-1 text-sm font-medium text-ink">${escapeHtml(action.summary)}</p>
            <div class="mt-3 flex gap-2"><button type="button" class="btn btn-primary btn-sm" data-confirm-ai>Confirm</button><button type="button" class="btn btn-ghost btn-sm" data-cancel-ai>Cancel</button></div>`;
        card.querySelector('[data-cancel-ai]').addEventListener('click', () => (card.innerHTML = '<p class="text-sm text-muted">Cancelled. Nothing was changed.</p>'));
        card.querySelector('[data-confirm-ai]').addEventListener('click', async (e) => {
            e.target.classList.add('is-busy');
            e.target.disabled = true;
            const response = await fetch(action.url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const data = await response.json().catch(() => ({}));
            card.innerHTML = response.ok
                ? `<p class="text-sm font-medium text-success">✓ ${escapeHtml(data.message)}</p>`
                : `<p class="text-sm font-medium text-danger">${escapeHtml(data.error || 'This change could not be made.')}</p>`;
        });
        list.append(card);
        list.scrollTop = list.scrollHeight;
    };

    const ask = async (question) => {
        bubble('user', escapeHtml(question));
        const thinking = bubble('assistant', '<span class="text-muted">Thinking…</span>');
        form.querySelector('[data-ai-send]').disabled = true;
        try {
            const response = await fetch(chat.dataset.askUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ question, history }),
            });
            const data = await response.json().catch(() => ({}));
            thinking.remove();
            if (!response.ok) {
                bubble('assistant', `<p class="text-danger">${escapeHtml(data.error || data.message || 'Something went wrong.')}</p>`);
                return;
            }
            bubble('assistant', data.html); // server-rendered Markdown with HTML stripped
            history.push({ role: 'user', content: question }, { role: 'assistant', content: data.answer });
            if (data.action) actionCard(data.action);
            chat.parentElement.querySelectorAll('[data-ai-used]').forEach((el) => (el.textContent = data.used));
            chat.parentElement.querySelectorAll('[data-ai-meter]').forEach((el) => (el.style.width = `${Math.min(100, Math.round((data.used / data.limit) * 100))}%`));
        } catch {
            thinking.remove();
            bubble('assistant', '<p class="text-danger">Could not reach the server. Try again.</p>');
        } finally {
            form.querySelector('[data-ai-send]').disabled = false;
        }
    };

    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        event.stopPropagation();
        const question = input.value.trim();
        if (!question) return;
        input.value = '';
        ask(question);
    });
    input?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
    });
    chat.querySelectorAll('[data-ai-suggestion]').forEach((button) => button.addEventListener('click', () => ask(button.textContent.trim())));
}

/* ------------------------------------------------------------------ QR codes
 * <div data-qr="otpauth://..."> becomes a QR code. The library loads only on pages that need it.
 */
const qrTargets = document.querySelectorAll('[data-qr]');
if (qrTargets.length) {
    import('qrcode-generator').then(({ default: qrcode }) => {
        qrTargets.forEach((el) => {
            const qr = qrcode(0, 'M');
            qr.addData(el.dataset.qr);
            qr.make();
            el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
        });
    });
}

/* ------------------------------------------------------------------ Forms */

// Auto-fill a slug field from a name field: <input data-slug-from="#name">
document.querySelectorAll('[data-slug-from]').forEach((slugInput) => {
    const source = document.querySelector(slugInput.dataset.slugFrom);
    if (!source) return;
    let touched = slugInput.value !== '';
    slugInput.addEventListener('input', () => (touched = slugInput.value !== ''));
    source.addEventListener('input', () => {
        if (touched) return;
        slugInput.value = source.value
            .toLowerCase()
            .normalize('NFKD')
            .replace(/[^a-z0-9\s-]/g, '')
            .trim()
            .replace(/[\s-]+/g, '-')
            .slice(0, 40)
            .replace(/-+$/, '');
        slugInput.dispatchEvent(new Event('change'));
    });
});

// Live preview text: <span data-preview-of="#slug" data-fallback="your-school">
document.querySelectorAll('[data-preview-of]').forEach((preview) => {
    const source = document.querySelector(preview.dataset.previewOf);
    if (!source) return;
    const render = () => (preview.textContent = source.value || preview.dataset.fallback || '');
    ['input', 'change'].forEach((e) => source.addEventListener(e, render));
    render();
});

// Show sections based on a radio/select value: <div data-show-when="billing_mode=paid">
const conditionalBlocks = document.querySelectorAll('[data-show-when]');
const refreshConditional = () => {
    conditionalBlocks.forEach((block) => {
        const [name, values] = block.dataset.showWhen.split('=');
        const field = document.querySelector(`[name="${name}"]:checked, select[name="${name}"]`);
        const visible = field && values.split('|').includes(field.value);
        block.toggleAttribute('hidden', !visible);
        block.querySelectorAll('input, select, textarea').forEach((el) => (el.disabled = !visible));
    });
};
if (conditionalBlocks.length) {
    document.addEventListener('change', refreshConditional);
    refreshConditional();
}

// Attendance: <button data-set-all="present"> picks that status for every student in the form.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-set-all]');
    if (!button) return;
    button.form?.querySelectorAll(`input[type="radio"][value="${button.dataset.setAll}"]`).forEach((radio) => {
        radio.checked = true;
    });
});

// "Tick all" box: <input type="checkbox" data-check-all="students[]"> ticks every box with that name in its form.
document.addEventListener('change', (event) => {
    const master = event.target.closest('[data-check-all]');
    if (!master) return;
    const scope = master.form ?? document;
    scope.querySelectorAll(`input[type="checkbox"][name="${master.dataset.checkAll}"]`).forEach((box) => {
        box.checked = master.checked;
    });
});

// Photo inputs: show the chosen image straight away: <input type="file" data-photo-input="name">
document.addEventListener('change', (event) => {
    const input = event.target.closest('[data-photo-input]');
    const file = input?.files?.[0];
    if (!file) return;
    const name = input.dataset.photoInput;
    const preview = document.querySelector(`[data-photo-preview="${name}"]`);
    preview.src = URL.createObjectURL(file);
    preview.classList.remove('hidden');
    document.querySelector(`[data-photo-placeholder="${name}"]`)?.classList.add('hidden');
    const label = document.querySelector(`[data-photo-name="${name}"]`);
    if (label) label.textContent = `${file.name} · ${(file.size / 1024 / 1024).toFixed(1)} MB${file.size > 2 * 1024 * 1024 ? ' — too large (max 2 MB)' : ''}`;
});

// Portal address availability while typing: <input data-address-check="/register/check-address">
document.querySelectorAll('[data-address-check]').forEach((input) => {
    const status = input.closest('div').parentElement.querySelector('[data-address-status]');
    if (!status) return;
    let timer;
    const check = () => {
        clearTimeout(timer);
        const slug = input.value.trim();
        if (slug.length < 3) return;
        timer = setTimeout(async () => {
            try {
                const response = await fetch(`${input.dataset.addressCheck}?slug=${encodeURIComponent(slug)}`, { headers: { Accept: 'application/json' } });
                const { available } = await response.json();
                status.textContent = available ? `✓ ${slug} is available` : `✗ ${slug} is taken or not allowed — try another`;
                status.className = available ? 'hint font-medium text-success' : 'hint font-medium text-danger';
            } catch {
                /* offline: the server checks again on submit */
            }
        }, 350);
    };
    ['input', 'change'].forEach((e) => input.addEventListener(e, check));
});

// Website "School login": send visitors to {APP_URL}/{school}/login
document.querySelectorAll('[data-school-finder]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const input = form.querySelector('input');
        const slug = input.value.trim().toLowerCase().replace(/[^a-z0-9-]/g, '');
        if (!slug) return input.focus();
        window.location.href = `${form.dataset.base || window.location.origin}/${slug}/login`;
    });
});

// Open conversation: check for new messages. Quick (5 s) while messages are arriving, then the wait grows
// up to a minute when nothing changes, and stops while the tab is hidden. Keeps server load low with many parents.
document.querySelectorAll('[data-poll]').forEach((list) => {
    const scrollDown = () => list.lastElementChild?.scrollIntoView({ block: 'nearest' });
    scrollDown();
    let wait = 5000;
    let timer;
    const schedule = () => { clearTimeout(timer); if (!document.hidden) timer = setTimeout(check, wait); };
    async function check() {
        try {
            const url = `${list.dataset.poll}?after=${encodeURIComponent(list.dataset.after || 0)}`;
            const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (res.ok) {
                const data = await res.json();
                list.dataset.after = data.last;
                if (data.html) {
                    list.insertAdjacentHTML('beforeend', data.html);
                    scrollDown();
                    wait = 5000;
                } else {
                    wait = Math.min(wait * 1.5, 60000);
                }
            }
        } catch {
            wait = Math.min(wait * 2, 60000); // offline for a moment
        }
        schedule();
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { wait = 5000; check(); } else clearTimeout(timer); });
    schedule();
});

// Small actions that used to be inline handlers (kept out of the HTML so the Content-Security-Policy can forbid inline script)
document.addEventListener('click', (event) => {
    const el = event.target.closest('[data-print], [data-reload], [data-dialog-open], [data-dialog-close]');
    if (!el) return;
    if (el.hasAttribute('data-print')) window.print();
    else if (el.hasAttribute('data-reload')) window.location.reload();
    else if (el.dataset.dialogOpen) document.querySelector(el.dataset.dialogOpen)?.showModal();
    else el.closest('dialog')?.close();
});
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-autosubmit]')) event.target.form?.requestSubmit();
});

/* ------------------------------------------------------------------ Live form checks
 * Problems show while filling a form, not only after sending it:
 * - password fields with data-rules="min:8 letter number" list their rules and tick each one off as it is met;
 * - a field with data-match="password" says whether it matches that field;
 * - other fields are checked when left (and again while being corrected): required, email, phone, lengths, ranges;
 * - a form with a problem is not sent; the first field with a problem gets the focus.
 * The server checks everything again. Forms can opt out with data-no-live-check.
 */
const ruleText = { min: (n) => `At least ${n} characters`, letter: () => 'A letter (a–z)', number: () => 'A number (0–9)', upper: () => 'A capital letter (A–Z)', symbol: () => 'A symbol, like ! or #' };
const ruleTest = { min: (v, n) => v.length >= Number(n), letter: (v) => /[a-z]/i.test(v), number: (v) => /\d/.test(v), upper: (v) => /[A-Z]/.test(v), symbol: (v) => /[^a-z0-9]/i.test(v) };
const parseRules = (input) => (input.dataset.rules || '').split(/\s+/).filter(Boolean).map((r) => { const [name, arg] = r.split(':'); return { name, arg }; });

const fieldLabel = (field) => {
    const label = field.id && document.querySelector(`label[for="${CSS.escape(field.id)}"]`);
    const text = (label?.childNodes[0]?.textContent || field.getAttribute('aria-label') || field.placeholder || 'this').trim();
    return text.replace(/\s*\*$/, '').replace(/\s*\(.*\)$/, '');
};
const lowerFirst = (s) => (/^[A-Z][a-z]/.test(s) ? s[0].toLowerCase() + s.slice(1) : s);

function liveMessage(field) {
    const v = field.validity;
    if (v.valid) return '';
    if (v.valueMissing) {
        if (field.type === 'checkbox') return 'Tick this to continue.';
        if (field.tagName === 'SELECT' || field.type === 'radio') return `Choose ${lowerFirst(fieldLabel(field))}.`;
        if (field.type === 'file') return 'Choose a file.';
        return `Enter ${lowerFirst(fieldLabel(field))}.`;
    }
    if (v.customError) return field.validationMessage;
    if (v.typeMismatch && field.type === 'email') return 'Enter an email like name@school.com.';
    if (v.typeMismatch) return 'Check this entry.';
    if (v.tooShort) return `Use at least ${field.minLength} characters (now ${field.value.length}).`;
    if (v.tooLong) return `Use at most ${field.maxLength} characters.`;
    if (v.rangeUnderflow) return `Enter ${field.min} or more.`;
    if (v.rangeOverflow) return `Enter ${field.max} or less.`;
    if (v.stepMismatch) return field.step === '1' || !field.step ? 'Enter a whole number.' : 'Check the number.';
    if (v.badInput) return field.type === 'number' ? 'Enter a number.' : 'Check this entry.';
    if (v.patternMismatch) return field.title || 'Check the format.';
    return field.validationMessage;
}

// Extra checks the browser can't do by itself.
function customCheck(field) {
    let message = '';
    if (field.matches('[data-rules]') && field.value !== '') {
        const missing = parseRules(field).filter((r) => !ruleTest[r.name]?.(field.value, r.arg));
        const short = { min: (n) => `at least ${n} characters`, letter: () => 'a letter', number: () => 'a number', upper: () => 'a capital letter', symbol: () => 'a symbol' };
        if (missing.length) message = 'Add ' + missing.map((r) => short[r.name]?.(r.arg) ?? r.name).join(' and ') + '.';
    } else if (field.matches('[data-match]') && field.value !== '') {
        const other = field.form?.querySelector(`[name="${CSS.escape(field.dataset.match)}"]`);
        if (other && other.value !== field.value) message = "The two passwords don't match yet.";
    } else if (field.type === 'tel' && field.value.trim() !== '') {
        const digits = field.value.replace(/\D/g, '').length;
        if (digits < 10 || digits > 13) message = 'Enter a full phone number, like 0300 1234567.';
    }
    field.setCustomValidity(message);
}

function messageEl(field) {
    const box = field.closest('[data-field]') || field.parentElement;
    let el = box.querySelector(':scope > .error[data-live]');
    if (!el) {
        el = document.createElement('p');
        el.className = 'error';
        el.dataset.live = '';
        el.id = (field.id || field.name.replace(/\W/g, '-')) + '-live-error';
        el.setAttribute('aria-live', 'polite');
        box.append(el);
    }
    return el;
}

function showState(field) {
    customCheck(field);
    const message = liveMessage(field);
    const box = field.closest('[data-field]') || field.parentElement;
    box.querySelectorAll(':scope > .error:not([data-live])').forEach((el) => el.remove()); // the server's old message
    const el = messageEl(field);
    el.textContent = message;
    el.hidden = !message;
    field.classList.toggle('input-error', !!message);
    message ? field.setAttribute('aria-invalid', 'true') : field.removeAttribute('aria-invalid');
    if (message) field.setAttribute('aria-describedby', el.id);
    return !message;
}

// Password rule checklists, built under each password field that has data-rules.
document.querySelectorAll('input[data-rules]').forEach((input) => {
    const list = document.createElement('ul');
    list.className = 'password-rules';
    list.setAttribute('aria-label', 'Password rules');
    const items = parseRules(input).map((rule) => {
        const li = document.createElement('li');
        li.textContent = ruleText[rule.name]?.(rule.arg) ?? rule.name;
        list.append(li);
        return [rule, li];
    });
    const hint = input.parentElement.querySelector(':scope > .hint');
    if (hint && /^At least \d+ characters/.test(hint.textContent.trim())) hint.hidden = true; // the checklist says it better
    (hint || input).after(list);
    const update = () => items.forEach(([rule, li]) => li.classList.toggle('is-met', ruleTest[rule.name]?.(input.value, rule.arg) ?? false));
    input.addEventListener('input', update);
    update();
});

const liveFields = 'input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea';
document.addEventListener('focusout', (event) => {
    const field = event.target;
    if (!field.matches?.(liveFields) || !field.form || field.form.matches('[data-no-live-check]') || (field.form.getAttribute('method') || 'get').toLowerCase() === 'get') return;
    if (field.value === '' && !field.dataset.touched && !field.required) return;
    field.dataset.touched = '1';
    showState(field);
});
document.addEventListener('input', (event) => {
    const field = event.target;
    if (!field.matches?.(liveFields) || !field.form) return;
    if (field.dataset.touched || field.matches('[data-rules], [data-match]') && field.value.length > 0 && field.dataset.touched) showState(field);
    // Typing a new password re-checks its confirmation.
    if (field.matches('[data-rules]')) field.form.querySelectorAll(`[data-match="${CSS.escape(field.name)}"]`).forEach((c) => c.dataset.touched && showState(c));
});
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || (form.getAttribute('method') || 'get').toLowerCase() === 'get' || form.matches('[data-no-live-check]')) return;
    const fields = [...form.querySelectorAll(liveFields)].filter((f) => !f.disabled && f.offsetParent !== null);
    let first = null;
    fields.forEach((f) => { f.dataset.touched = '1'; if (!showState(f) && !first) first = f; });
    if (first) {
        event.preventDefault();
        event.stopImmediatePropagation();
        first.focus();
        first.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
}, true);
// Our messages replace the browser's own pop-ups.
document.querySelectorAll('form[method="POST"], form[method="post"]').forEach((form) => { if (!form.matches('[data-no-live-check]')) form.noValidate = true; });

/* ------------------------------------------------------------------ School admin jobs
 * Admins & access form: picking a ready job ticks its modules (only those the school can give)
 * and fills the job title, unless the principal typed their own title.
 */
const adminRoles = document.querySelector('[data-admin-roles]');
if (adminRoles) {
    const form = adminRoles.closest('form');
    const title = form.querySelector('[data-job-title]');
    const boxes = [...form.querySelectorAll('[data-module]')];
    const cards = [...adminRoles.querySelectorAll('[data-admin-role]')];
    const titles = cards.map((c) => c.dataset.adminRole);
    const sync = () => {
        const ticked = boxes.filter((b) => b.checked).map((b) => b.value).sort().join();
        cards.forEach((c) => {
            const wanted = JSON.parse(c.dataset.modules).filter((m) => boxes.some((b) => b.value === m && !b.disabled)).sort().join();
            c.setAttribute('aria-pressed', String(wanted !== '' && wanted === ticked && title.value.trim() === c.dataset.adminRole));
        });
    };
    cards.forEach((card) => card.addEventListener('click', () => {
        const mods = JSON.parse(card.dataset.modules);
        boxes.forEach((b) => { if (!b.disabled) b.checked = mods.includes(b.value); });
        if (title.value.trim() === '' || titles.includes(title.value.trim())) title.value = card.dataset.adminRole;
        sync();
    }));
    form.addEventListener('change', sync);
    title.addEventListener('input', sync);
    sync();
}

// Subjects of each class: a class name in the grid's header ticks or clears its whole column.
document.querySelectorAll('[data-subject-grid]').forEach((grid) => {
    grid.addEventListener('click', (event) => {
        const head = event.target.closest('[data-grid-col]');
        if (!head) return;
        const boxes = grid.querySelectorAll(`input[data-col="${head.dataset.gridCol}"]`);
        const tick = [...boxes].some((box) => !box.checked);
        boxes.forEach((box) => { box.checked = tick; });
    });
});

// Admit form, first fee voucher: show each fee's amount for the chosen class and the total.
document.querySelectorAll('[data-first-voucher]').forEach((card) => {
    const form = card.closest('form');
    const amounts = JSON.parse(card.dataset.amounts || '{}');
    const sectionClass = JSON.parse(card.dataset.sectionClass || '{}');
    const currency = card.dataset.currency || '';
    const section = form?.querySelector('[name="section_id"]');
    const on = card.querySelector('[data-voucher-on]');
    const body = card.querySelector('[data-voucher-body]');
    const lines = card.querySelector('[data-voucher-lines]');
    const pick = card.querySelector('[data-voucher-pick]');
    const fmt = (n) => `${currency} ${Math.round(n).toLocaleString('en-US')}`;

    const update = () => {
        body.hidden = !on.checked;
        const classAmounts = amounts[sectionClass[section?.value]] || null;
        pick.hidden = !!classAmounts;
        lines.hidden = !classAmounts;
        if (!classAmounts) {
            pick.textContent = section?.value ? 'No fee is set for this class yet (Fees → Fee structure).' : 'Choose the class above to see the amounts.';
            return;
        }
        let total = 0;
        lines.querySelectorAll('[data-head]').forEach((row) => {
            const amount = classAmounts[row.dataset.head] || 0;
            row.hidden = amount <= 0;
            row.querySelector('[data-amount]').textContent = fmt(amount);
            if (amount > 0 && row.querySelector('input').checked) total += amount;
        });
        card.querySelector('[data-total]').textContent = fmt(total);
    };
    card.addEventListener('change', update);
    section?.addEventListener('change', update);
    update();
});

// Class marks sheet: Enter/↑/↓ move between students, ←/→ between subjects (at the ends of the
// text), each row's total updates as you type, and marks above the maximum turn red at once.
document.querySelectorAll('[data-marks-sheet]').forEach((sheet) => {
    const cell = (r, c) => sheet.querySelector(`input[data-r="${r}"][data-c="${c}"]`);
    const valid = (input) => {
        const v = input.value.trim().toUpperCase();
        return v === '' || ['A', 'AB', 'ABS'].includes(v) || (/^\d+(\.\d+)?$/.test(v) && Number(v) <= Number(input.dataset.max));
    };
    const total = (row) => {
        let sum = 0;
        row.querySelectorAll('input[data-max]').forEach((input) => { const n = Number(input.value); if (input.value.trim() !== '' && !Number.isNaN(n)) sum += n; });
        row.querySelector('[data-total]').textContent = sum ? String(Math.round(sum * 100) / 100) : '–';
    };
    sheet.querySelectorAll('[data-row]').forEach(total);

    sheet.addEventListener('input', (event) => {
        const input = event.target.closest('input[data-max]');
        if (!input) return;
        input.classList.toggle('input-error', !valid(input));
        total(input.closest('[data-row]'));
    });
    sheet.addEventListener('focusin', (event) => event.target.matches?.('input[data-max]') && setTimeout(() => event.target.select()));
    sheet.addEventListener('keydown', (event) => {
        const input = event.target.closest('input[data-max]');
        if (!input) return;
        const r = Number(input.dataset.r);
        const c = Number(input.dataset.c);
        // Like a spreadsheet: with the box's text selected (as it is on arrival), arrows move on.
        const atStart = input.selectionStart === 0;
        const atEnd = input.selectionEnd === input.value.length;
        const next = {
            Enter: () => cell(r + 1, c), ArrowDown: () => cell(r + 1, c), ArrowUp: () => cell(r - 1, c),
            ArrowRight: () => (atEnd ? cell(r, c + 1) : null), ArrowLeft: () => (atStart ? cell(r, c - 1) : null),
        }[event.key]?.();
        if (event.key === 'Enter') event.preventDefault(); // Enter moves on; the Save button saves
        if (next) { event.preventDefault(); next.focus(); next.select(); }
    });
});

// The bell: re-check the unread count every minute while the tab is open, without reloading.
document.querySelectorAll('[data-bell]').forEach((bell) => {
    const badge = bell.querySelector('[data-bell-count]');
    const check = async () => {
        if (document.hidden) return;
        try {
            const res = await fetch(bell.dataset.bellUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) return;
            const { unread } = await res.json();
            badge.textContent = unread > 99 ? '99+' : String(unread);
            badge.hidden = !unread;
            bell.setAttribute('aria-label', unread ? `Notifications, ${unread} new` : 'Notifications');
        } catch { /* offline: try again next minute */ }
    };
    setInterval(check, 60000);
    document.addEventListener('visibilitychange', check);
});
