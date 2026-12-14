import test from 'node:test';
import assert from 'node:assert/strict';
import {cancelDriveUpload, DriveUploadError, pendingDriveUploads, uploadDriveFile, uploadDriveBatch, DRIVE_CHUNK_BYTES} from '../../resources/js/drive-upload.js';

const file = {name: 'final.mp4', size: 20};
function transport({status = 201, contentType = 'application/json', body = '{"message":"File tersimpan."}', event = 'load'} = {}) {
    const entries = [];
    const xhr = {status, responseText: body, upload: {}, headers: {},
        open(method, url) { this.method = method; this.url = url; },
        setRequestHeader(name, value) { this.headers[name] = value; },
        getResponseHeader() { return contentType; },
        send() { queueMicrotask(() => this[`on${event}`]()); }};
    return {xhr, entries, promise: uploadDriveFile({url: '/drive/packages/1/files', fields: [['_token', 'test-only'], ['kind', 'asset']], file,
        createXHR: () => xhr, createData: () => ({append(...entry) { entries.push(entry); }})})};
}

test('only a JSON creation acknowledgement confirms upload and sends the captured metadata', async () => {
    const {promise, xhr, entries} = transport();
    await promise;
    assert.equal(xhr.method, 'POST');
    assert.equal(xhr.timeout, 600000);
    assert.equal(xhr.headers.Accept, 'application/json');
    assert.deepEqual(entries.filter(([name]) => name !== 'upload_token'), [['_token', 'test-only'], ['kind', 'asset'], ['files[]', file, file.name]]);
    assert.match(entries.find(([name]) => name === 'upload_token')[1], /^[a-f0-9-]{36}$/);
});

test('a lost small upload acknowledgement reuses the token but another confirmed action gets a new one', async () => {
    const failed = transport({event: 'error'});
    await assert.rejects(failed.promise, DriveUploadError);
    const retry = transport();
    await retry.promise;
    const next = transport();
    await next.promise;
    const token = ({entries}) => entries.find(([name]) => name === 'upload_token')[1];
    assert.equal(token(retry), token(failed));
    assert.notEqual(token(next), token(retry));
});

test('login HTML, a login JSON message with HTTP 200, and broken JSON never report success', async () => {
    for (const response of [
        {status: 200, contentType: 'text/html', body: '<form>Login</form>'},
        {status: 200, body: '{"message":"Unauthenticated."}'},
        {status: 201, body: 'not-json'},
    ]) await assert.rejects(transport(response).promise, error => error instanceof DriveUploadError && error.stopBatch);
});

test('server validation errors remain readable and permit trying other valid files', async () => {
    await assert.rejects(transport({status: 422, body: '{"errors":{"files.0":["Thumbnail maksimal 10 MB."]}}'}).promise,
        error => error.message === 'Thumbnail maksimal 10 MB.' && !error.stopBatch);
});

test('expired access, network loss, timeout and abort all settle instead of leaving upload busy forever', async () => {
    for (const status of [401, 403, 419]) await assert.rejects(transport({status}).promise, error => error.stopBatch);
    for (const event of ['error', 'timeout', 'abort']) await assert.rejects(transport({event}).promise, error => error.stopBatch);
});

test('a stopped batch retains failed and unattempted files without sending more requests', async () => {
    const files = ['saved', 'session-expired', 'not-attempted'];
    const attempted = [];
    const failed = await uploadDriveBatch(files, async value => {
        attempted.push(value);
        if (value === 'session-expired') throw new DriveUploadError('Login kembali', true);
    });
    assert.deepEqual(attempted, ['saved', 'session-expired']);
    assert.deepEqual(failed.map(item => item.file), ['session-expired', 'not-attempted']);
});

test('partial retry uploads only failed files and never resends confirmed successes', async () => {
    const files = ['first', 'bad-file', 'last'];
    const failed = await uploadDriveBatch(files, async value => { if (value === 'bad-file') throw new DriveUploadError('Validasi'); });
    assert.deepEqual(failed.map(item => item.file), ['bad-file']);
    const retried = [];
    assert.deepEqual(await uploadDriveBatch(failed.map(item => item.file), async value => { retried.push(value); }), []);
    assert.deepEqual(retried, ['bad-file']);
});

function chunkTransport(replies) {
    const requests = [];
    const source = {name: 'large.mp4', size: DRIVE_CHUNK_BYTES * 2 + 19, slice(start, end) { return {size: end - start, start, end}; }};
    const options = {url: '/drive/packages/5/files', fields: [['_token', 'csrf'], ['kind', 'asset']], file: source,
        newToken: () => 'bfb0ff56-18ee-4c11-a17b-4231bdd15fb3',
        createData: () => ({entries: [], append(...value) { this.entries.push(value); }}),
        createXHR() {
            return {upload: {}, open(method, url) { this.url = url; }, setRequestHeader() {}, getResponseHeader() { return 'application/json'; },
                send(data) { requests.push({url: this.url, entries: data.entries}); const reply = replies.shift();
                    this.status = reply.status || 200; this.responseText = JSON.stringify(reply.body || {});
                    queueMicrotask(() => this[`on${reply.event || 'load'}`]()); }};
        }};
    return {requests, options};
}

test('large files use bounded contiguous parts and require a final assembly acknowledgement', async () => {
    const {requests, options} = chunkTransport([
        {body: {message: 'part', complete: false, next_index: 1}},
        {body: {message: 'part', complete: false, next_index: 2}},
        {status: 201, body: {message: 'saved', complete: true, next_index: 3}},
    ]);
    await uploadDriveFile(options);
    assert.equal(requests.length, 3);
    assert.equal(new Set(requests.map(r => r.url)).size, 1);
    const parts = requests.map(r => r.entries.find(e => e[0] === 'chunk')[1]);
    assert.deepEqual(parts.map(p => [p.start, p.end]), [[0, DRIVE_CHUNK_BYTES], [DRIVE_CHUNK_BYTES, DRIVE_CHUNK_BYTES * 2], [DRIVE_CHUNK_BYTES * 2, options.file.size]]);
    assert.ok(parts.every(p => p.size <= DRIVE_CHUNK_BYTES));
    assert.ok(requests.every(r => r.entries.some(e => e[0] === '_token' && e[1] === 'csrf')));
});

test('retry keeps the upload token and resumes after the last server acknowledgement', async () => {
    const {requests, options} = chunkTransport([
        {body: {message: 'part', complete: false, next_index: 1}}, {event: 'error'},
        {body: {message: 'part', complete: false, next_index: 2}},
        {status: 201, body: {message: 'saved', complete: true, next_index: 3}},
    ]);
    await assert.rejects(uploadDriveFile(options), error => error.stopBatch);
    await uploadDriveFile(options);
    assert.equal(new Set(requests.map(r => r.url)).size, 1);
    assert.deepEqual(requests.map(r => r.entries.find(e => e[0] === 'index')[1]), ['0', '1', '0', '2']);
});

test('malformed and premature chunk acknowledgements never mark a large file saved', async () => {
    for (const reply of [
        {body: {message: 'part', complete: false, next_index: 3}},
        {status: 201, body: {message: 'saved', complete: true, next_index: 1}},
        {status: 201, body: {message: 'saved'}},
    ]) {
        const {options} = chunkTransport([reply]);
        await assert.rejects(uploadDriveFile(options), error => error instanceof DriveUploadError && error.stopBatch);
    }
});

test('a reselected file resumes after reload and a different file with identical metadata does not reuse its token', async () => {
    const records = new Map();
    const storage = {getItem: key => records.get(key) ?? null, setItem: (key, value) => records.set(key, value), removeItem: key => records.delete(key)};
    const sameFirstChunk = new Uint8Array(DRIVE_CHUNK_BYTES);
    const file = tail => new File([sameFirstChunk, tail], 'large.mp4', {lastModified: 99});
    const first = chunkTransport([{body: {message: 'part', complete: false, next_index: 1}}, {event: 'error'}]);
    await assert.rejects(uploadDriveFile({...first.options, owner: 3, storage, file: file('a')}), error => error.stopBatch);
    const originalUrl = first.requests[0].url;

    const other = chunkTransport([{event: 'error'}]);
    await assert.rejects(uploadDriveFile({...other.options, owner: 3, storage, file: file('b'), newToken: () => 'different-token'}));
    assert.notEqual(other.requests[0].url, originalUrl);
    assert.equal(pendingDriveUploads(3, first.options.url, storage).length, 2);
    assert.equal(pendingDriveUploads(4, first.options.url, storage).length, 0);

    const reloaded = chunkTransport([
        {body: {message: 'part', complete: false, next_index: 1}},
        {status: 201, body: {message: 'saved', complete: true, next_index: 2}},
    ]);
    await uploadDriveFile({...reloaded.options, owner: 3, storage, file: file('a'), newToken: () => 'unexpected-token'});
    assert.ok(reloaded.requests.every(request => request.url === originalUrl));
    assert.deepEqual(pendingDriveUploads(3, first.options.url, storage).map(item => item.token), ['different-token']);
    await cancelDriveUpload({owner: 3, url: first.options.url, storage, token: 'different-token', csrf: 'csrf',
        request: async (url, options) => {
            assert.equal(url, other.requests[0].url);
            assert.equal(options.method, 'DELETE');
            return {status: 204};
        }});
    assert.deepEqual(pendingDriveUploads(3, first.options.url, storage), []);
});
