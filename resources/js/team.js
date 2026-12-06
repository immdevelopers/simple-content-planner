document.addEventListener('DOMContentLoaded', () => {
    const inbox = document.querySelector('[data-team-notices]');
    if (!inbox) return;
    const list = inbox.querySelector('[data-team-notice-list]');
    const count = inbox.querySelector('[data-team-unread]');
    const trigger = inbox.querySelector('summary');
    let reading = false;
    let previous = '';

    async function update() {
        if (document.hidden || reading) return;
        reading = true;
        try {
            const response = await fetch(inbox.dataset.url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(4000) });
            if (!response.ok) throw new Error('Inbox unavailable');
            const data = await response.json();
            count.textContent = data.unread > 99 ? '99+' : data.unread;
            count.hidden = !data.unread;
            trigger.setAttribute('aria-label', data.unread ? `Notifikasi, ${data.unread} belum dibaca` : 'Notifikasi');
            const signature = JSON.stringify(data.items);
            if (signature === previous) return;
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
        } catch {
            if (!previous) list.textContent = 'Notifikasi belum tersambung. Mencoba kembali…';
        } finally {
            reading = false;
        }
    }

    inbox.addEventListener('toggle', () => { if (inbox.open) update(); });
    document.addEventListener('visibilitychange', update);
    window.addEventListener('online', update);
    setInterval(update, 4000);
    update();
});
