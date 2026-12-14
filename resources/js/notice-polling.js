import { timedAbort } from './request-timeout.js';

export function noticePoller({load, apply, onFailure, visible, open}) {
    let reading = false;
    let failures = 0;
    let quiet = 0;
    let timer;

    function schedule() {
        clearTimeout(timer);
        if (reading || !visible()) return;
        const interval = failures ? Math.min(60000, 4000 * 2 ** failures)
            : open() ? 4000 : quiet >= 3 ? 30000 : quiet ? 12000 : 4000;
        timer = setTimeout(refresh, interval);
    }

    async function refresh() {
        clearTimeout(timer);
        if (reading || !visible()) return;
        reading = true;
        const timeout = timedAbort(4000);
        try {
            const changed = apply(await load(timeout.controller.signal));
            failures = 0;
            quiet = changed ? 0 : quiet + 1;
        } catch {
            failures++;
            onFailure();
        } finally {
            timeout.clear();
            reading = false;
            schedule();
        }
    }

    return { refresh, schedule };
}
