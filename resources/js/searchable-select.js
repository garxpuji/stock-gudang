// Keep the original select as the source of truth for Alpine, form validation and submission.
// One delegated popup also handles selects created later by x-for and x-if.
const normalize = value => value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase().trim();

const termsFor = query => normalize(query).split(/\s+/);
const containsAll = (text, terms) => terms.every(term => text.includes(term));

export function matchesSearch(label, query) {
    return containsAll(normalize(label), termsFor(query));
}

export function initSearchableSelects() {
    const panel = document.getElementById('select-search');
    if (!panel) return;

    const input = panel.querySelector('input');
    const list = panel.querySelector('[role="listbox"]');
    const empty = panel.querySelector('[role="status"]');
    let select = null;
    let choices = [];
    let matches = [];
    let active = -1;

    function close(restoreFocus = false) {
        if (!select) return;
        const origin = select;
        select = null;
        origin.removeAttribute('aria-expanded');
        origin.removeAttribute('aria-controls');
        panel.hidden = true;
        input.removeAttribute('aria-activedescendant');
        list.replaceChildren();
        choices = matches = [];
        if (restoreFocus) origin.focus({ preventScroll: true });
    }

    function position() {
        if (!select) return;
        const rect = select.getBoundingClientRect();
        const viewport = window.visualViewport;
        const top = viewport?.offsetTop ?? 0;
        const bottom = top + (viewport?.height ?? window.innerHeight);
        const width = Math.min(Math.max(rect.width, 260), document.documentElement.clientWidth - 16);
        // A phone keyboard may cover the select temporarily. Keep search within the visible area.
        if (!rect.width || rect.bottom < 0 || rect.top > window.innerHeight) return close();

        const below = bottom - rect.bottom;
        const above = rect.top - top;
        const up = below < 260 && above > below;
        const maxHeight = Math.min(352, Math.max(140, (up ? above : below) - 14));
        panel.style.width = width + 'px';
        panel.style.maxHeight = maxHeight + 'px';
        panel.style.left = Math.max(8, Math.min(rect.left, document.documentElement.clientWidth - width - 8)) + 'px';
        const y = up ? rect.top - panel.offsetHeight - 5 : rect.bottom + 5;
        panel.style.top = Math.max(top + 4, Math.min(y, bottom - panel.offsetHeight - 4)) + 'px';
    }

    function highlight(index) {
        list.children[active]?.classList.remove('is-active');
        active = index;
        const current = list.children[index];
        if (!current) {
            input.removeAttribute('aria-activedescendant');
            return;
        }
        current.classList.add('is-active');
        input.setAttribute('aria-activedescendant', current.id);
        current.scrollIntoView({ block: 'nearest' });
    }

    function filter() {
        const terms = termsFor(input.value);
        matches = choices.filter(choice => containsAll(choice.text, terms));
        const items = document.createDocumentFragment();
        for (const { option } of matches) {
            const row = document.createElement('div');
            row.id = 'select-result-' + option.index;
            row.setAttribute('role', 'option');
            row.setAttribute('aria-selected', String(option.selected));
            row.textContent = option.label;
            items.append(row);
        }
        list.replaceChildren(items);
        empty.hidden = matches.length !== 0;
        position();
        const selected = matches.findIndex(choice => choice.option.selected);
        highlight(matches.length ? Math.max(0, selected) : -1);
    }

    function open(target, query = '') {
        if (select === target) return;
        close();
        select = target;
        choices = Array.from(select.options)
            .filter(option => !option.hidden && !option.matches(':disabled') && !(select.required && option.value === ''))
            .map(option => ({ option, text: normalize(option.label + ' ' + (option.dataset.search ?? '')) }));
        select.setAttribute('aria-expanded', 'true');
        select.setAttribute('aria-controls', list.id);
        input.placeholder = select.dataset.searchPlaceholder || 'Cari pilihan…';
        input.setAttribute('aria-label', input.placeholder);
        input.value = query;
        panel.hidden = false;
        filter();
        input.focus({ preventScroll: true });
    }

    function choose(index) {
        const target = select;
        const option = matches[index]?.option;
        if (!target || !option) return;
        close(true);
        if (!target.isConnected || target.matches(':disabled') || !target.contains(option) || option.selected) return;
        target.selectedIndex = option.index;
        target.dispatchEvent(new Event('input', { bubbles: true }));
        target.dispatchEvent(new Event('change', { bubbles: true }));
    }

    const isSelect = target => target instanceof HTMLSelectElement && !target.multiple
        && target.size <= 1 && !target.matches(':disabled');

    document.addEventListener('mousedown', event => {
        if (event.button === 0 && isSelect(event.target)) event.preventDefault();
    });
    document.addEventListener('click', event => {
        if (!isSelect(event.target)) return;
        event.preventDefault();
        if (select === event.target) close(true);
        else open(event.target);
    });
    document.addEventListener('keydown', event => {
        if (!isSelect(event.target) || event.ctrlKey || event.metaKey || event.isComposing) return;
        const type = event.key.length === 1 && event.key !== ' ' && !event.altKey;
        if (type || [' ', 'Enter', 'ArrowUp', 'ArrowDown', 'F4'].includes(event.key)) {
            event.preventDefault();
            open(event.target, type ? event.key : '');
        }
    });
    input.addEventListener('input', filter);
    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Tab') return close(true);
        if (!['ArrowUp', 'ArrowDown', 'Enter', 'Escape'].includes(event.key)) return;
        event.preventDefault();
        event.stopPropagation();
        if (event.key === 'Escape') close(true);
        else if (event.key === 'Enter') choose(active);
        else if (matches.length) {
            const offset = event.key === 'ArrowDown' ? 1 : -1;
            highlight((active + offset + matches.length) % matches.length);
        }
    });

    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        if (event.target.parentElement === list) choose(Array.prototype.indexOf.call(list.children, event.target));
    });
    for (const name of ['pointerdown', 'focusin']) {
        document.addEventListener(name, event => {
            if (select && !panel.contains(event.target) && event.target !== select) close();
        });
    }
    document.addEventListener('scroll', event => {
        if (select && !panel.contains(event.target)) position();
    }, true);
    window.addEventListener('resize', position);
    window.visualViewport?.addEventListener('resize', position);
    window.visualViewport?.addEventListener('scroll', position);
    window.addEventListener('pagehide', () => close());
}
