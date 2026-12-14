import assert from 'node:assert/strict';
import { execFile, execFileSync } from 'node:child_process';
import { createHash, randomBytes } from 'node:crypto';
import { appendFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as sleep } from 'node:timers/promises';
import { promisify } from 'node:util';

const [baseline, candidate, successor, output, mode] = process.argv.slice(2);
assert(output && (!mode || mode === '--recovery-only'), 'Usage: node tests/release/local-release.mjs BASE CANDIDATE SUCCESSOR OUTPUT_DIR [--recovery-only]');
const recoveryOnly = mode === '--recovery-only';
assert.notEqual(baseline, candidate);
assert.notEqual(candidate, successor);
const here = dirname(fileURLToPath(import.meta.url));
const scripts = resolve(here, '../../deployment');
const lab = resolve(output);
mkdirSync(lab, { recursive: false });
const name = 'scp-rv-' + randomBytes(5).toString('hex');
const containers = [];
const volumes = [];
const networks = [];
const state = '/run/scp-scheduler';
const data = '/app/storage/app';
const dbName = 'scp_release_lab';
const dbSecret = randomBytes(24).toString('hex');
const appKey = 'base64:' + randomBytes(32).toString('base64');
const tracePath = resolve(lab, 'trace.jsonl');
const evidence = resolve(lab, 'evidence.jsonl');
const nginxConf = resolve(lab, 'nginx.conf');
const docker = (args, options = {}) => execFileSync('docker', args, {
    encoding: 'utf8', maxBuffer: 32 * 1024 * 1024, timeout: 90000, ...options,
});
const log = (step, fields = {}) => {
    const entry = JSON.stringify({ step, at: new Date().toISOString(), ...fields });
    appendFileSync(evidence, entry + '\n');
    console.log(entry);
};
function network(suffix) {
    const id = `${name}-${suffix}`;
    docker(['network', 'create', id]);
    networks.push(id);
    return id;
}
function volume(suffix) {
    const id = `${name}-${suffix}`;
    docker(['volume', 'create', id]);
    volumes.push(id);
    return id;
}
function run(suffix, args) {
    const id = `${name}-${suffix}`;
    docker(['run', '-d', '--name', id, ...args]);
    containers.push(id);
    return id;
}
const bind = (source, target, readonly = true) => ['--mount', `type=bind,source=${source},target=${target}${readonly ? ',readonly' : ''}`];
const mount = (source, target) => ['--mount', `type=volume,source=${source},target=${target}`];
const port = (id) => docker(['port', id, '8080/tcp']).trim().split(':').at(-1);
const origin = (id) => `http://127.0.0.1:${port(id)}`;
const ip = (id) => docker(['inspect', '--format', '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}', id]).trim();
const copy = (id, from, to) => docker(['cp', `${id}:${from}`, to]);
const env = (values) => Object.entries(values).flatMap(([key, value]) => ['-e', `${key}=${value}`]);
const records = () => existsSync(tracePath) ? readFileSync(tracePath, 'utf8').trim().split('\n').filter(Boolean).map(JSON.parse) : [];
const marked = (slot, command, id) => records().find(row => row.slot === slot && row.phase === 'finish'
    && row.command === command && (command === 'team:remind' ? row.notices.some(key => key.startsWith(`${id}:`)) : !row.cleanup_ids.includes(id)));

async function until(check, description, timeout = 75000) {
    const started = Date.now();
    let error;
    while (Date.now() - started < timeout) {
        try {
            const result = await check();
            if (result) return result;
        } catch (caught) {
            error = caught;
        }
        await sleep(500);
    }
    throw new Error(`Timed out: ${description}`, { cause: error });
}

function launchDb(net, suffix) {
    return run(suffix, ['--network', net, ...env({ MYSQL_DATABASE: dbName, MYSQL_USER: 'planner', MYSQL_PASSWORD: dbSecret,
        MYSQL_ROOT_PASSWORD: dbSecret }), 'mysql:8.4']);
}
function mysql(id, program, args, options) {
    return docker(['exec', '-i', '-e', `MYSQL_PWD=${dbSecret}`, id, program, '-u', 'planner', ...args], options);
}
async function dbReady(id) {
    await until(() => mysql(id, 'mysql', ['-h', '127.0.0.1', dbName, '-N', '-e', 'SELECT 1'], { stdio: ['ignore', 'pipe', 'ignore'] }).trim() === '1', 'MySQL startup');
}

function overlay(image, slot) {
    const id = docker(['create', image]).trim();
    const files = [];
    try {
        for (const [route, suffix] of [['console', 'scheduler-trace'], ['web', 'slow-route']]) {
            const path = resolve(lab, `${slot}-${route}.php`);
            copy(id, `/app/routes/${route}.php`, path);
            appendFileSync(path, readFileSync(resolve(here, `${suffix}.php`)));
            files.push(...bind(path, `/app/routes/${route}.php`));
        }
        return files;
    } finally {
        docker(['rm', id]);
    }
}
function launchApp(slot, image, net, db, storage, gate, { legacy = false, serverOnly = false } = {}) {
    return run(slot.toLowerCase(), ['--network', net, '--publish', '127.0.0.1::8080', '--restart', 'unless-stopped', '--stop-timeout', '70',
        ...env({ APP_KEY: appKey, DB_CONNECTION: 'mysql', DB_HOST: db, DB_DATABASE: dbName, DB_USERNAME: 'planner', DB_PASSWORD: dbSecret,
            CACHE_STORE: 'database', SESSION_DRIVER: 'database', SESSION_SECURE_COOKIE: 'false', MAIL_MAILER: 'array',
            MEDIA_DISK: 'public', SCP_RELEASE: slot, ...(!legacy ? { SCP_SCHEDULER_SLOT: slot, SCP_SCHEDULER_STATE: state } : {}) }),
        ...mount(storage, data), ...mount(gate, state), ...bind(lab, '/lab', false), ...overlay(image, slot),
        ...(serverOnly ? ['--entrypoint', 'frankenphp', image, 'run', '--config', '/etc/frankenphp/Caddyfile', '--adapter', 'caddyfile'] : [image]),
    ]);
}
function toolBox(suffix, gate, storage, image) {
    const id = run(suffix, ['--network', 'none', '--user', '0', ...mount(gate, state), ...mount(storage, data),
        ...bind(scripts, '/release'), ...bind(lab, '/lab', false), '--entrypoint', 'sleep', image, 'infinity']);
    docker(['exec', id, 'bash', '-ec', `touch ${state}/lock; chown -R 1001:1001 ${state} ${data}; chmod 664 ${state}/lock`]);
    return id;
}
const gate = (tool, method, ...args) => docker(['exec', tool, 'bash', '-ec',
    `scheduler_state=${state}; source /release/release-switch.sh; "$@"`, 'gate', method, ...args]).trim();
const canRestore = (tool, old) => {
    try { gate(tool, 'can_restore_previous_upstream', old); return true; } catch { return false; }
};
const fixture = (id, ...args) => docker(['exec', id, 'php', '/lab/fixture.php', ...args]);
const snapshot = (id) => JSON.parse(fixture(id, 'state'));
const request = (base, path, options = {}) => fetch(base + path, { redirect: 'manual', signal: AbortSignal.timeout(12000), ...options });
async function healthy(base, slot) {
    return until(async () => {
        const response = await request(base, '/up');
        await response.text();
        return response.ok && response.headers.get('x-scp-release') === slot;
    }, `${slot} health at ${base}`, 25000);
}
async function assets(base) {
    const response = await request(base, '/login');
    assert.equal(response.status, 200);
    const paths = [...new Set((await response.text()).match(/\/build\/assets\/[^"<>\s?]+\.(css|js)/g))];
    assert(paths.some(path => path.endsWith('.css')) && paths.some(path => path.endsWith('.js')));
    for (const path of paths) {
        const asset = await request(base, path);
        assert.equal(asset.status, 200);
        await asset.arrayBuffer();
    }
    return paths;
}
function config(id, invalid = false) {
    return invalid ? 'intentionally invalid config;\n' : `server { listen 8080; client_max_body_size 8m; location / {
        proxy_set_header Host $http_host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_pass http://${ip(id)}:8080;
    } }\n`;
}
function reload(proxy, app, invalid = false) {
    writeFileSync(nginxConf, config(app, invalid));
    docker(['cp', nginxConf, `${proxy}:/etc/nginx/conf.d/default.conf`]);
    docker(['exec', proxy, 'sh', '-ec', 'nginx -t && nginx -s reload']);
}
const cookiePairs = (response) => response.headers.getSetCookie().map(cookie => cookie.split(';', 1)[0]).join('; ');
const csrf = (html) => html.match(/<meta name="csrf-token" content="([^"]+)"/)?.[1] ?? html.match(/name="_token" value="([^"]+)"/)?.[1];
async function login(base, role) {
    const response = await request(base, '/login');
    const token = csrf(await response.text());
    assert(token);
    const body = new URLSearchParams({ _token: token, email: `${role}@example.test`, password: 'Release-Lab-Only-4529' });
    const signedIn = await request(base, '/login', { method: 'POST', headers: { cookie: cookiePairs(response) }, body });
    assert.equal(signedIn.status, 302);
    const cookies = cookiePairs(signedIn);
    await signedIn.text();
    const account = await request(base, '/brands?tab=brand', { headers: { cookie: cookies } });
    const html = await account.text();
    assert([200, 403].includes(account.status));
    const sessionToken = csrf(html) || decodeURIComponent(cookies.match(/XSRF-TOKEN=([^; ]+)/)?.[1] ?? '');
    return { cookies, token: sessionToken };
}
const signed = (base, path, session) => request(base, path, { headers: { cookie: session.cookies } });
async function submit(base, path, session, values, method = 'POST') {
    const response = await request(base, path, { method: 'POST', headers: { cookie: session.cookies, accept: 'application/json' },
        body: new URLSearchParams({ _token: session.token, _method: method, ...values }) });
    return { status: response.status, location: response.headers.get('location'), body: await response.text() };
}
async function cycle(app, slot, id) {
    const after = Date.now() / 1000;
    fixture(app, 'cycle', String(id));
    await until(() => marked(slot, 'team:remind', id), `reminder ${slot}/${id}`);
    await until(() => records().some(row => row.time > after && row.slot === slot && row.phase === 'finish'
        && row.command === 'media:cleanup' && !row.cleanup_ids.includes(id)), `cleanup ${slot}/${id}`);
    const stored = snapshot(app);
    assert.equal(stored.team_notices.filter(row => row.team_workflow_id === id).length, 1);
    assert(!stored.media_deletions.some(row => row.id === id));
    assert(!Object.hasOwn(stored.files.drive, `release-lab/clean-${id}.txt`));
}
async function checkZip(base, slot, userSession) {
    const response = await signed(base, '/drive/packages/32/download', userSession);
    if (!response.ok) assert.fail(`Download returned ${response.status}: ${await response.text()}`);
    writeFileSync(resolve(lab, 'download.zip'), Buffer.from(await response.arrayBuffer()));
    return JSON.parse(fixture(slot, 'zip'));
}

const chunkToken = '6c9bfe74-c004-4efa-a51f-dd513ce71dbe';
const chunkBytes = 4 * 1024 * 1024;
async function uploadPart(base, index) {
    const pic = await login(base, 'pic');
    const task = await signed(base, '/team/content/34', pic);
    assert.equal(task.status, 200);
    const form = new FormData();
    for (const [key, value] of Object.entries({ _token: csrf(await task.text()), name: 'pending.txt', kind: 'attachment',
        size: String(chunkBytes + 1), count: '2', index: String(index) })) form.set(key, value);
    form.set('chunk', new Blob([Buffer.alloc(index === 0 ? chunkBytes : 1, 65)]), 'part');
    const response = await request(base, `/drive/packages/34/files/chunks/${chunkToken}`, {
        method: 'POST', headers: {cookie: pic.cookies, accept: 'application/json'}, body: form,
    });
    const text = await response.text();
    assert.equal(response.status, index === 0 ? 200 : 201, text);
    const body = JSON.parse(text);
    assert.equal(body.complete, index !== 0);
    assert.equal(body.next_index, index + 1);
}

try {
    for (const [slot, image] of [['A', baseline], ['B', candidate], ['C', successor]]) {
        log('image', { slot, image, inspected: docker(['image', 'inspect', '--format', '{{.Id}} {{index .Config.Labels "org.opencontainers.image.revision"}}', image]).trim() });
    }
    writeFileSync(resolve(lab, 'fixture.php'), readFileSync(resolve(here, 'fixture.php')));
    const net = network('network');
    const db = launchDb(net, 'db');
    const storage = volume('storage');
    const ownership = volume('ownership');
    const control = toolBox('control', ownership, storage, candidate);
    await dbReady(db);
    const a = launchApp('A', baseline, net, db, storage, ownership, { legacy: true, serverOnly: recoveryOnly });
    docker(['exec', a, 'php', 'artisan', 'migrate', '--force']);
    fixture(a, 'seed');
    writeFileSync(nginxConf, config(a));
    const proxy = run('nginx', ['--network', net, '--publish', '127.0.0.1::8080', ...bind(nginxConf, '/tmp/initial.conf'),
        '--entrypoint', 'sh', 'nginx:1.31.9-alpine', '-ec', 'cp /tmp/initial.conf /etc/nginx/conf.d/default.conf; exec nginx -g "daemon off;"']);
    const publicUrl = origin(proxy);
    await healthy(publicUrl, 'A');
    const b = launchApp('B', candidate, net, db, storage, ownership);
    const bUrl = origin(b);
    await healthy(bUrl, 'B');
    let aLogin;
    if (recoveryOnly) {
        docker(['exec', b, 'php', 'artisan', 'migrate', '--force']);
        docker(['stop', a]);
        reload(proxy, b);
        await healthy(publicUrl, 'B');
        gate(control, 'activate_release_slot', '', 'B');
        aLogin = await login(publicUrl, 'super_admin');
        log('B ready for recovery-only verification', { http: 'B', jobs: 'B' });
    } else {
        assert.equal((await request(bUrl, '/brands')).status, 503);
        assert.equal((await request(bUrl, '/brands', { method: 'POST' })).status, 503);
        await until(() => marked('A', 'team:remind', 11), 'legacy reminder before migration');
        await until(() => marked('A', 'media:cleanup', 11), 'legacy cleanup before migration');
        assert(!records().some(row => row.slot === 'B'));
        await assets(publicUrl);
        log('A candidate rejected before migration', { http: 'A', jobs: 'A', notice: 11, cleanup: 11, standbyWrite: 503 });

        docker(['restart', b]);
        docker(['exec', b, 'php', 'artisan', 'migrate', '--force']);
        await healthy(origin(b), 'B');
        assert.equal((await request(origin(b), '/brands')).status, 503);
        await cycle(a, 'A', 12);
        await healthy(publicUrl, 'A');
        assert(!records().some(row => row.slot === 'B'));
        log('B candidate rejected after migration', { http: 'A', jobs: 'A', notice: 12, cleanup: 12, standby: 503 });

        assert.throws(() => reload(proxy, b, true));
        await healthy(publicUrl, 'A');
        reload(proxy, a);
        reload(proxy, b);
        await healthy(publicUrl, 'B');
        const brokenProbe = await request(publicUrl, '/assets/probe-intentionally-missing.js');
        assert(!brokenProbe.ok);
        await brokenProbe.text();
        assert.equal((await request(publicUrl, '/brands', { method: 'POST' })).status, 503);
        assert(canRestore(control, ''));
        reload(proxy, a);
        await healthy(publicUrl, 'A');
        assert(!records().some(row => row.slot === 'B'));
        log('C reload and post-switch probe failures', { recovered: 'A', jobs: 'A', standbyWrite: 503, failingProbe: brokenProbe.status });

        aLogin = await login(publicUrl, 'super_admin');
        writeFileSync(resolve(lab, 'hold-A'), 'hold next actual scheduled reminder');
        fixture(a, 'cycle', '13');
        await until(() => records().some(row => row.slot === 'A' && row.command === 'team:remind'
            && row.phase === 'start' && row.workflow_ids.includes(13)), 'in-flight legacy reminder');
        const oldRequest = request(publicUrl, '/release-lab-slow').then(async response => [response.status, await response.text()]);
        await until(() => existsSync(resolve(lab, 'slow-A')), 'old upstream request accepted');
        const traffic = [];
        let sampleTraffic = true;
        const trafficLoop = (async () => {
            while (sampleTraffic) {
                const at = Date.now();
                try {
                    const health = await request(publicUrl, '/up');
                    await health.text();
                    const app = await signed(publicUrl, '/brands?tab=brand', aLogin);
                    await app.text();
                    traffic.push({ at, health: health.status, slot: health.headers.get('x-scp-release'), app: app.status });
                } catch (error) {
                    traffic.push({ at, error: String(error) });
                }
                await sleep(60);
            }
        })();
        try {
            reload(proxy, b);
            await healthy(publicUrl, 'B');
            await assets(publicUrl);
            // Run this blocking host operation asynchronously while recording HTTP availability.
            await promisify(execFile)(process.env.SCP_LAB_BASH || 'bash', ['-ec',
                'release_scripts=deployment; source "$release_scripts/release-switch.sh"; quiesce_legacy_scheduler "$1" && retire_legacy_slot "$1"', 'lab', a],
            { cwd: resolve(here, '../..'), timeout: 85000, env: { ...process.env, MSYS_NO_PATHCONV: '1' } });
            assert(marked('A', 'team:remind', 13), 'Legacy in-flight reminder finished before admission');
            gate(control, 'activate_release_slot', '', 'B');
            docker(['rm', a]);
            await healthy(publicUrl, 'B');
            const saved = await submit(publicUrl, '/brands', aLogin, { name: 'Saved after promotion' });
            assert.equal(saved.status, 302, saved.body);
            assert(snapshot(b).brands.some(row => row.name === 'Saved after promotion'));
            assert.deepEqual(await oldRequest, [200, 'finished A']);
        } finally {
            sampleTraffic = false;
            await trafficLoop;
            writeFileSync(resolve(lab, 'traffic.json'), JSON.stringify(traffic, null, 2));
        }
        assert(!traffic.some(row => row.error || row.health !== 200 || ![200, 503].includes(row.app)));
        const interrupted = traffic.filter(row => row.app === 503);
        log('C promotion and traffic', { from: 'A', to: 'B', inFlight: 13, requests: traffic.length, standbyResponses: interrupted.length,
            observedBlockedMs: interrupted.length > 1 ? interrupted.at(-1).at - interrupted[0].at : 0, oldestRequest: '200 finished A' });
        assert.throws(() => docker(['start', a]));
        assert(!canRestore(control, ''));
        await cycle(b, 'B', 21);
        await cycle(b, 'B', 22);
        log('B exclusive scheduler', { http: 'B', jobs: 'B', reminders: [21, 22], cleaned: [21, 22], restartA: 'container removed' });
    }

    fixture(b, 'candidate');
    const archived = await submit(publicUrl, '/contents/31', aLogin, {}, 'DELETE');
    assert.equal(archived.status, 302, archived.body);
    assert.match(archived.location, /\/archive/);
    const period = snapshot(b).content_plans.find(row => row.id === 35).posting_date.slice(0, 7);
    const caption = 'Caption dari rilis B\n\nBaris kedua #pulih\n';
    const edited = await submit(publicUrl, '/drive/packages/35', aLogin,
        { brand_id: '1', content_plan_id: '35', folder_id: '1', planner_month: period, caption }, 'PUT');
    assert.equal(edited.status, 302, edited.body);
    const uploader = await login(publicUrl, 'uploader');
    const uploaderPage = await signed(publicUrl, '/team/content/32', uploader);
    assert.equal(uploaderPage.status, 200);
    uploader.token = csrf(await uploaderPage.text());
    const published = await submit(publicUrl, '/team/content/32/publish', uploader, { version: '1', confirmed: '1', platform: 'instagram' });
    assert.equal(published.status, 302, published.body);
    let saved = snapshot(b);
    assert(saved.content_plans.find(row => row.id === 31).deleted_at);
    assert.equal(saved.drive_packages.find(row => row.id === 35).caption, caption);
    assert.deepEqual(Object.keys(JSON.parse(saved.team_workflows.find(row => row.id === 32).publications)), ['instagram']);
    assert(saved.media_deletions.some(row => row.id === 31 && row.retry_at));
    const zipped = await checkZip(publicUrl, b, uploader);
    assert(Object.keys(zipped).length >= 3);
    await uploadPart(publicUrl, 0);

    const c = launchApp('C', successor, net, db, storage, ownership);
    await healthy(origin(c), 'C');
    reload(proxy, c);
    await healthy(publicUrl, 'C');
    assert.equal((await signed(publicUrl, '/brands?tab=brand', aLogin)).status, 503);
    gate(control, 'activate_release_slot', 'B', 'C');
    assert.equal((await signed(publicUrl, '/brands?tab=brand', aLogin)).status, 200);
    docker(['restart', b]);
    writeFileSync(resolve(lab, 'hold-C'), 'hold next active scheduled reminder');
    fixture(c, 'cycle', '24');
    await until(() => records().some(row => row.slot === 'C' && row.command === 'team:remind'
        && row.phase === 'start' && row.workflow_ids.includes(24)), 'in-flight active reminder');
    docker(['restart', c]);
    assert(marked('C', 'team:remind', 24), 'Active in-flight reminder finished before restart');
    assert.equal(snapshot(c).team_notices.filter(row => row.team_workflow_id === 24).length, 1);
    await healthy(publicUrl, 'C');
    assert.equal((await signed(origin(b), '/brands?tab=brand', aLogin)).status, 503);
    await cycle(c, 'C', 23);
    assert(!canRestore(control, 'B'));
    log('E managed switch and restart', { http: 'C', jobs: 'C', reminder: 23, cleaned: 23, restartedB: 'standby 503', restartedC: 'healthy', inFlight: 24 });

    // Stop application writers before capturing cloud-free, consistent SQL and volume snapshots.
    docker(['stop', b, c]);
    saved = snapshotFromStopped(c, successor, net, db, storage, ownership);
    const dump = mysql(db, 'mysqldump', ['--single-transaction', '--no-tablespaces', dbName], { encoding: 'buffer' });
    writeFileSync(resolve(lab, 'source.sql'), dump);
    docker(['exec', control, 'tar', '-cf', '/lab/media.tar', '-C', data, '.']);
    const started = Date.now();
    const restoreNet = network('restore');
    const restoreDb = launchDb(restoreNet, 'db-restore');
    const restoreVolume = volume('storage-restore');
    const restoreGate = volume('ownership-restore');
    const recovery = toolBox('control-restore', restoreGate, restoreVolume, successor);
    await dbReady(restoreDb);
    mysql(restoreDb, 'mysql', [dbName], { input: dump });
    docker(['exec', recovery, 'tar', '-xf', '/lab/media.tar', '-C', data]);
    gate(recovery, 'activate_release_slot', '', 'R');
    const restored = launchApp('R', successor, restoreNet, restoreDb, restoreVolume, restoreGate, { serverOnly: true });
    const restoredUrl = origin(restored);
    await healthy(restoredUrl, 'R');
    assert.deepEqual(snapshot(restored), saved);
    const permissions = {};
    for (const [role, expected] of [['super_admin', 200], ['copywriter', 403], ['pic', 403], ['uploader', 200]]) {
        const user = await login(restoredUrl, role);
        const file = await signed(restoredUrl, '/drive/files/1/download', user);
        assert.equal(file.status, expected);
        permissions[role] = file.status;
        if (file.ok) assert.equal(createHash('sha256').update(Buffer.from(await file.arrayBuffer())).digest('hex'), saved.files.drive['release-lab/slide-1.png']);
        else await file.text();
    }
    assert.deepEqual(await checkZip(restoredUrl, restored, await login(restoredUrl, 'uploader')), zipped);
    await uploadPart(restoredUrl, 1);
    assert.equal(snapshot(restored).drive_files.find(row => row.drive_package_id === 34).size, chunkBytes + 1);
    log('restore verified', { durationMs: Date.now() - started, sqlSha256: createHash('sha256').update(dump).digest('hex'),
        rows: Object.fromEntries(Object.entries(saved).filter(([, value]) => Array.isArray(value)).map(([table, rows]) => [table, rows.length])), files: saved.files, permissions, zip: zipped, resumedUploadBytes: chunkBytes + 1 });

    // Only the backup copy is exposed to A. The source's gate refuses the downgrade.
    assert(!canRestore(control, ''));
    const rolledBack = launchApp('Legacy', baseline, restoreNet, restoreDb, restoreVolume, restoreGate, { legacy: true });
    const legacyUrl = origin(rolledBack);
    await healthy(legacyUrl, 'Legacy');
    const legacyAdmin = await login(legacyUrl, 'super_admin');
    const legacyArchive = await signed(legacyUrl, '/team/content/31', legacyAdmin);
    assert.equal(legacyArchive.status, 200);
    await legacyArchive.text();
    await until(() => marked('Legacy', 'team:remind', 31), 'legacy generated a reminder for archived plan');
    await until(() => marked('Legacy', 'media:cleanup', 31), 'legacy removed deferred media before retry time');
    const legacyMaterial = await submit(legacyUrl, '/drive/packages/35', legacyAdmin,
        { brand_id: '1', content_plan_id: '35', folder_id: '1', planner_month: period, caption: 'Legacy overwrite' }, 'PUT');
    assert.equal(legacyMaterial.status, 302, legacyMaterial.body);
    const diagnostic = snapshot(rolledBack);
    assert.equal(diagnostic.drive_packages.find(row => row.id === 35).caption, 'Legacy overwrite');
    assert.equal(diagnostic.drive_packages.find(row => row.id === 35).material_revision, saved.drive_packages.find(row => row.id === 35).material_revision);
    assert.deepEqual(snapshotFromStopped(c, successor, net, db, storage, ownership), saved);
    log('D incompatible downgrade isolated to recovery copy', { sourceRecovery: 'compatible forward only', archivedPlanVisible: 31,
        reminderForArchivedPlan: 31, deferredCleanupExecuted: 31, staleRevisionRetained: 35 });
    const actual = records().filter(row => row.phase === 'start' && row.slot !== 'Legacy');
    const perMinute = actual.map(row => `${Math.floor(row.time / 60)}:${row.command}`);
    assert.equal(new Set(perMinute).size, perMinute.length);
    log('real scheduler checked', { starts: actual.length, duplicates: 0, missedFixtureJobs: 0 });
} catch (error) {
    log('failure', { message: String(error), stack: error.stack, cause: error.cause?.message });
    for (const container of containers) {
        try { writeFileSync(resolve(lab, `${container}.log`), docker(['logs', '--timestamps', container])); } catch { /* retired container */ }
    }
    throw error;
} finally {
    for (const args of [['rm', '-f', ...containers.reverse()], ['volume', 'rm', ...volumes.reverse()], ['network', 'rm', ...networks.reverse()]]) {
        if (args.length > 2) try { docker(args, { stdio: 'ignore' }); } catch { /* some containers may already be gone */ }
    }
}

function snapshotFromStopped(original, image, net, db, storage, gateVolume) {
    assert.equal(docker(['inspect', '--format', '{{.State.Running}}', original]).trim(), 'false');
    return JSON.parse(docker(['run', '--rm', '--network', net,
        ...env({ APP_KEY: appKey, DB_CONNECTION: 'mysql', DB_HOST: db, DB_DATABASE: dbName, DB_USERNAME: 'planner', DB_PASSWORD: dbSecret }),
        ...mount(storage, data), ...mount(gateVolume, state), ...bind(lab, '/lab', false), '--entrypoint', 'php', image, '/lab/fixture.php', 'state']));
}
