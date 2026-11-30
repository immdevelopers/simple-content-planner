import test from 'node:test';
import assert from 'node:assert/strict';
import {DriveUploadError, uploadDriveFile, uploadDriveBatch} from '../../resources/js/drive-upload.js';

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
    assert.deepEqual(entries, [['_token', 'test-only'], ['kind', 'asset'], ['files[]', file, file.name]]);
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
