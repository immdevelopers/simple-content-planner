function plansByDate(plans) {
    const groups = new Map();
    for (const plan of plans) {
        if (!groups.has(plan.date)) groups.set(plan.date, []);
        groups.get(plan.date).push(plan);
    }
    return groups;
}

document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-overview-calendar]');
    if (!root) return;

    const data = JSON.parse(root.querySelector('[data-overview-data]').textContent);
    const params = new URLSearchParams(window.location.search);
    const cells = [...root.querySelectorAll('[data-overview-cell]')];
    const brandButtons = [...root.querySelectorAll('[data-overview-brand]')];
    const validBrands = new Set(brandButtons.map((button) => button.dataset.overviewBrand).filter((id) => id !== 'all'));
    const selectedBrands = new Set((params.get('brands') || '').split(',').filter((id) => validBrands.has(id)));
    const brandPicker = root.querySelector('[data-brand-picker]');
    const brandPickerTrigger = root.querySelector('[data-brand-picker-trigger]');
    const brandPickerSearch = root.querySelector('[data-brand-picker-search]');
    const popoverSupported = typeof brandPicker.showPopover === 'function' && typeof brandPickerTrigger.popoverTargetElement !== 'undefined';
    const pickerOpen = () => popoverSupported ? brandPicker.matches(':popover-open') : !brandPicker.hidden;
    const search = root.querySelector('[data-overview-search]');
    const status = root.querySelector('[data-overview-status]');
    const mine = root.querySelector('[data-overview-mine]');
    const detail = root.querySelector('[data-overview-day-detail]');
    const monthPanel = root.querySelector('[data-overview-month]');
    const agenda = root.querySelector('[data-overview-agenda]');
    const requestedDate = params.get('date');
    let selectedDate = cells.some((cell) => cell.dataset.overviewCell === requestedDate) ? requestedDate : data.selected;
    let view = params.get('view') === 'agenda' ? 'agenda' : 'month';
    let filteredPlans = [];
    const grid = root.querySelector('.overview-grid');
    let monthLayoutKey = '';
    let renderedDate;

    search.value = params.get('q') || '';
    status.value = [...status.options].some((option) => option.value === params.get('status')) ? params.get('status') : 'all';
    if (mine) mine.checked = params.get('mine') === '1';

    const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
    const normalize = (value) => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('id');
    const dateLabel = (date, options) => new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', ...options }).format(new Date(`${date}T12:00:00+07:00`));
    const inMonth = (plan) => plan.date.startsWith(data.period);
    const platformLabel = (platform) => platform === 'instagram' ? 'Instagram' : platform === 'tiktok' ? 'TikTok' : platform;
    const brandIdentity = (plan) => `<span class="overview-brand-label"><span class="overview-brand-avatar" aria-hidden="true">${plan.brand_logo_url ? `<img src="${escape(plan.brand_logo_url)}" alt="" width="18" height="18" loading="lazy">` : escape(plan.brand_initials || '?')}</span>${escape(plan.brand)}</span>`;

    function positionBrandPicker() {
        if (!pickerOpen()) return;
        const rect = brandPickerTrigger.getBoundingClientRect();
        const viewportWidth = document.documentElement.clientWidth;
        const width = Math.min(330, viewportWidth - 32);
        const below = window.innerHeight - rect.bottom - 20;
        const above = rect.top - 20;
        const openAbove = below < 230 && above > below;
        const height = Math.min(460, openAbove ? above : below);
        brandPicker.style.width = `${width}px`;
        brandPicker.style.maxHeight = `${Math.max(140, height)}px`;
        brandPicker.style.left = `${Math.max(16, Math.min(rect.left, viewportWidth - width - 16))}px`;
        brandPicker.style.top = `${openAbove ? Math.max(16, rect.top - brandPicker.getBoundingClientRect().height - 8) : rect.bottom + 8}px`;
    }

    function filterBrandOptions() {
        const query = normalize(brandPickerSearch.value.trim());
        let found = 0;
        brandButtons.forEach((button) => {
            if (button.dataset.overviewBrand === 'all') return;
            button.hidden = !!query && !normalize(button.dataset.brandName).includes(query);
            if (!button.hidden) found++;
        });
        root.querySelector('[data-brand-picker-empty]').hidden = found > 0;
    }

    function onPickerChange() {
        const open = pickerOpen();
        brandPickerTrigger.setAttribute('aria-expanded', String(open));
        if (open) {
            brandPickerSearch.value = '';
            filterBrandOptions();
            positionBrandPicker();
            brandPickerSearch.focus({ preventScroll: true });
        }
    }
    if (popoverSupported) {
        brandPicker.addEventListener('toggle', onPickerChange);
    } else {
        brandPicker.hidden = true;
        brandPicker.removeAttribute('popover');
        brandPicker.classList.add('brand-picker-fallback');
        const closePicker = (returnFocus = false) => {
            brandPicker.hidden = true;
            onPickerChange();
            if (returnFocus) brandPickerTrigger.focus({ preventScroll: true });
        };
        brandPickerTrigger.addEventListener('click', () => {
            brandPicker.hidden = !brandPicker.hidden;
            onPickerChange();
        });
        brandPicker.querySelector('[popovertargetaction=hide]').addEventListener('click', () => closePicker(true));
        document.addEventListener('pointerdown', event => {
            if (pickerOpen() && !brandPicker.contains(event.target) && !brandPickerTrigger.contains(event.target)) closePicker();
        });
        document.addEventListener('keydown', event => {
            if (pickerOpen() && event.key === 'Escape') closePicker(true);
        });
    }
    brandPickerSearch.addEventListener('input', filterBrandOptions);
    window.addEventListener('resize', positionBrandPicker);
    window.addEventListener('scroll', positionBrandPicker, true);

    function updateUrl() {
        const url = new URL(window.location.href);
        const values = { brands: [...selectedBrands].join(','), q: search.value.trim(), status: status.value === 'all' ? '' : status.value, view: view === 'month' ? '' : view, date: selectedDate, mine: mine?.checked ? '1' : '' };
        Object.entries(values).forEach(([key, value]) => value ? url.searchParams.set(key, value) : url.searchParams.delete(key));
        window.history.replaceState(window.history.state, '', url);
        root.querySelectorAll('[data-period-link]').forEach((link) => {
            const target = new URL(link.href);
            target.searchParams.set('tab', 'calendar');
            Object.entries(values).filter(([key]) => key !== 'date').forEach(([key, value]) => value ? target.searchParams.set(key, value) : target.searchParams.delete(key));
            link.href = target.href;
        });
    }

    function eventMarkup(plan) {
        const label = `${plan.brand} · ${plan.type} · ${plan.time || 'Tanpa jam'} · ${plan.headline} · ${plan.stage_label || (plan.is_made ? 'Sudah dibuat' : 'Belum dibuat')} `.trim();
        const typeLabel = { reels: 'Reels', carousel: 'Carousel', single: 'Single', 'single post': 'Single', 'single image': 'Single' }[plan.type.toLowerCase()] || plan.type;
        return `<a class="overview-event ${plan.is_made ? 'is-made' : ''}" href="${escape(plan.preview_url)}" data-content-popup data-detail-url="${escape(plan.detail_url)}" title="${escape(label)}" aria-label="${escape(label)}">
            <span class="overview-event-avatar" aria-hidden="true"><span>${escape(plan.brand_initials || '?')}</span>${plan.brand_logo_url ? `<img src="${escape(plan.brand_logo_url)}" alt="" width="26" height="26" loading="lazy" decoding="async">` : ''}</span>
            <span class="overview-event-copy"><span class="overview-event-type">${escape(typeLabel)}</span><span class="overview-event-divider" aria-hidden="true">|</span><span class="overview-event-headline">${escape(plan.headline)}</span></span>
            ${plan.stage ? `<span class="team-stage-dot" data-stage="${escape(plan.stage)}" aria-hidden="true"></span>` : ''}
        </a>`;
    }

    function agendaCard(plan) {
        return `<article class="overview-agenda-card">
            <div class="overview-agenda-time"><time>${escape(plan.time || '—')}</time><small>WIB</small></div>
            <a class="overview-agenda-content" href="${escape(plan.preview_url)}" data-content-popup data-detail-url="${escape(plan.detail_url)}">${brandIdentity(plan)}<strong>${escape(plan.headline)}</strong><span>${escape(plan.type)}${plan.platforms.length ? ` · ${plan.platforms.map(platformLabel).map(escape).join(', ')}` : ''}</span></a>
            <span class="overview-status-badge ${plan.is_made ? 'is-made' : ''}">${escape(plan.stage_label || (plan.is_made ? '✓ Sudah dibuat' : 'Belum dibuat'))}</span>
        </article>`;
    }

    function matchesStatus(plan) {
        const key = status.value;
        if (key === 'all') return true;
        if (key === 'late') return plan.is_late;
        if (key === 'prep') return plan.date >= data.today && !['ready', 'published'].includes(plan.stage);
        return plan.stage ? plan.stage === key : plan.is_made === (key === 'made');
    }

    const matchesFilters = (plan) =>
        (!selectedBrands.size || selectedBrands.has(String(plan.brand_id)))
        && (!mine?.checked || plan.mine)
        && matchesStatus(plan)
        && (!search.value.trim() || normalize(`${plan.headline} ${plan.brand} ${plan.type} ${plan.platforms.join(' ')}`).includes(normalize(search.value.trim())));

    function renderMonthEvents(force = false) {
        if (monthPanel.hidden || !grid.clientWidth) return;
        const cell = cells[0];
        const style = getComputedStyle(cell);
        const eventsStyle = getComputedStyle(cell.querySelector('[data-overview-events]'));
        const header = cell.querySelector('.overview-day-select');
        const height = cell.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom)
            - header.getBoundingClientRect().height - (parseFloat(getComputedStyle(header).marginBottom) || 0)
            - (parseFloat(eventsStyle.paddingTop) || 0);
        const capacity = Math.max(1, Math.min(3, Math.floor(height / 14)));
        const rowHeight = Math.max(14, Math.min(20, Math.floor(height / capacity)));
        const key = `${rowHeight}:${capacity}`;
        if (!force && key === monthLayoutKey) return;
        monthLayoutKey = key;
        root.style.setProperty('--calendar-entry-height', `${rowHeight}px`);
        root.style.setProperty('--calendar-entry-slots', capacity);
        const byDate = plansByDate(filteredPlans);
        cells.forEach((day) => {
            const date = day.dataset.overviewCell;
            const plans = byDate.get(date) || [];
            const limit = capacity;
            const remaining = plans.length - limit;
            day.querySelector('[data-overview-events]').innerHTML = plans.slice(0, limit).map(eventMarkup).join('')
                + (remaining > 0 ? `<button class="overview-more" type="button" data-overview-day="${date}" title="Lihat semua ${plans.length} konten" aria-label="${remaining} konten lainnya, lihat semua ${plans.length} konten pada ${escape(dateLabel(date, { day: 'numeric', month: 'long' }))}">+${remaining > 99 ? '' : remaining}</button>` : '');
        });
    }

    function renderDay() {
        const plans = filteredPlans.filter((plan) => plan.date === selectedDate);
        const isToday = selectedDate === data.today;
        const dateChanged = renderedDate !== selectedDate;
        renderedDate = selectedDate;
        detail.innerHTML = `<h3 class="overview-selected-date${dateChanged ? ' studio-date-enter' : ''}">${escape(dateLabel(selectedDate, { weekday: 'long', day: 'numeric', month: 'long' }))}</h3>
            <p class="overview-day-caption">${isToday ? 'Hari ini · ' : ''}${plans.length} konten terjadwal</p>
            ${data.holidays?.[selectedDate] ? `<p class="overview-holiday-notice">Libur nasional · ${escape(data.holidays[selectedDate])}</p>` : ''}
            <div class="overview-detail-list">${plans.length ? plans.map((plan) => `<article class="overview-detail-card">
                <div class="overview-detail-meta">${brandIdentity(plan)}<time>${escape(plan.time ? `${plan.time} WIB` : 'Tanpa jam')}</time></div>
                <a class="overview-detail-title" href="${escape(plan.preview_url)}" data-content-popup data-detail-url="${escape(plan.detail_url)}">${escape(plan.headline)}</a>
                <p>${escape(plan.type)}${plan.platforms.length ? ` · ${plan.platforms.map(platformLabel).map(escape).join(', ')}` : ''}</p>
                <span class="overview-status-badge ${plan.is_made ? 'is-made' : ''}">${escape(plan.stage_label || (plan.is_made ? '✓ Sudah dibuat' : 'Belum dibuat'))}</span>
                ${plan.workspace_url ? `<a class="overview-workspace-link" href="${escape(plan.workspace_url)}">Buka workspace</a>` : ''}
            </article>`).join('') : `<div class="overview-day-empty"><svg viewBox="0 0 40 40" aria-hidden="true"><rect x="7" y="10" width="26" height="24" rx="5"/><path d="M13 6v8m14-8v8M7 19h26m-17 7h8"/></svg><strong>Ruang untuk ide baru.</strong><p>${search.value.trim() || selectedBrands.size || status.value !== 'all' ? 'Tidak ada konten yang sesuai filter pada tanggal ini.' : 'Belum ada jadwal di tanggal ini. Pilih tanggal lain atau tambah konten lewat workspace brand.'}</p></div>`}</div>`;
        cells.forEach((cell) => {
            const selected = cell.dataset.overviewCell === selectedDate;
            cell.classList.toggle('is-selected', selected);
            const button = cell.querySelector('.overview-day-select');
            button.setAttribute('aria-pressed', String(selected));
            button.tabIndex = selected ? 0 : -1;
        });
    }

    function render() {
        const query = normalize(search.value.trim());
        filteredPlans = data.plans.filter(matchesFilters);
        const monthPlans = filteredPlans.filter(inMonth);
        const made = monthPlans.filter((plan) => plan.is_made).length;
        const progress = monthPlans.length ? Math.round(made / monthPlans.length * 100) : 0;
        root.querySelector('[data-overview-total]').textContent = monthPlans.length;
        root.querySelector('[data-overview-made]').textContent = made;
        root.querySelector('[data-overview-remaining]').textContent = monthPlans.length - made;
        root.querySelector('[data-overview-progress-label]').textContent = `${progress}%`;
        root.querySelector('[data-overview-progress]').style.width = `${progress}%`;
        root.querySelector('[data-overview-progress-copy]').textContent = `${made} dari ${monthPlans.length} konten`;
        root.querySelector('[data-overview-result]').textContent = `${monthPlans.length} konten${selectedBrands.size || query || mine?.checked || status.value !== 'all' ? ' sesuai filter' : ' bulan ini'}`;

        brandButtons.forEach((button) => {
            const active = button.dataset.overviewBrand === 'all' ? !selectedBrands.size : selectedBrands.has(button.dataset.overviewBrand);
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', String(active));
        });
        const chosen = brandButtons.filter((button) => selectedBrands.has(button.dataset.overviewBrand));
        const brandLabel = chosen.length === 1 ? chosen[0].dataset.brandName : chosen.length ? `${chosen.length} brand` : 'Semua brand';
        root.querySelector('[data-brand-picker-label]').textContent = brandLabel;
        root.querySelector('[data-brand-picker-count]').textContent = chosen.length || validBrands.size;
        root.querySelector('[data-brand-picker-count]').hidden = chosen.length > 0;
        root.querySelector('[data-brand-picker-summary]').textContent = chosen.length ? `${chosen.length} brand dipilih` : 'Semua brand ditampilkan';
        brandPickerTrigger.classList.toggle('has-selection', chosen.length > 0);
        brandPickerTrigger.title = chosen.length ? chosen.map((button) => button.dataset.brandName).join(', ') : 'Tampilkan semua brand';

        const byDate = plansByDate(filteredPlans);
        const busy = [...byDate.values()].some((plans) => plans.length > 3);
        root.classList.toggle('is-busy', busy);
        cells.forEach((cell) => {
            const date = cell.dataset.overviewCell;
            const plans = byDate.get(date) || [];
            cell.classList.toggle('has-events', plans.length > 0);
            cell.querySelector('[data-day-count]').textContent = plans.length || '';
            cell.querySelector('.overview-day-select').setAttribute('title', `${plans.length} konten · Klik untuk melihat seluruh detail`);
        });

        const nextPlans = (data.next_plans || []).filter(matchesFilters);
        const nextByDate = plansByDate(nextPlans);
        root.querySelectorAll('[data-next-date]').forEach((link) => {
            const count = (nextByDate.get(link.dataset.nextDate) || []).length;
            link.classList.toggle('has-events', count > 0);
            link.setAttribute('aria-label', `${link.dataset.dateLabel}, ${count} konten`);
            const label = link.querySelector('[data-next-count]');
            label.textContent = count;
            label.hidden = !count;
        });
        const nextTotal = root.querySelector('[data-next-total]');
        if (nextTotal) nextTotal.textContent = nextPlans.length;

        const monthByDate = plansByDate(monthPlans);
        const brandTab = document.querySelector('[data-dashboard-tab="brand"]');
        const emptyAgendaAction = selectedBrands.size || query || mine?.checked || status.value !== 'all'
            ? '<button class="btn" type="button" data-overview-reset>Reset filter</button>'
            : brandTab ? '<a class="btn" href="?tab=brand" data-dashboard-open="brand">Buka workspace brand</a>' : '';
        agenda.innerHTML = monthPlans.length ? [...monthByDate].map(([date, plans]) => `<section class="overview-agenda-day"><h3><span>${escape(dateLabel(date, { day: 'numeric' }))}</span><span>${escape(dateLabel(date, { weekday: 'long' }))}<small>${escape(dateLabel(date, { month: 'short' }))} · ${plans.length} konten</small></span></h3><div>${plans.map(agendaCard).join('')}</div></section>`).join('')
            : `<div class="overview-agenda-empty"><span class="overview-empty-symbol" aria-hidden="true">○</span><h3>${data.plans.some(inMonth) ? 'Belum ada yang cocok.' : 'Bulan baru, banyak kemungkinan.'}</h3><p>${data.plans.some(inMonth) ? 'Coba kata kunci lain atau tampilkan semua brand dan status.' : 'Jadwal dari seluruh brand akan muncul di sini setelah konten ditambahkan.'}</p>${emptyAgendaAction}</div>`;

        root.querySelector('[data-overview-month-schedule]').innerHTML = monthPlans.slice(0, 4).map((plan) => `<a class="overview-mini-plan" href="${escape(plan.preview_url)}" data-content-popup data-detail-url="${escape(plan.detail_url)}"><span class="overview-mini-date">${escape(dateLabel(plan.date, { day: '2-digit' }))}<small>${escape(dateLabel(plan.date, { month: 'short' }))}</small></span><span><small>${brandIdentity(plan)}</small><strong>${escape(plan.headline)}</strong></span></a>`).join('')
            + (monthPlans.length > 4 ? '<button class="overview-see-agenda" type="button" data-overview-agenda-open>Lihat seluruh agenda</button>' : '')
            || '<p class="overview-muted">Belum ada konten untuk ditampilkan.</p>';
        renderDay();
        setView(view);
        renderMonthEvents(true);
        updateUrl();
    }

    function setView(nextView) {
        view = nextView;
        root.dataset.calendarView = view;
        monthPanel.hidden = view !== 'month';
        agenda.hidden = view !== 'agenda';
        root.querySelectorAll('[data-overview-view]').forEach((button) => {
            const active = button.dataset.overviewView === view;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', String(active));
        });
    }

    root.addEventListener('click', (event) => {
        const brand = event.target.closest('[data-overview-brand]');
        if (brand) {
            const id = brand.dataset.overviewBrand;
            if (id === 'all') selectedBrands.clear();
            else if (selectedBrands.has(id)) selectedBrands.delete(id);
            else selectedBrands.add(id);
            if (selectedBrands.size === validBrands.size) selectedBrands.clear();
            render();
        }
        const day = event.target.closest('[data-overview-day]');
        if (day) {
            selectedDate = day.dataset.overviewDay;
            renderDay();
            updateUrl();
            if (day.classList.contains('overview-more') || window.matchMedia('(max-width: 900px)').matches) {
                detail.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
            }
        }
        const switcher = event.target.closest('[data-overview-view], [data-overview-agenda-open]');
        if (switcher) {
            setView(switcher.dataset.overviewView || 'agenda');
            renderMonthEvents(true);
            updateUrl();
        }
        if (event.target.closest('[data-overview-reset]')) {
            selectedBrands.clear();
            search.value = '';
            status.value = 'all';
            if (mine) mine.checked = false;
            render();
        }
    });
    search.addEventListener('input', render);
    status.addEventListener('change', render);
    mine?.addEventListener('change', render);
    root.querySelector('[data-overview-period]').addEventListener('change', (event) => {
        if (!event.target.validity.valid || !event.target.value) return;
        const url = new URL(window.location.href);
        url.searchParams.set('period', event.target.value);
        url.searchParams.delete('date');
        window.location.assign(url);
    });
    root.querySelector('.overview-grid').addEventListener('keydown', (event) => {
        if (!event.target.matches('.overview-day-select') || event.ctrlKey || event.metaKey || event.altKey) return;
        const index = cells.findIndex((cell) => cell.dataset.overviewCell === selectedDate);
        const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7, Home: -(index % 7), End: 6 - index % 7 };
        if (!(event.key in offsets)) return;
        event.preventDefault();
        const next = cells[Math.max(0, Math.min(cells.length - 1, index + offsets[event.key]))];
        selectedDate = next.dataset.overviewCell;
        renderDay();
        next.querySelector('.overview-day-select').focus();
        updateUrl();
    });
    render();
    new ResizeObserver(() => renderMonthEvents()).observe(grid);
    root.addEventListener('error', (event) => {
        if (event.target.matches('.overview-event-avatar img')) event.target.hidden = true;
    }, true);
});
