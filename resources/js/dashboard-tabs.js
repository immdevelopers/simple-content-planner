document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-dashboard-tabs]');
    if (!root) return;

    const tabs = [...root.querySelectorAll('[data-dashboard-tab]')];
    const panels = [...root.querySelectorAll('[data-dashboard-panel]')];

    function selectTab(name, focus = false) {
        if (['drive', 'upload'].includes(name)) { window.location.assign(tabs.find((tab) => tab.dataset.dashboardTab === name).href); return; }
        root.dataset.dashboardActiveTab = name;
        tabs.forEach((tab) => {
            const active = tab.dataset.dashboardTab === name;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (active && focus) tab.focus();
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.dashboardPanel !== name; });
        const url = new URL(window.location.href);
        url.searchParams.set('tab', name);
        url.hash = '';
        window.history.replaceState(null, '', url);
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
    root.querySelector('[role="tablist"]').addEventListener('keydown', (event) => {
        if (!event.target.matches('[data-dashboard-tab]')) return;
        const index = tabs.indexOf(event.target);
        const next = { ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length, Home: 0, End: tabs.length - 1 }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        selectTab(tabs[next].dataset.dashboardTab, true);
    });
});
