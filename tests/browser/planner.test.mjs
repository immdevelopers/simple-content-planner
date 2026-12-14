import assert from 'node:assert/strict';
import { spawn, execFileSync } from 'node:child_process';
import { createHash, randomBytes } from 'node:crypto';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import net from 'node:net';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import { setTimeout as delay } from 'node:timers/promises';
import { chromium } from 'playwright';

test('Laravel browser QA for drafts, permissions, handoff, resumable upload and calendar', {timeout: 240000}, async () => {
    const socket = net.createServer();
    await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
    const port = socket.address().port;
    await new Promise(resolve => socket.close(resolve));
    const origin = `http://127.0.0.1:${port}`;
    const sandbox = mkdtempSync(path.join(tmpdir(), 'scp-browser-')).replaceAll('\\', '/');
    for (const folder of ['sessions', 'views', 'cache']) mkdirSync(`${sandbox}/storage/framework/${folder}`, { recursive: true });
    writeFileSync(`${sandbox}/browser.sqlite`, '');
    const php = process.env.SCP_BROWSER_PHP || 'php';
    const env = {
        ...process.env,
        SCP_BROWSER_SANDBOX: sandbox,
        APP_CONFIG_CACHE: `${sandbox}/config.php`,
        APP_ENV: 'testing',
        APP_DEBUG: 'false',
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_URL: origin,
        BCRYPT_ROUNDS: '4',
        CACHE_STORE: 'array',
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: `${sandbox}/browser.sqlite`,
        DB_URL: '',
        LOG_CHANNEL: 'stderr',
        MAIL_MAILER: 'array',
        MEDIA_DISK: 'public',
        SESSION_DRIVER: 'file',
        TEAM_WORKFLOW_ENABLED: 'true',
    };
    const fixture = 'tests/browser/fixture.php';
    let server, browser;
    try {
        const execute = (...args) => execFileSync(php, [fixture, ...args], { env, encoding: 'utf8' });
        const { brand, month, plan1, plan7 } = JSON.parse(execute());
        server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', 'public', fixture], { env, stdio: ['ignore', 'ignore', 'ignore'] });
        for (let attempt = 0; ; attempt++) {
            if ((await fetch(origin + '/up').catch(() => null))?.ok) break;
            if (attempt >= 40) throw new Error('Browser test server did not start.');
            await delay(250);
        }
        browser = await chromium.launch({ executablePath: process.env.SCP_BROWSER_CHROMIUM });
        const context = await browser.newContext();
        const page = await context.newPage();
        const login = async (target, role) => {
            await target.goto(origin + '/login');
            await target.locator('[name=email]').fill(role + '@example.test');
            await target.locator('[name=password]').fill('Browser-test-only-789');
            await target.locator('button[type=submit]').click();
            await target.waitForURL(/\/brands(?:\?|$)/, {waitUntil: 'domcontentloaded'});
        };
        const submit = async (target, form) => {
            await Promise.all([
                target.waitForNavigation({waitUntil: 'domcontentloaded'}),
                form.locator('button[type=submit]').click(),
            ]);
        };
        const monthQuery = new URLSearchParams({ year: month.slice(0, 4), month: month.slice(5) });
        const workspace = `${origin}/brands/${brand}/workspace?${monthQuery}`;
        const editLink = workspace + '&edit_content=' + plan7;
        const field = (target, name) => target.locator(`#content-form [name="${name}"]`);
        const save = async (target, id, version) => {
            const submitted = target.waitForRequest(request => request.method() === 'POST' && new URL(request.url()).pathname === '/contents/' + id);
            await target.locator('#content-form button[type=submit]').click();
            const request = await submitted;
            const sentVersion = /name="workflow_version"\r?\n\r?\n(\d*)/.exec(request.postData())?.[1];
            assert.equal(sentVersion, String(version), 'actual multipart workflow_version');
            await target.waitForLoadState('domcontentloaded');
        };
        await login(page, 'copywriter');
        await page.goto(workspace);
        await page.locator(`[data-team-edit-id="${plan1}"]`).click();
        await field(page, 'headline').fill('Edit timeline versi satu');
        await save(page, plan1, 1);
        assert.equal(JSON.parse(execute('inspect', plan1)).headline, 'Edit timeline versi satu');
        await page.goto(editLink);
        const second = await context.newPage();
        await second.goto(editLink);
        await field(page, 'headline').fill('Edit tautan versi tujuh');
        await save(page, plan7, 7);
        assert.equal(JSON.parse(execute('inspect', plan7)).version, 8);
        await field(second, 'headline').fill('Teks tab lain untuk disalin');
        await save(second, plan7, 7);
        await second.locator('#content-modal.open').waitFor({timeout: 8000});
        assert.match(await second.locator('[data-content-form-errors]').innerText({timeout: 3000}), /Brief sudah diubah/);
        assert.equal(await field(second, 'headline').inputValue(), 'Teks tab lain untuk disalin');
        assert.equal(await field(second, 'workflow_version').inputValue(), '7');
        assert.equal(JSON.parse(execute('inspect', plan7)).headline, 'Edit tautan versi tujuh');
        await second.close();

        await page.goto(editLink);
        await field(page, 'headline').fill('Draf yang perlu membetulkan tanggal');
        await field(page, 'posting_date').fill('1999-12-31');
        await page.locator('#content-form').evaluate(form => { form.noValidate = true; });
        await save(page, plan7, 8);
        assert.match(await page.locator('[data-content-form-errors]').innerText(), /Tanggal posting harus antara/);
        assert.equal(await field(page, 'workflow_version').inputValue(), '8');
        assert.equal(await field(page, 'headline').inputValue(), 'Draf yang perlu membetulkan tanggal');

        const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a5t0AAAAASUVORK5CYII=', 'base64');
        await page.goto(workspace);
        await page.locator(`[data-team-edit-id="${plan1}"]`).click();
        await field(page, 'headline').fill('Draf A belum disimpan');
        await page.locator('#content-form [data-editor-for=detail_html]').fill('Rincian draf A');
        await field(page, 'images[]').setInputFiles({name: 'draft.png', mimeType: 'image/png', buffer: png});
        await page.locator('#content-form [data-close-modal]').first().click();
        page.once('dialog', dialog => dialog.dismiss());
        await page.locator(`[data-team-edit-id="${plan7}"]`).click();
        assert.equal(await field(page, 'headline').inputValue(), 'Draf A belum disimpan');
        assert.deepEqual(await field(page, 'images[]').evaluate(input => [...input.files].map(file => file.name)), ['draft.png']);
        await page.locator('#content-form [data-close-modal]').first().click();
        page.once('dialog', dialog => dialog.accept());
        await page.locator('[data-new-content]').click();
        assert.equal(await field(page, 'headline').inputValue(), '');
        assert.equal(await field(page, 'workflow_version').inputValue(), '0');
        assert.equal(await field(page, 'images[]').evaluate(input => input.files.length), 0);

        const admin = await browser.newPage();
        const pic = await browser.newPage();
        const uploader = await browser.newPage({ acceptDownloads: true });
        await login(admin, 'super_admin');
        await login(pic, 'pic');
        await login(uploader, 'uploader');
        const taskUrl = origin + '/team/content/' + plan1;
        const step = (target, action) => target.locator(`form[action$="/${action}"]`);
        await admin.goto(taskUrl);
        await admin.getByText('Penugasan dan tenggat', { exact: true }).click();
        const assignment = step(admin, 'assign');
        await assignment.locator('[name=producer_id]').selectOption({label: 'Browser pic'}, {force: true});
        await assignment.locator('[name=uploader_id]').selectOption({label: 'Browser uploader'}, {force: true});
        await submit(admin, assignment);
        const send = async () => {
            await page.goto(taskUrl);
            const form = step(page, 'send');
            await form.locator('[name=confirmed]').check();
            await submit(page, form);
            assert.equal(JSON.parse(execute('inspect', plan1)).stage, 'queued');
        };
        await send();
        await pic.goto(taskUrl);
        await pic.getByText('Kembalikan brief untuk revisi', {exact: true}).click();
        const revision = step(pic, 'brief_revision');
        await revision.locator('[name=reason]').fill('Perjelas contoh untuk audiens.');
        await submit(pic, revision);
        await page.goto(workspace + '&edit_content=' + plan1);
        const version = JSON.parse(execute('inspect', plan1)).version;
        await page.locator('#content-form [data-editor-for=detail_html]').fill('Contoh sudah diperjelas untuk audiens.');
        await save(page, plan1, version);
        assert.match(JSON.parse(execute('inspect', plan1)).detail_html, /sudah diperjelas/);
        await send();
        await pic.goto(taskUrl);
        await submit(pic, step(pic, 'start'));
        await submit(pic, step(pic, 'package'));
        const preparationUrl = pic.url();
        const attach = pic.locator('#upload-material > form[data-drive-upload]');
        const uploadUrl = await attach.getAttribute('action');
        const video = Buffer.from(readFileSync(new URL('./video.webm.base64', import.meta.url), 'utf8'), 'base64');
        // EBML Void padding drives the chunk path without a large media fixture in Git.
        const bytes = Buffer.concat([video, Buffer.from([0xec, 0x10, 0x40, 0x00, 0x00]), Buffer.alloc(4 * 1024 * 1024)]);
        const asset = sandbox + '/story.webm';
        writeFileSync(asset, bytes);
        let dropped = false;
        await pic.route(uploadUrl + '/chunks/**', async route => {
            if (!dropped && route.request().postData()?.includes('name="index"\r\n\r\n1\r\n')) {
                dropped = true;
                await route.abort('failed');
            } else await route.continue();
        });
        await attach.locator('input[type=file]').setInputFiles(asset);
        await attach.locator('button[type=submit]').click();
        await pic.getByText(/1 gagal.*Koneksi terputus/).waitFor();
        await pic.reload();
        await pic.getByText('Upload tertunda', {exact: true}).waitFor();
        await attach.locator('input[type=file]').setInputFiles(asset);
        await Promise.all([
            pic.waitForResponse(response => response.url().startsWith(uploadUrl + '/chunks/') && response.status() === 201),
            attach.locator('button[type=submit]').click(),
        ]);
        await pic.locator('[data-drive-preview][data-preview-name="story.webm"]').first().waitFor({state: 'attached'});
        assert.equal(JSON.parse(execute('inspect', plan1)).package.files.length, 1);

        const produced = step(pic, 'produced');
        await produced.locator('[name=confirmed]').check();
        await submit(pic, produced);
        const captionForm = pic.locator('[data-drive-caption-form]');
        const caption = captionForm.locator('textarea');
        await caption.fill('Caption pertama #QA');
        await submit(pic, captionForm);
        const handoff = step(pic, 'handoff');
        assert.ok(await handoff.locator('button').isEnabled());
        let releaseUpload;
        const holdUpload = new Promise(resolve => { releaseUpload = resolve; });
        let committedStatus;
        await pic.route(uploadUrl, async route => {
            await holdUpload;
            committedStatus = (await route.fetch()).status();
            await route.abort('failed');
        }, {times: 1});
        await attach.locator('[name=kind]').selectOption('attachment', {force: true});
        await attach.locator('input[type=file]').setInputFiles({name: 'catatan.txt', mimeType: 'text/plain', buffer: Buffer.from('Catatan tim')});
        await attach.locator('button[type=submit]').click();
        const finalCaption = 'Caption final yang ditinjau\n#QA  ';
        await caption.fill(finalCaption);
        releaseUpload();
        await pic.getByText(/1 gagal.*Koneksi terputus/).waitFor();
        assert.equal(committedStatus, 201);
        assert.ok(await handoff.locator('button').isDisabled());
        await pic.locator('[data-drive-caption-reminder]').waitFor();
        assert.equal(await handoff.evaluate(form => form.dispatchEvent(new Event('submit', {bubbles: true, cancelable: true}))), false);
        assert.equal(await captionForm.evaluate(form => sessionStorage.getItem('imm-drive-caption:' + form.dataset.driveCaptionForm)), finalCaption);
        await Promise.all([pic.waitForNavigation({waitUntil: 'domcontentloaded'}), attach.locator('button[type=submit]').click()]);
        await pic.locator('[data-drive-caption-reminder]').waitFor({timeout: 5000});
        assert.equal(await caption.inputValue(), finalCaption);
        assert.ok(await handoff.locator('button').isDisabled());
        await submit(pic, captionForm);
        await submit(pic, handoff);
        const pending = JSON.parse(execute('inspect', plan1));
        assert.equal(pending.stage, 'ready');
        assert.equal(pending.package.caption.replaceAll('\r\n', '\n'), finalCaption);
        assert.equal(pending.package.files.length, 2);
        const packageUrl = new URL(preparationUrl);
        packageUrl.searchParams.set('tab', 'drive');
        await uploader.goto(packageUrl.href);
        const videoPreview = uploader.locator('video').first();
        await videoPreview.waitFor();
        const previewResponse = await uploader.request.get(await videoPreview.getAttribute('src'), { headers: { Range: 'bytes=0-63' } });
        assert.equal(previewResponse.status(), 206);
        assert.equal(previewResponse.headers()['content-type'], 'video/webm');
        assert.deepEqual(await previewResponse.body(), bytes.subarray(0, 64));
        await videoPreview.evaluate(video => {
            video.muted = true;
            return video.play();
        });
        await uploader.waitForFunction(() => document.querySelector('video').currentTime > 0);
        assert.ok(await videoPreview.evaluate(video => video.videoWidth > 0));
        const notices = await uploader.request.get(origin + '/team/notices');
        assert.ok((await notices.json()).items.some(notice => notice.message === 'Materi siap tayang'));
        const downloadLink = uploader.locator(`a[href$="/drive/packages/${pending.package.id}/download"]`).first();
        const downloadEvent = uploader.waitForEvent('download');
        await downloadLink.click();
        await (await downloadEvent).saveAs(sandbox + '/download.zip');
        const entries = JSON.parse(execute('inspect-zip'));
        assert.equal(entries['caption.txt'], pending.package.caption);
        assert.ok(Object.values(entries).includes(createHash('sha256').update(bytes).digest('hex')));
        assert.match(entries['urutan-file.txt'], /konten\/01_/);
        for (const platform of ['Instagram', 'TikTok']) {
            const form = step(uploader, 'publish').filter({hasText: 'Simpan konfirmasi ' + platform});
            await form.locator('[name=confirmed]').check();
            await submit(uploader, form);
            assert.equal(JSON.parse(execute('inspect', plan1)).stage, platform === 'Instagram' ? 'ready' : 'published');
        }
        await admin.goto(taskUrl);
        await admin.getByText('Riwayat aktivitas').waitFor();
        await page.goto(origin + '/brands?tab=space');
        await page.getByText('My Space', {exact: true}).first().waitFor();
        assert.equal((await page.request.get(packageUrl.href)).status(), 403);

        for (const width of [1366, 390]) {
            const calendar = await browser.newPage({viewport: {width, height: 850}});
            await calendar.addInitScript(() => {
                Map.groupBy = undefined;
                HTMLElement.prototype.showPopover = undefined;
                AbortSignal.timeout = undefined;
            });
            await login(calendar, 'uploader');
            await calendar.goto(`${origin}/brands?tab=calendar&period=${month}&view=agenda`);
            await calendar.locator('[data-overview-agenda]').getByText('Edit timeline versi satu', {exact: true}).waitFor();
            await calendar.locator('[data-brand-picker-trigger]').click();
            await calendar.getByRole('button', {name: 'Browser QA'}).click();
            await calendar.getByRole('button', {name: 'Selesai'}).click();
            const popup = calendar.locator('[data-overview-agenda] [data-content-popup]').first();
            await calendar.route(await popup.getAttribute('data-detail-url'), route => route.abort('failed'), {times: 1});
            await popup.click();
            await calendar.locator('[data-calendar-content-dialog][open]').waitFor();
            await calendar.getByText(/Koneksi terputus. Coba muat ulang detail/).waitFor();
            await calendar.getByRole('button', {name: 'Coba lagi'}).click();
            await calendar.locator('[data-calendar-detail-body][aria-busy=false]').waitFor();
            await calendar.getByRole('button', {name: 'Kembali ke kalender'}).click();
            await calendar.locator('[data-calendar-content-dialog]').waitFor({state: 'hidden'});
            await calendar.goto(origin + '/brands?tab=calendar&period=2000-02&view=agenda');
            await calendar.getByText('Bulan baru, banyak kemungkinan.').waitFor();
            await calendar.close();
        }

        const pollingSessions = [];
        const collect = Array.from({length: 20}, () => ({ sent: 0, ok: 0, elapsed: [] }));
        for (let start = 0; start < 20; start += 4) {
            const contexts = await Promise.all(Array.from({length: 4}, () => browser.newContext()));
            await Promise.all(contexts.map(async (pollContext, offset) => {
                const index = start + offset;
                const pollPage = await pollContext.newPage();
                pollingSessions[index] = pollPage;
                // Headless tabs receive controlled visibility events. HTTP goes to real Laravel sessions.
                await pollPage.addInitScript(() => {
                    window.qaVisible = true;
                    Object.defineProperty(document, 'hidden', {get: () => !window.qaVisible});
                    Object.defineProperty(document, 'visibilityState', {get: () => window.qaVisible ? 'visible' : 'hidden'});
                });
                pollPage.on('request', request => {
                    if (new URL(request.url()).pathname === '/team/notices') collect[index].sent++;
                });
                pollPage.on('response', response => {
                    if (new URL(response.url()).pathname !== '/team/notices' || !response.ok()) return;
                    collect[index].ok++;
                    const timing = response.request().timing();
                    collect[index].elapsed.push(timing.responseStart);
                });
                await login(pollPage, 'uploader');
                await pollPage.locator('[data-team-notices]').waitFor();
            }));
        }
        const samplePolls = async (visibleCount) => {
            const before = collect.map(row => ({sent: row.sent, ok: row.ok, times: row.elapsed.length}));
            await Promise.all(pollingSessions.map((pollPage, index) => pollPage.evaluate(visible => {
                window.qaVisible = visible;
                document.dispatchEvent(new Event('visibilitychange'));
            }, index < visibleCount)));
            await delay(20000);
            const sent = collect.map((row, index) => row.sent - before[index].sent);
            const ok = collect.map((row, index) => row.ok - before[index].ok);
            const elapsed = collect.flatMap((row, index) => row.elapsed.slice(before[index].times)).filter(value => value >= 0).sort((a, b) => a - b);
            const p95 = elapsed[Math.ceil(elapsed.length * 0.95) - 1];
            return {visibleCount, seconds: 20, sent, ok, p95ResponseStartMs: p95};
        };
        const all = await samplePolls(20);
        const one = await samplePolls(1);
        console.log('Notification polling QA', JSON.stringify({ all, one }));
        assert(all.ok.every(count => count >= 1));
        assert(one.ok[0] >= 1);
        assert(one.sent.slice(1).every(count => count === 0));
        await Promise.all(pollingSessions.map(pollPage => pollPage.context().close()));

        await uploader.setViewportSize({width: 400, height: 580});
        await uploader.goto(packageUrl.href);
        const driveScroll = () => {
            const regions = document.querySelectorAll('.studio-shell [data-studio-scroll]');
            const scroller = Array.from(regions).find(region => region.getClientRects().length
                && region.scrollHeight > region.clientHeight + 1 && ['auto', 'scroll'].includes(getComputedStyle(region).overflowY))
                ?? document.scrollingElement;
            scroller.scrollTop = 170;
            return scroller.scrollTop;
        };
        const previousTop = await uploader.evaluate(driveScroll);
        assert(previousTop > 0);
        await uploader.waitForFunction(top => history.state?.plannerScroll === top, previousTop);
        const scrollSnapshot = () => ({
            url: location.href, state: history.state, saved: sessionStorage.getItem('scp:scroll:' + location.pathname + location.search),
            navigation: performance.getEntriesByType('navigation')[0]?.type,
            scroll: [...document.querySelectorAll('[data-studio-scroll]'), document.scrollingElement].map(region => [
                region.scrollTop, region.scrollHeight, region.clientHeight, getComputedStyle(region).overflowY,
            ]),
        });
        const beforeBack = await uploader.evaluate(scrollSnapshot);
        await uploader.locator('#dashboard-calendar-tab').evaluate(tab => tab.focus({preventScroll: true}));
        await uploader.keyboard.press('Enter');
        await uploader.waitForURL(/tab=calendar/);
        await uploader.locator('[data-overview-calendar]').waitFor();
        await uploader.locator('[data-brand-picker-trigger]').click();
        await uploader.getByRole('button', {name: 'Browser QA'}).click();
        await uploader.getByRole('button', {name: 'Selesai'}).click();
        const filter = new URL(uploader.url()).searchParams.get('brands');
        assert.equal(filter, String(brand));
        await uploader.goBack();
        await uploader.waitForURL(packageUrl.href);
        try {
            await uploader.waitForFunction(top => [...document.querySelectorAll('[data-studio-scroll]'), document.scrollingElement]
                .some(region => Math.abs(region.scrollTop - top) <= 1), previousTop, {timeout: 5000});
        } catch (error) {
            console.log('Scroll restoration QA', JSON.stringify({ previousTop, beforeBack, afterBack: await uploader.evaluate(scrollSnapshot) }));
            throw error;
        }
        await uploader.goForward();
        await uploader.waitForURL(/tab=calendar/);
        await uploader.locator('[data-overview-calendar]').waitFor();
        assert.equal(new URL(uploader.url()).searchParams.get('brands'), filter);

    } finally {
        await browser?.close();
        if (server && server.exitCode === null) {
            const stopped = new Promise(resolve => server.once('exit', resolve));
            server.kill();
            await stopped;
        }
        rmSync(sandbox, { recursive: true, force: true });
    }
});
