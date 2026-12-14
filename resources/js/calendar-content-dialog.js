import { timedAbort } from './request-timeout.js';

document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.querySelector('[data-calendar-content-dialog]');
    if (!dialog) return;
    const body = dialog.querySelector('[data-calendar-detail-body]');
    let controller;
    let requestId = 0;
    let activeUrl;
    let opener;
    let scrollPosition;

    function showState(message, retry = false) {
        body.replaceChildren();
        const state = document.createElement('div');
        state.className = 'calendar-popup-state';
        state.setAttribute('role', retry ? 'alert' : 'status');
        const text = document.createElement('p');
        text.textContent = message;
        state.append(text);
        if (retry) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn';
            button.textContent = 'Coba lagi';
            button.addEventListener('click', () => load(activeUrl));
            state.append(button);
        }
        body.append(state);
    }

    async function load(url) {
        controller?.abort();
        const timeout = timedAbort(10000);
        controller = timeout.controller;
        const currentRequest = ++requestId;
        body.setAttribute('aria-busy', 'true');
        body.scrollTop = 0;
        showState('Memuat detail konten…');
        try {
            const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
            if (response.redirected || response.status === 401) throw new Error('Sesi berakhir. Muat ulang halaman untuk masuk kembali.');
            if ([403, 404].includes(response.status)) throw new Error('Konten tidak tersedia atau kamu tidak memiliki akses.');
            if (!response.ok) throw new Error('Detail konten belum bisa dimuat. Silakan coba lagi.');
            const html = await response.text();
            if (currentRequest !== requestId || !dialog.open) return;
            body.innerHTML = html;
        } catch (error) {
            if (currentRequest !== requestId || !dialog.open) return;
            const message = error.name === 'AbortError' ? 'Detail konten melewati batas waktu. Silakan coba lagi.'
                : error instanceof TypeError ? 'Koneksi terputus. Coba muat ulang detail konten.'
                : error.message || 'Detail konten belum bisa dimuat. Silakan coba lagi.';
            showState(message, true);
        } finally {
            timeout.clear();
            if (currentRequest === requestId) body.setAttribute('aria-busy', 'false');
        }
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-content-popup]');
        if (!link || typeof dialog.showModal !== 'function' || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        opener = link;
        activeUrl = link.dataset.detailUrl;
        if (!dialog.open) {
            scrollPosition = { left: window.scrollX, top: window.scrollY };
            document.documentElement.style.setProperty('--calendar-dialog-gap', `${window.innerWidth - document.documentElement.clientWidth}px`);
            document.documentElement.classList.add('calendar-popup-open');
            dialog.showModal();
        }
        load(activeUrl);
    });

    dialog.querySelectorAll('[data-calendar-detail-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog) return;
        const bounds = dialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
        requestId++;
        controller?.abort();
        document.documentElement.classList.remove('calendar-popup-open');
        document.documentElement.style.removeProperty('--calendar-dialog-gap');
        if (scrollPosition) window.scrollTo({ ...scrollPosition, behavior: 'instant' });
        if (opener?.isConnected) opener.focus({ preventScroll: true });
        else document.querySelector('.overview-day.is-selected .overview-day-select')?.focus({ preventScroll: true });
        body.replaceChildren();
        body.setAttribute('aria-busy', 'false');
    });
});
