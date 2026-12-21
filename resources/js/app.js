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
    const ov = [...document.querySelectorAll('[data-modal]')].find((m) => !m.hidden);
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
