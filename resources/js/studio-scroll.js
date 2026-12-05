export function studioScroller(root) {
    for (const region of root.querySelectorAll('[data-studio-scroll]')) {
        if (!region.getClientRects().length || region.scrollHeight <= region.clientHeight + 1) continue;
        if (['auto', 'scroll'].includes(getComputedStyle(region).overflowY)) return region;
    }
    return document.scrollingElement;
}

document.addEventListener('DOMContentLoaded', () => {
    const button = document.querySelector('[data-studio-scroll-top]');
    const root = button?.closest('.studio-shell');
    if (!root) return;
    document.body.append(button);

    const header = root.querySelector('.studio-topbar');
    const menus = [...header.querySelectorAll('.studio-account, .team-notices')];
    let frame = 0;

    function refreshButton() {
        frame = 0;
        button.hidden = studioScroller(root).scrollTop < 220;
    }

    function queueRefresh() {
        if (!frame) frame = requestAnimationFrame(refreshButton);
    }

    function measureHeader() {
        document.documentElement.style.setProperty('--studio-header-height', header.offsetHeight + 'px');
        queueRefresh();
    }

    button.addEventListener('click', () => {
        const returnTarget = header.querySelector('[aria-selected="true"], [aria-current="location"]');
        (returnTarget || header.querySelector('.studio-wordmark')).focus({ preventScroll: true });
        studioScroller(root).scrollTo({
            top: 0,
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
        });
    });

    for (const menu of menus) {
        menu.addEventListener('toggle', () => {
            if (menu.open) menus.filter((other) => other !== menu).forEach((other) => { other.open = false; });
        });
    }

    document.addEventListener('click', (event) => {
        for (const menu of menus) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || event.defaultPrevented || document.querySelector('dialog[open], [data-modal].open')) return;
        const menu = menus.find((item) => item.open);
        if (!menu) return;
        event.preventDefault();
        menu.open = false;
        menu.querySelector('summary').focus({ preventScroll: true });
    });

    document.addEventListener('scroll', queueRefresh, { capture: true, passive: true });
    window.addEventListener('pageshow', queueRefresh);
    root.addEventListener('studio:panelchange', queueRefresh);
    new ResizeObserver(measureHeader).observe(header);
    measureHeader();
});
