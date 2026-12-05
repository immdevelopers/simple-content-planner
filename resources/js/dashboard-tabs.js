import { studioScroller } from './studio-scroll';

document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-dashboard-tabs]');
    if (!root) return;

    const tabs = [...root.querySelectorAll('[data-dashboard-tab]')];
    const panels = [...root.querySelectorAll('[data-dashboard-panel]')];
    const scrollPositions = new Map();
    const tabUrls = new Map();
    const tablist = root.querySelector('[role="tablist"]');
    const brandDirectory = root.querySelector('[data-brand-directory]');
    const brandSearch = brandDirectory?.querySelector('[data-brand-search]');

    if (brandSearch) {
        const cards = [...brandDirectory.querySelectorAll('[data-brand-name]')];
        const count = brandDirectory.querySelector('[data-brand-count]');
        const emptyState = brandDirectory.querySelector('[data-brand-no-results]');
        brandSearch.closest('[data-brand-search-control]').hidden = false;

        function filterBrands() {
            const query = brandSearch.value.trim().toLocaleLowerCase('id');
            let visible = 0;
            for (const card of cards) {
                card.hidden = !card.dataset.brandName.toLocaleLowerCase('id').includes(query);
                if (!card.hidden) visible++;
            }
            count.textContent = query ? `${visible} dari ${cards.length} brand` : `${cards.length} brand`;
            emptyState.hidden = visible > 0;
        }

        brandSearch.addEventListener('input', filterBrands);
        filterBrands();
    }

    function showPanel(name, focus = false) {
        const activeName = root.dataset.dashboardActiveTab;
        if (name === activeName) return;
        scrollPositions.set(activeName, studioScroller(root).scrollTop);
        root.dataset.dashboardActiveTab = name;
        tabs.forEach((tab) => {
            const active = tab.dataset.dashboardTab === name;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (active && focus) tab.focus({ preventScroll: true });
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.dashboardPanel !== name; });
        studioScroller(root).scrollTo({ top: scrollPositions.get(name) ?? 0, behavior: 'instant' });
        root.dispatchEvent(new Event('studio:panelchange'));
    }

    function selectTab(name, focus = false) {
        const target = tabs.find((tab) => tab.dataset.dashboardTab === name);
        if (!target) return;
        if (target.hasAttribute('data-dashboard-reload') || ['drive', 'upload', 'space'].includes(name)) {
            if (root.dataset.dashboardActiveTab !== name) window.location.assign(target.href);
            return;
        }
        if (root.dataset.dashboardActiveTab === name) return;
        tabUrls.set(root.dataset.dashboardActiveTab, window.location.href);
        const url = new URL(tabUrls.get(name) || target.href);
        url.hash = '';
        // Scroll positions belong to the visible planner panel, including its inner scroller.
        window.history.scrollRestoration = 'manual';
        window.history.pushState(null, '', url);
        showPanel(name, focus);
    }

    root.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-dashboard-tab]');
        if (tab && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            selectTab(tab.dataset.dashboardTab);
        }
        const opener = event.target.closest('[data-dashboard-open]');
        if (opener) {
            event.preventDefault();
            selectTab(opener.dataset.dashboardOpen, true);
        }
    });
    tablist.addEventListener('keydown', (event) => {
        if (!event.target.matches('[data-dashboard-tab]') || event.altKey || event.ctrlKey || event.metaKey) return;
        if (event.key === ' ') {
            event.preventDefault();
            selectTab(event.target.dataset.dashboardTab);
            return;
        }
        const index = tabs.indexOf(event.target);
        const next = { ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length, Home: 0, End: tabs.length - 1 }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        tabs.forEach((tab, index) => { tab.tabIndex = index === next ? 0 : -1; });
        tabs[next].focus({ preventScroll: true });
    });
    tablist.addEventListener('focusout', (event) => {
        if (!tablist.contains(event.relatedTarget)) {
            tabs.forEach((tab) => { tab.tabIndex = tab.getAttribute('aria-selected') === 'true' ? 0 : -1; });
        }
    });

    window.addEventListener('popstate', () => {
        const name = new URL(window.location.href).searchParams.get('tab') || 'overview';
        if (tabs.some((tab) => tab.dataset.dashboardTab === name)) {
            tabUrls.set(name, window.location.href);
            showPanel(name);
        }
    });
});
