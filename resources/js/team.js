import { noticePoller } from './notice-polling.js';

document.addEventListener('DOMContentLoaded', () => {
    const inbox = document.querySelector('[data-team-notices]');
    if (!inbox) return;
    const list = inbox.querySelector('[data-team-notice-list]');
    const count = inbox.querySelector('[data-team-unread]');
    const trigger = inbox.querySelector('summary');
    let previous = '';
    const { refresh, schedule } = noticePoller({
        visible: () => !document.hidden,
        open: () => inbox.open,
        async load(signal) {
            const response = await fetch(inbox.dataset.url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store', signal });
            if (!response.ok) throw new Error('Inbox unavailable');
            return response.json();
        },
        apply(data) {
            count.textContent = data.unread > 99 ? '99+' : data.unread;
            count.hidden = !data.unread;
            trigger.setAttribute('aria-label', data.unread ? `Notifikasi, ${data.unread} belum dibaca` : 'Notifikasi');
            const signature = JSON.stringify([data.unread, data.items]);
            if (signature === previous) return false;
            previous = signature;
            const focused = list.contains(document.activeElement) ? document.activeElement.dataset.notice : null;
            const rows = data.items.map((item) => {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = item.url;
                const token = document.createElement('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = document.querySelector('meta[name="csrf-token"]').content;
                const button = document.createElement('button');
                button.type = 'submit';
                button.dataset.notice = item.id;
                button.className = item.read_at ? 'team-notice' : 'team-notice is-unread';
                const heading = document.createElement('strong');
                heading.textContent = item.message;
                const title = document.createElement('span');
                title.textContent = item.headline;
                button.append(heading, title);
                form.append(token, button);
                return form;
            });
            if (!rows.length) {
                const empty = document.createElement('p');
                empty.textContent = 'Belum ada notifikasi.';
                rows.push(empty);
            }
            list.replaceChildren(...rows);
            if (focused) [...list.querySelectorAll('[data-notice]')].find((item) => item.dataset.notice === focused)?.focus();
            return true;
        },
        onFailure() {
            if (!previous) list.textContent = 'Notifikasi belum tersambung. Mencoba kembali…';
        },
    });

    inbox.addEventListener('toggle', () => { if (inbox.open) refresh(); else schedule(); });
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('online', refresh);
    window.addEventListener('focus', refresh);
    refresh();
});
