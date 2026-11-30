export class DriveUploadError extends Error {
    constructor(message, stopBatch = false) { super(message); this.stopBatch = stopBatch; }
}

// Require the upload endpoint's JSON acknowledgement; an HTML login page is not success.
export function uploadDriveFile({url, fields, file, onProgress, timeoutMs = 600000, createXHR = () => new XMLHttpRequest(), createData = () => new FormData()}) {
    return new Promise((resolve, reject) => {
        const data = createData();
        for (const [name, value] of fields) data.append(name, value);
        data.append('files[]', file, file.name);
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
            if (xhr.status === 201 && result && typeof result.message === 'string') { resolve(); return; }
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
