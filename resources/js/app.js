import './bootstrap';

// Mobile sidebar toggle
document.addEventListener('click', (e) => {
    if (e.target.closest('[data-nav-toggle]')) {
        document.body.classList.toggle('nav-open');
    } else if (!e.target.closest('.side')) {
        document.body.classList.remove('nav-open');
    }
});

// Modals (.ov > .modal): [data-open-modal="id"] opens, [data-close-modal], a click outside
// or Esc closes. A modal with data-close-href (e.g. editing via ?edit=) goes there instead.
const closeModal = (ov) => {
    if (ov.dataset.closeHref) {
        window.location.href = ov.dataset.closeHref;
        return;
    }
    ov.hidden = true;
};
document.addEventListener('click', (e) => {
    const opener = e.target.closest('[data-open-modal]');
    if (opener) {
        const ov = document.getElementById(opener.dataset.openModal);
        if (ov) {
            ov.hidden = false;
            ov.querySelector('input:not([type=hidden]), select, textarea')?.focus();
        }
        return;
    }
    const ov = e.target.closest('[data-modal]');
    if (ov && (e.target === ov || e.target.closest('[data-close-modal]'))) closeModal(ov);
});
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const ov = [...document.querySelectorAll('[data-modal]')].reverse().find((m) => !m.hidden); // the top one (a confirm over a form)
    if (ov) closeModal(ov);
});
document.querySelectorAll('[data-modal]:not([hidden])').forEach((ov) => ov.querySelector('input:not([type=hidden]), select')?.focus());

// Country → region → city (partials/place-fields): a select offers only the options under the
// chosen parent and is disabled while there is nothing to choose. The address shows them put together
// (the server composes it the same way: App\Support\Address).
document.querySelectorAll('[data-place]').forEach((box) => {
    const [country, region, city] = ['country_id', 'region_id', 'city_id'].map((n) => box.querySelector(`[name=${n}]`));
    const all = new Map([region, city].map((s) => [s, [...s.options].filter((o) => o.value)]));
    const narrow = (select, parent) => {
        const chosen = select.value;
        const options = all.get(select).filter((o) => o.dataset.parent === parent);
        select.replaceChildren(select.options[0], ...options); // options are taken out: hiding them fails in Safari
        select.value = options.some((o) => o.value === chosen) ? chosen : '';
        select.disabled = !options.length;
    };
    const district = box.querySelector('[name=district]');
    const address = box.querySelector('#address');
    const compose = () => {
        const picked = [country, region, city].map((s) => (s.value ? s.selectedOptions[0].text : ''));
        address.value = region.value ? [...picked, district.value.trim()].filter(Boolean).join(', ') : '';
    };
    const update = () => {
        narrow(region, country.value);
        narrow(city, region.value);
        compose();
    };
    country.addEventListener('change', update);
    region.addEventListener('change', update);
    city.addEventListener('change', compose);
    district.addEventListener('input', compose);
    update();
});

// Area/spot select that follows a branch select: only the chosen branch's options are offered.
document.querySelectorAll('select[data-inside]').forEach((select) => {
    const branch = document.getElementById(select.dataset.inside);
    if (!branch) return;
    const groups = [...select.querySelectorAll('optgroup')];
    const narrow = () => {
        const chosen = select.value;
        // No branch chosen yet (e.g. moving inside the devices' own branch): every branch stays listed.
        const shown = groups.filter((g) => !branch.value || g.dataset.branch === branch.value);
        select.replaceChildren(select.options[0], ...shown); // taken out: hiding options fails in Safari
        select.value = shown.some((g) => [...g.children].some((o) => o.value === chosen)) ? chosen : '';
    };
    branch.addEventListener('change', narrow);
    narrow();
});

// Buttons for ticked rows ([data-needs-pick], form="<id>"): disabled until a checkbox of the same form is ticked,
// with the number in their [data-picked]. [data-pick-all] ticks every row of its table. Rows may be loaded later:
// send a "picks-loaded" event to the document then.
const formBoxes = (id) => [...document.querySelectorAll('input[type="checkbox"][form]')].filter((b) => b.getAttribute('form') === id);
const showPicks = () => {
    document.querySelectorAll('[data-needs-pick][form]').forEach((button) => {
        const boxes = formBoxes(button.getAttribute('form'));
        const n = boxes.filter((b) => b.checked).length;
        button.disabled = n === 0;
        const count = button.querySelector('[data-picked]');
        if (count) count.textContent = n ? `(${n})` : '';
        const all = boxes[0]?.closest('table')?.querySelector('[data-pick-all]');
        if (all) all.checked = n > 0 && n === boxes.length;
    });
};
if (document.querySelector('[data-needs-pick][form]')) {
    document.addEventListener('change', (e) => {
        if (e.target.matches('[data-pick-all]')) {
            e.target.closest('table').querySelectorAll('tbody input[type="checkbox"][form]').forEach((b) => { b.checked = e.target.checked; });
        }
        showPicks();
    });
    document.addEventListener('picks-loaded', showPicks);
    window.addEventListener('pageshow', showPicks); // coming back, the browser may restore the ticks
    showPicks();
}

// Brands follow the category: a brand select marked data-brand-filter shows only the options whose data-fits
// lists the category chosen in the nearest [data-brand-category] select (set by the super admin).
// On page load a brand already chosen is kept even if it doesn't fit; changing the category clears it.
{
    const categoryOf = brand => {
        for (let el = brand.parentElement; el; el = el.parentElement) {
            const cat = el.querySelector('[data-brand-category]');
            if (cat) return cat;
        }
        return null;
    };
    const fit = (brand, keep = false) => {
        const cat = categoryOf(brand)?.value ?? '';
        for (const opt of brand.options) {
            if (!opt.value) continue;
            const ok = cat !== '' && (opt.dataset.fits ?? '').split(',').includes(cat);
            opt.hidden = opt.disabled = !ok && !(keep && opt.selected);
        }
        if (brand.selectedOptions[0]?.disabled) brand.value = '';
    };
    window.fitBrands = (root = document, keep = true) => root.querySelectorAll('select[data-brand-filter]').forEach(b => fit(b, keep));
    document.addEventListener('change', e => {
        if (!e.target.matches('[data-brand-category]')) return;
        for (let el = e.target.parentElement; el; el = el.parentElement) {
            const brands = el.querySelectorAll('select[data-brand-filter]');
            if (brands.length) { brands.forEach(b => categoryOf(b) === e.target && fit(b)); break; }
        }
    });
    window.fitBrands();
}

// "Saved" toast: goes away by itself, or on ✕.
document.querySelectorAll('[data-toast]').forEach((toast) => {
    const hide = () => toast.remove();
    const timer = setTimeout(hide, 6000);
    toast.addEventListener('mouseenter', () => clearTimeout(timer));
    toast.querySelector('[data-toast-close]')?.addEventListener('click', hide);
});

// Search box in the top bar: "/" or Ctrl/Cmd+K puts the cursor there. While typing it offers the menu pages
// that match (↑ ↓ and Enter open one); Enter without a choice searches the company's data on the server.
{
    const form = document.querySelector('[data-gsearch]');
    if (form) {
        const input = form.querySelector('input'), list = form.querySelector('.gsearch-list');
        const pages = [...document.querySelectorAll('.side a[href]')].map((a) => {
            const copy = a.cloneNode(true);
            copy.querySelector('.cnt')?.remove();
            const group = a.classList.contains('sub') ? a.closest('details')?.querySelector('summary')?.textContent.trim() : '';
            return { label: (group ? `${group} › ` : '') + copy.textContent.trim(), href: a.href };
        });
        let picked = -1;
        const rows = () => [...list.querySelectorAll('a')];
        const mark = () => rows().forEach((r, i) => r.classList.toggle('on', i === picked));
        const render = () => {
            const q = input.value.trim().toLowerCase();
            picked = -1;
            const found = q ? pages.filter((p) => p.label.toLowerCase().includes(q)).slice(0, 7) : [];
            list.replaceChildren(...found.map((p) => {
                const a = document.createElement('a');
                a.href = p.href;
                a.textContent = p.label;
                return a;
            }));
            list.hidden = !found.length;
        };
        input.addEventListener('input', render);
        input.addEventListener('focus', render);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { list.hidden = true; input.blur(); return; }
            if (list.hidden || !['ArrowDown', 'ArrowUp', 'Enter'].includes(e.key)) return;
            if (e.key === 'Enter') {
                if (picked >= 0) { e.preventDefault(); window.location.href = rows()[picked].href; }
                return;
            }
            e.preventDefault();
            const n = rows().length;
            picked = e.key === 'ArrowDown' ? (picked + 1) % n : (picked <= 0 ? n - 1 : picked - 1);
            mark();
        });
        document.addEventListener('click', (e) => { if (!form.contains(e.target)) list.hidden = true; });
        document.addEventListener('keydown', (e) => {
            const typing = e.target.closest('input, textarea, select, [contenteditable]');
            if (((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') || (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey)) {
                e.preventDefault();
                input.focus();
                input.select();
            }
        });
    }
}

// Confirm before deleting (any form with _method=DELETE) or before a form marked data-confirm="question":
// the layout's #confirm-modal asks; "yes" sends the form with the button that was pressed.
{
    const ov = document.getElementById('confirm-modal');
    let waiting = null;
    if (ov) {
        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (form.dataset.confirmed === '1') return;
            const deletes = form.querySelector('input[name="_method"][value="DELETE" i]');
            if (!deletes && form.dataset.confirm === undefined) return;
            e.preventDefault();
            waiting = { form, submitter: e.submitter };
            ov.querySelector('[data-confirm-text]').textContent = form.dataset.confirm || ov.dataset.deleteText;
            const yes = ov.querySelector('[data-confirm-yes]');
            yes.textContent = deletes ? ov.dataset.deleteLabel : ov.dataset.yesLabel;
            yes.classList.toggle('danger', !!deletes);
            ov.hidden = false;
            yes.focus();
        }, true);
        ov.querySelector('[data-confirm-yes]').addEventListener('click', () => {
            if (!waiting) return;
            const { form, submitter } = waiting;
            waiting = null;
            ov.hidden = true;
            form.dataset.confirmed = '1';
            form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
        });
    }
}

// Image picker ([data-image-pick], the company logo): the chosen file is shown at once, before saving;
// "Remove" clears it and ticks the hidden remove flag.
document.querySelectorAll('[data-image-pick]').forEach((box) => {
    const q = (name) => box.querySelector(`[data-image-${name}]`);
    const [input, img, empty, remove, flag, label, name] = ['input', 'preview', 'empty', 'remove', 'flag', 'label', 'name'].map(q);
    const show = (src) => {
        img.hidden = !src;
        empty.hidden = !!src;
        remove.hidden = !src;
        if (src) img.src = src;
        label.textContent = src ? label.dataset.change : label.dataset.new;
    };
    input.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) return;
        flag.checked = false;
        name.textContent = file.name;
        show(URL.createObjectURL(file));
    });
    remove.addEventListener('click', () => {
        input.value = '';
        name.textContent = '';
        flag.checked = true;
        show('');
    });
});

// Public site: the menu button on a narrow screen, and the feature tabs on the home page
// (without scripts every group shows, one under another).
document.querySelectorAll('[data-site-menu]').forEach((button) => {
    const nav = document.getElementById(button.getAttribute('aria-controls'));
    button.addEventListener('click', () => button.setAttribute('aria-expanded', String(nav.classList.toggle('open'))));
});
document.querySelectorAll('[data-site-tabs]').forEach((list) => {
    const tabs = [...list.querySelectorAll('[role=tab]')];
    const pick = (chosen) => tabs.forEach((tab) => {
        tab.setAttribute('aria-selected', String(tab === chosen));
        tab.tabIndex = tab === chosen ? 0 : -1;
        document.getElementById(tab.getAttribute('aria-controls')).hidden = tab !== chosen;
    });
    list.parentElement.classList.add('tabs-on');
    tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => pick(tab));
        tab.addEventListener('keydown', (e) => {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
            if (!step) return;
            const next = tabs[(i + step + tabs.length) % tabs.length];
            pick(next);
            next.focus();
        });
    });
    pick(tabs[0]);
});

// Model form: the hint under "Depreciation, % per year" names the chosen category's rate.
document.querySelectorAll('[data-rate-hint]').forEach((box) => {
    const rates = JSON.parse(box.dataset.rates || '{}');
    const text = box.querySelector('[data-rate-text]');
    const category = box.closest('form')?.querySelector('[name=category_id]');
    const input = box.querySelector('input');
    if (!category) return;
    const show = () => {
        const rate = rates[category.value];
        text.textContent = rate == null ? text.dataset.none : text.dataset.set.replace(':rate', rate);
        input.placeholder = rate == null ? '' : rate;
    };
    category.addEventListener('change', show);
    show();
});
