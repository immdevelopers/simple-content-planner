export class DriveUploadError extends Error {
    constructor(message, stopBatch = false) { super(message); this.stopBatch = stopBatch; }
}

export const DRIVE_CHUNK_BYTES = 4 * 1024 * 1024;
const uploadTokens = new WeakMap();

export function uploadDriveFile(options) {
    return options.file.size > DRIVE_CHUNK_BYTES ? uploadDriveChunks(options) : uploadDriveRequest(options);
}

async function uploadDriveChunks(options) {
    const {file, url, fields, onProgress, newToken = () => crypto.randomUUID()} = options;
    let tokens = uploadTokens.get(file);
    if (!tokens) { tokens = new Map(); uploadTokens.set(file, tokens); }
    const key = `${url}|${fields.find(([name]) => name === 'kind')?.[1] || ''}`;
    if (!tokens.has(key)) tokens.set(key, newToken());
    const count = Math.ceil(file.size / DRIVE_CHUNK_BYTES);
    let index = 0;
    while (index < count) {
        const offset = index * DRIVE_CHUNK_BYTES;
        const part = file.slice(offset, Math.min(file.size, offset + DRIVE_CHUNK_BYTES));
        const result = await uploadDriveRequest({...options, timeoutMs: options.timeoutMs ?? 120000, url: `${url}/chunks/${tokens.get(key)}`,
            fields: [...fields, ['name', file.name], ['size', String(file.size)], ['count', String(count)], ['index', String(index)]],
            file: part, fileField: 'chunk', fileName: file.name, chunkIndex: index, chunkCount: count,
            onProgress: fraction => onProgress?.((offset + part.size * fraction) / file.size)});
        if (result.complete) { tokens.delete(key); onProgress?.(1); return; }
        index = result.next_index;
        onProgress?.(Math.min(1, index * DRIVE_CHUNK_BYTES / file.size));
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
            reject(new DriveUploadError(message, auth || invalidSuccess));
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
