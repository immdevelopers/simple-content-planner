import assert from 'node:assert/strict';
import test from 'node:test';
import { noticePoller } from '../../resources/js/notice-polling.js';

test('twenty tabs poll only when visible, quiet tabs back off, and reconnect refreshes without overlap', async ({mock}) => {
    mock.timers.enable({apis: ['setTimeout']});
    let foreground = 0;
    let online = true;
    let unread = 0;
    const calls = Array(20).fill(0);
    const shown = Array(20).fill(null);
    const errors = Array(20).fill(0);
    let release;
    const pages = calls.map((_, index) => noticePoller({
        visible: () => foreground === index,
        open: () => false,
        async load() {
            calls[index]++;
            if (!online) throw new Error('Disconnected');
            if (release) await release;
            return unread;
        },
        apply(next) {
            const changed = shown[index] !== next;
            shown[index] = next;
            return changed;
        },
        onFailure() { errors[index]++; },
    }));
    const tick = async (ms) => {
        mock.timers.tick(ms);
        await Promise.resolve();
        await Promise.resolve();
    };
    await Promise.all(pages.map(page => page.refresh()));
    for (const interval of [4000, 12000, 12000, 30000, 2000]) await tick(interval);
    assert.equal(calls.reduce((sum, requests) => sum + requests, 0), 5);
    assert.ok(calls.slice(1).every(requests => requests === 0));
    foreground = 1;
    online = false;
    await Promise.all([pages[0].refresh(), pages[1].refresh()]);
    assert.equal(errors[1], 1);
    await tick(7999);
    assert.equal(calls[1], 1);
    online = true;
    unread = 2;
    let settle;
    release = new Promise(resolve => { settle = resolve; });
    const recovery = pages[1].refresh();
    await pages[1].refresh();
    assert.equal(calls[1], 2);
    settle();
    await recovery;
    assert.equal(shown[1], 2);
    assert.equal(calls[0], 5);
    foreground = -1;
    await pages[1].refresh();
    await tick(60000);
    assert.equal(calls[1], 2);
});
