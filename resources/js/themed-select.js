// Keep native selects as the form/data source; render their menus in the app theme.
const controls = new Map();
let opened = null;
let sequence = 0;

function closeMenu() {
    if (!opened) return;
    const current = opened;
    opened = null;
    current.button.setAttribute('aria-expanded', 'false');
    current.button.removeAttribute('aria-activedescendant');
    if (current.panel.hasAttribute('popover') && typeof current.panel.hidePopover === 'function') {
        try { current.panel.hidePopover(); } catch { current.panel.removeAttribute('popover'); }
    }
    current.panel.hidden = true;
}

function enhance(select) {
    if (controls.has(select) || select.multiple || select.size > 1) return;
    const uid = `studio-select-${++sequence}`;
    const wrapper = document.createElement('span');
    wrapper.className = 'studio-select';
    const button = document.createElement('button');
    button.type = 'button';
    button.id = `${uid}-control`;
    button.className = 'studio-select-trigger';
    button.dataset.selectTrigger = '';
    button.setAttribute('role', 'combobox');
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', `${uid}-list`);
    const text = document.createElement('span');
    text.className = 'studio-select-value';
    const arrow = document.createElement('span');
    arrow.className = 'studio-select-arrow';
    arrow.setAttribute('aria-hidden', 'true');
    button.append(text, arrow);
    const labels = [...select.labels];
    const labelIds = labels.map((label, i) => {
        if (!label.id) label.id = `${uid}-label-${i}`;
        // Wrapping labels must not include the selected text in the accessible name.
        if (label.contains(select)) {
            const caption = document.createElement('span');
            caption.id = `${uid}-caption-${i}`;
            caption.textContent = [...label.childNodes].filter(n => n.nodeType === Node.TEXT_NODE).map(n => n.textContent).join(' ').trim();
            if (caption.textContent) {
                label.prepend(caption);
                [...label.childNodes].filter(n => n.nodeType === Node.TEXT_NODE).forEach(n => n.remove());
                return caption.id;
            }
        }
        label.addEventListener('click', event => {
            if (!wrapper.contains(event.target)) { event.preventDefault(); button.focus(); }
        });
        return label.id;
    });
    if (select.getAttribute('aria-label')) button.setAttribute('aria-label', select.getAttribute('aria-label'));
    else if (labelIds.length) button.setAttribute('aria-labelledby', labelIds.join(' '));
    else button.setAttribute('aria-label', select.name || 'Pilih opsi');
    const panel = document.createElement('div');
    panel.className = 'studio-select-menu';
    panel.id = `${uid}-list`;
    panel.setAttribute('role', 'listbox');
    if (button.hasAttribute('aria-labelledby')) panel.setAttribute('aria-labelledby', button.getAttribute('aria-labelledby'));
    else panel.setAttribute('aria-label', button.getAttribute('aria-label'));
    panel.hidden = true;
    if (typeof panel.showPopover === 'function') panel.setAttribute('popover', 'manual');
    const error = document.createElement('span');
    error.className = 'studio-select-error';
    error.id = `${uid}-error`;
    error.setAttribute('role', 'status');
    error.hidden = true;
    select.before(wrapper);
    wrapper.append(select, button, error);
    (select.closest('[role=dialog],dialog') || document.body).append(panel);
    select.dataset.selectSource = '';
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    let active = -1;
    let query = '';
    let typedAt = 0;
    let menuVersion = '';
    const enabled = () => [...select.options].map((option, index) => ({option, index})).filter(({option}) => !option.disabled && !option.hidden && !option.closest('optgroup[disabled]'));
    const version = () => JSON.stringify([select.selectedIndex, ...[...select.options].map(o => [o.value, o.label, o.disabled, o.hidden, !!o.closest('optgroup[disabled]')])]);
    const state = {select, button, panel, sync};
    controls.set(select, state);

    function sync() {
        text.textContent = select.selectedOptions[0]?.label || 'Pilih…';
        button.title = text.textContent;
        button.disabled = select.disabled;
        button.setAttribute('aria-required', String(select.required));
        if (select.validity.valid) { error.hidden = true; button.removeAttribute('aria-invalid'); }
        const described = [select.getAttribute('aria-describedby'), !error.hidden ? error.id : null].filter(Boolean).join(' ');
        if (described) button.setAttribute('aria-describedby', described);
        else button.removeAttribute('aria-describedby');
        if (opened === state) {
            if (select.disabled || !button.getClientRects().length) closeMenu();
            else if (menuVersion !== version()) render();
        }
    }
    function position() {
        const rect = button.getBoundingClientRect();
        const below = innerHeight - rect.bottom - 12;
        const above = rect.top - 12;
        const upwards = below < 160 && above > below;
        const height = Math.max(60, Math.min(280, upwards ? above : below));
        const width = Math.min(Math.max(rect.width, 160), innerWidth - 24);
        Object.assign(panel.style, {width: `${width}px`, left: `${Math.max(12, Math.min(rect.left, innerWidth - width - 12))}px`, maxHeight: `${height}px`, top: 'auto', bottom: 'auto'});
        if (upwards) panel.style.bottom = `${innerHeight - rect.top + 6}px`;
        else panel.style.top = `${rect.bottom + 6}px`;
    }
    state.position = position;
    function activate(index, scroll = true) {
        active = index;
        panel.querySelectorAll('[role=option]').forEach(item => {
            const isActive = Number(item.dataset.index) === active;
            item.classList.toggle('is-highlighted', isActive);
            if (isActive && scroll) item.scrollIntoView({block: 'nearest'});
        });
        if (active >= 0) button.setAttribute('aria-activedescendant', `${uid}-option-${active}`);
        else button.removeAttribute('aria-activedescendant');
    }
    function render() {
        menuVersion = version();
        panel.replaceChildren(...[...select.options].filter(o => !o.hidden).map(option => {
            const index = option.index;
            const item = document.createElement('div');
            item.id = `${uid}-option-${index}`;
            item.dataset.index = index;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-label', option.label);
            item.setAttribute('aria-selected', String(index === select.selectedIndex));
            item.setAttribute('aria-disabled', String(option.disabled || !!option.closest('optgroup[disabled]')));
            item.textContent = option.label;
            return item;
        }));
        activate(active, false);
        position();
    }
    function open() {
        if (select.disabled) return;
        closeMenu();
        active = enabled().find(item => item.index === select.selectedIndex)?.index ?? enabled()[0]?.index ?? -1;
        opened = state;
        panel.hidden = false;
        render();
        if (panel.hasAttribute('popover')) {
            try { panel.showPopover(); } catch { panel.removeAttribute('popover'); }
        }
        button.setAttribute('aria-expanded', 'true');
        activate(active);
    }
    function commit(index) {
        if (!enabled().some(item => item.index === index)) return;
        const changed = select.selectedIndex !== index;
        select.selectedIndex = index;
        closeMenu();
        sync();
        button.focus({preventScroll: true});
        if (changed) {
            select.dispatchEvent(new Event('input', {bubbles: true}));
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }
    button.addEventListener('click', () => opened === state ? closeMenu() : open());
    button.addEventListener('keydown', event => {
        if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
            event.preventDefault();
            const wasOpen = opened === state;
            if (!wasOpen) open();
            const items = enabled();
            const offset = items.findIndex(item => item.index === active);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : Math.max(0, Math.min(items.length - 1, offset + (event.key === 'ArrowDown' ? 1 : -1)));
            activate(items[next]?.index ?? -1);
        } else if (['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            if (opened === state) commit(active); else open();
        } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
            event.preventDefault();
            query = Date.now() - typedAt > 700 ? event.key : query + event.key;
            typedAt = Date.now();
            if (opened !== state) open();
            const match = enabled().find(({option}) => option.label.toLocaleLowerCase().startsWith(query.toLocaleLowerCase()));
            if (match) activate(match.index);
        }
    });
    panel.addEventListener('mousedown', event => event.preventDefault());
    panel.addEventListener('pointermove', event => {
        const item = event.target.closest('[role=option][aria-disabled=false]');
        if (item) activate(Number(item.dataset.index), false);
    });
    panel.addEventListener('click', event => {
        const item = event.target.closest('[role=option]');
        if (item) commit(Number(item.dataset.index));
    });
    select.addEventListener('invalid', event => {
        event.preventDefault();
        error.textContent = select.validationMessage;
        error.hidden = false;
        button.setAttribute('aria-invalid', 'true');
        button.setAttribute('aria-describedby', error.id);
        if (![...controls.values()].some(c => c !== state && c.button.getAttribute('aria-invalid') === 'true' && c.button.getClientRects().length)) button.focus();
    });
    new MutationObserver(sync).observe(select, {childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'selected', 'label', 'required']});
    sync();
}

function refresh() {
    document.querySelectorAll('.studio-page select').forEach(enhance);
    controls.forEach((control, select) => {
        if (!select.isConnected) { if (opened === control) closeMenu(); control.panel.remove(); controls.delete(select); }
        else control.sync();
    });
}
document.addEventListener('DOMContentLoaded', refresh);
document.addEventListener('change', event => controls.get(event.target)?.sync());
document.addEventListener('reset', () => queueMicrotask(refresh));
document.addEventListener('click', () => queueMicrotask(refresh));
document.addEventListener('pointerdown', event => {
    if (opened && !opened.button.contains(event.target) && !opened.panel.contains(event.target)) closeMenu();
}, true);
document.addEventListener('keydown', event => {
    if (!opened) return;
    if (event.key === 'Escape') { event.preventDefault(); event.stopImmediatePropagation(); closeMenu(); }
    else if (event.key === 'Tab') closeMenu();
}, true);
window.addEventListener('resize', () => opened?.position());
document.addEventListener('scroll', event => {
    if (opened && !opened.panel.contains(event.target)) opened.position();
}, true);
