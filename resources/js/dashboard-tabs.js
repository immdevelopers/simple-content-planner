import { studioScroller } from './studio-scroll';

document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-dashboard-tabs]');
    if (!root) return;

    const tabs = [...root.querySelectorAll('[data-dashboard-tab]')];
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

    root.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-dashboard-tab]');
        if (tab?.dataset.dashboardTab === root.dataset.dashboardActiveTab
            && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
        } else if (tab && !event.defaultPrevented && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            if (pendingTop !== undefined) rememberScroll(pendingTop);
            clearTimeout(scrollTimer);
            pendingTop = undefined;
            restoringScroll = true;
        }
    });
    tablist.addEventListener('keydown', (event) => {
        if (!event.target.matches('[data-dashboard-tab]') || event.altKey || event.ctrlKey || event.metaKey) return;
        if (event.key === ' ') {
            event.preventDefault();
            event.target.click();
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

    const scrollKey = () => 'scp:scroll:' + location.pathname + location.search;
    function rememberScroll(top) {
        if (history.state?.plannerScroll !== top) {
            history.replaceState({ ...history.state, plannerScroll: top }, '');
        }
        try {
            sessionStorage.setItem(scrollKey(), String(top));
        } catch { /* Scroll restoration can still use the history entry. */ }
    }

    history.scrollRestoration = 'manual';
    let scrollTimer;
    let pendingTop;
    let restoringScroll = false;
    document.addEventListener('scroll', () => {
        if (restoringScroll) return;
        pendingTop = studioScroller(root).scrollTop;
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(() => {
            rememberScroll(pendingTop);
            pendingTop = undefined;
        }, 150);
    }, {capture: true, passive: true});
    window.addEventListener('pagehide', () => {
        clearTimeout(scrollTimer);
        if (pendingTop !== undefined) rememberScroll(pendingTop);
    });
    window.addEventListener('pageshow', (event) => {
        let top = history.state?.plannerScroll;
        if (event.persisted || performance.getEntriesByType('navigation')[0]?.type === 'back_forward') {
            try {
                const stored = sessionStorage.getItem(scrollKey());
                if (stored !== null) top = Number(stored);
            } catch { /* Keep the history entry when storage is unavailable. */ }
        }
        restoringScroll = typeof top === 'number' && !location.hash;
        if (restoringScroll) {
            requestAnimationFrame(() => {
                studioScroller(root).scrollTo({ top, behavior: 'instant' });
                requestAnimationFrame(() => { restoringScroll = false; });
            });
        }
    });
});
