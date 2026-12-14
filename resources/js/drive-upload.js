import { timedAbort } from './request-timeout.js';

export class DriveUploadError extends Error {
    constructor(message, stopBatch = false, status = null) { super(message); this.stopBatch = stopBatch; this.status = status; }
}

export const DRIVE_CHUNK_BYTES = 4 * 1024 * 1024;
const uploadTokens = new WeakMap();
const uploadLifetime = 24 * 60 * 60 * 1000;

function browserStorage() {
    try { return globalThis.localStorage; } catch { return null; }
}

function pendingKey(owner, url) {
    return `imm-drive-uploads:v1:${owner}:${url}`;
}

export function pendingDriveUploads(owner, url, storage = browserStorage()) {
    if (!owner || !storage) return [];
    try {
        const entries = JSON.parse(storage.getItem(pendingKey(owner, url)));
        if (!Array.isArray(entries)) return [];
        return entries.filter(entry => entry && typeof entry.token === 'string' && typeof entry.name === 'string'
            && Number.isFinite(entry.updatedAt) && entry.updatedAt > Date.now() - uploadLifetime);
    } catch {
        return [];
    }
}

function updatePendingUpload(owner, url, storage, token, entry = null) {
    if (!owner || !storage) return;
    try {
        const entries = pendingDriveUploads(owner, url, storage).filter(item => item.token !== token);
        if (entry) entries.push({...entry, token, updatedAt: Date.now()});
        if (entries.length) storage.setItem(pendingKey(owner, url), JSON.stringify(entries));
        else storage.removeItem(pendingKey(owner, url));
    } catch { /* Current-tab retry still works when storage is unavailable. */ }
}

async function fileFingerprint(file, count) {
    const subtle = globalThis.crypto?.subtle;
    if (!subtle) return null;
    // Hash ordered, fixed-size chunks so identity covers every byte without loading a video into memory.
    const hashes = new Uint8Array(count * 32);
    for (let index = 0; index < count; index++) {
        const offset = index * DRIVE_CHUNK_BYTES;
        const part = await file.slice(offset, offset + DRIVE_CHUNK_BYTES).arrayBuffer();
        hashes.set(new Uint8Array(await subtle.digest('SHA-256', part)), index * 32);
    }
    const digest = new Uint8Array(await subtle.digest('SHA-256', hashes));
    return Array.from(digest, byte => byte.toString(16).padStart(2, '0')).join('');
}

export async function cancelDriveUpload({owner, url, token, csrf, storage = browserStorage(), request = globalThis.fetch}) {
    const timeout = timedAbort(10000);
    try {
        const response = await request(`${url}/chunks/${encodeURIComponent(token)}`, {
            method: 'DELETE', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf},
            signal: timeout.controller.signal,
        });
        if (response.status !== 204) throw new DriveUploadError('Upload belum dapat dibatalkan. Periksa koneksi dan akses akun.');
        updatePendingUpload(owner, url, storage, token);
    } finally {
        timeout.clear();
    }
}

export async function uploadDriveFile(options) {
    const {file, fields, url, owner, newToken = () => crypto.randomUUID()} = options;
    if (file.size > DRIVE_CHUNK_BYTES) return uploadDriveChunks(options);
    let tokens = uploadTokens.get(file);
    if (!tokens) { tokens = new Map(); uploadTokens.set(file, tokens); }
    const kind = fields.find(([name]) => name === 'kind')?.[1] || '';
    const key = `${owner ?? ''}|${url}|${kind}`;
    const token = tokens.get(key) ?? newToken();
    tokens.set(key, token);
    await uploadDriveRequest({...options, fields: [...fields, ['upload_token', token]]});
    tokens.delete(key);
}

async function uploadDriveChunks(options) {
    const {file, url, fields, onProgress, owner, storage = browserStorage(), newToken = () => crypto.randomUUID()} = options;
    let tokens = uploadTokens.get(file);
    if (!tokens) { tokens = new Map(); uploadTokens.set(file, tokens); }
    const kind = fields.find(([name]) => name === 'kind')?.[1] || '';
    const key = `${owner ?? ''}|${url}|${kind}`;
    const count = Math.ceil(file.size / DRIVE_CHUNK_BYTES);
    const fingerprint = owner && storage ? await fileFingerprint(file, count) : null;
    const identity = fingerprint ? {fingerprint, name: file.name, size: file.size, kind} : null;
    const saved = identity && pendingDriveUploads(owner, url, storage).find(item =>
        item.fingerprint === fingerprint && item.name === identity.name && item.size === identity.size && item.kind === kind);
    const token = saved?.token ?? tokens.get(key) ?? newToken();
    tokens.set(key, token);
    if (identity) updatePendingUpload(owner, url, storage, token, identity);
    let index = 0;
    try {
        while (index < count) {
            const offset = index * DRIVE_CHUNK_BYTES;
            const part = file.slice(offset, Math.min(file.size, offset + DRIVE_CHUNK_BYTES));
            const result = await uploadDriveRequest({...options, timeoutMs: options.timeoutMs ?? 120000, url: `${url}/chunks/${token}`,
                fields: [...fields, ['name', file.name], ['size', String(file.size)], ['count', String(count)], ['index', String(index)]],
                file: part, fileField: 'chunk', fileName: file.name, chunkIndex: index, chunkCount: count,
                onProgress: fraction => onProgress?.((offset + part.size * fraction) / file.size)});
            if (result.complete) {
                tokens.delete(key);
                updatePendingUpload(owner, url, storage, token);
                onProgress?.(1);
                return;
            }
            if (identity) updatePendingUpload(owner, url, storage, token, identity);
            index = result.next_index;
            onProgress?.(Math.min(1, index * DRIVE_CHUNK_BYTES / file.size));
        }
    } catch (error) {
        if (error.status === 410) {
            tokens.delete(key);
            updatePendingUpload(owner, url, storage, token);
        }
        throw error;
    }
    throw new DriveUploadError('File belum terkonfirmasi lengkap. Coba Upload kembali.', true);
}

// Require an explicit JSON acknowledgement; an HTML login page is never success.
function uploadDriveRequest({url, fields, file, onProgress, timeoutMs = 600000, createXHR = () => new XMLHttpRequest(), createData = () => new FormData(), fileField = 'files[]', fileName = file.name, chunkIndex = null, chunkCount = null}) {
    return new Promise((resolve, reject) => {
        const data = createData();
        for (const [name, value] of fields) data.append(name, value);
        data.append(fileField, file, fileName);
        const xhr = createXHR();
        xhr.open('POST', url);
        xhr.timeout = timeoutMs;
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = event => { if (event.lengthComputable && event.total > 0) onProgress?.(event.loaded / event.total); };
        xhr.onload = () => {
            let result;
            const json = /\bapplication\/(?:[\w.-]+\+)?json\b/i.test(xhr.getResponseHeader('Content-Type') || '');
            if (json) { try { result = JSON.parse(xhr.responseText); } catch { /* Invalid acknowledgements must be retried. */ } }
            if (result && typeof result.message === 'string') {
                if (chunkCount === null && xhr.status === 201) { resolve(); return; }
                if (chunkCount !== null && Number.isInteger(result.next_index) && result.next_index > chunkIndex && result.next_index <= chunkCount &&
                    ((xhr.status === 200 && result.complete === false && result.next_index < chunkCount) ||
                    (xhr.status === 201 && result.complete === true && result.next_index === chunkCount))) { resolve(result); return; }
            }
            const auth = [401, 403, 419].includes(xhr.status);
            const invalidSuccess = xhr.status >= 200 && xhr.status < 300;
            let message = auth ? 'Sesi berakhir atau akses berubah. Login kembali sebelum mengulang upload.'
                : invalidSuccess ? 'Respons server tidak valid atau sesi berakhir. File belum terkonfirmasi tersimpan.'
                : xhr.status === 413 ? 'File melewati batas server.' : 'Upload belum berhasil.';
            const detail = result && typeof result === 'object' ? Object.values(result.errors || {}).flat().find(value => typeof value === 'string') || result.message : null;
            if (typeof detail === 'string') message = detail;
            reject(new DriveUploadError(message, auth || invalidSuccess, xhr.status));
        };
        xhr.onerror = () => reject(new DriveUploadError('Koneksi terputus. Pilihan file tetap tersedia untuk dicoba kembali.', true));
        xhr.ontimeout = () => reject(new DriveUploadError('Upload melewati batas waktu. Periksa koneksi lalu coba kembali.', true));
        xhr.onabort = () => reject(new DriveUploadError('Upload dibatalkan. Pilihan file tetap tersedia.', true));
        xhr.send(data);
    });
}

// Stop on lost access/connectivity, retaining both failed and unattempted files.
export async function uploadDriveBatch(files, upload) {
    const failed = [];
    let stopped = false;
    for (const [index, file] of files.entries()) {
        if (stopped) { failed.push({file, message: 'Belum diunggah karena batch dihentikan. Coba kembali setelah masalah diatasi.'}); continue; }
        try { await upload(file, index); }
        catch (error) {
            failed.push({file, message: error.message || 'Upload belum berhasil.'});
            stopped = Boolean(error.stopBatch);
        }
    }
    return failed;
}
