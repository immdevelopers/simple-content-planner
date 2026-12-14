import { copyPlainText } from './clipboard';
import { cancelDriveUpload, pendingDriveUploads, uploadDriveFile, uploadDriveBatch, DRIVE_CHUNK_BYTES } from './drive-upload';

const drivePickerStates = new WeakMap();
const uploadRetries = new WeakMap();
const drivePlatformLabels = { instagram: 'Instagram', tiktok: 'TikTok', youtube: 'YouTube', facebook: 'Facebook' };

function drivePickerState(form) {
    if (!drivePickerStates.has(form)) drivePickerStates.set(form, { data: JSON.parse(form.dataset.initialPicker), controller: null, loading: false });
    return drivePickerStates.get(form);
}

function showDrivePlanner(form) {
    const state = drivePickerState(form);
    const plan = state.data.plans.find((item) => String(item.id) === form.elements.content_plan_id.value);
    const summary = form.querySelector('[data-drive-planner-summary]');
    summary.hidden = !plan;
    form.querySelector('button[type=submit]').disabled = state.loading || !plan;
    if (!plan) return;
    summary.querySelector('[data-drive-planner-title]').textContent = plan.title;
    summary.querySelector('[data-drive-planner-schedule]').textContent = `${plan.schedule}${plan.posting_time ? ' WIB' : ''}`;
    summary.querySelector('[data-drive-planner-meta]').textContent = `${plan.type_label} · ${plan.platforms.map((key) => drivePlatformLabels[key] || key).join(' / ') || 'Platform belum diatur'}`;
}

function populateDrivePicker(form, data, planId = '', folderId = '') {
    drivePickerState(form).data = data;
    const months = form.elements.planner_month;
    months.replaceChildren(...data.months.map((month) => new Option(month.label, month.value)));
    if (!data.months.length) months.add(new Option('Belum ada planner', ''));
    months.value = data.month;
    months.disabled = !data.months.length;
    const plans = form.elements.content_plan_id;
    plans.replaceChildren(new Option(data.plans.length ? 'Pilih konten…' : 'Tidak ada konten di bulan ini', ''), ...data.plans.map((plan) => new Option(`${plan.posting_date.slice(8, 10)} · ${plan.title}`, plan.id)));
    plans.disabled = !data.plans.length;
    plans.value = String(planId || '');
    const folders = form.elements.folder_id;
    folders.replaceChildren(new Option(`${data.brand.name} / Folder utama`, ''), ...data.folders.map((folder) => new Option(folder.label, folder.id)));
    folders.value = String(folderId || '');
    form.querySelector('[data-drive-picker-message]').textContent = data.plans.length ? 'Judul, format, jadwal, dan platform otomatis mengikuti planner.' : 'Belum ada konten planner pada pilihan ini. Pilih bulan atau brand lain.';
    showDrivePlanner(form);
    if (planId && !data.plans.some((plan) => String(plan.id) === String(planId))) {
        form.querySelector('[data-drive-plan-choice]').open = true;
        form.querySelector('[data-drive-picker-message]').textContent = 'Konten sebelumnya tidak tersedia. Pilih konten planner untuk menautkan kembali paket ini; file dan caption tetap tersimpan.';
    }
}

async function loadDrivePicker(form, { month = '', planId = '', folderId = '' } = {}) {
    const state = drivePickerState(form);
    state.controller?.abort();
    const controller = new AbortController();
    state.controller = controller;
    state.loading = true;
    form.querySelector('[data-drive-planner-summary]').hidden = true;
    form.elements.planner_month.disabled = true;
    form.elements.content_plan_id.disabled = true;
    form.querySelector('button[type=submit]').disabled = true;
    const selectedBrand = form.elements.brand_id.selectedOptions[0];
    const message = form.querySelector('[data-drive-picker-message]');
    form.querySelector('[data-drive-picker-retry]')?.remove();
    if (!selectedBrand?.value) {
        state.loading = false;
        state.data = { plans: [] };
        form.elements.planner_month.replaceChildren(new Option('Pilih brand terlebih dahulu', ''));
        form.elements.content_plan_id.replaceChildren(new Option('Pilih brand dan bulan terlebih dahulu', ''));
        form.elements.folder_id.replaceChildren(new Option('Folder utama brand', ''));
        message.textContent = 'Mulai dengan memilih brand, lalu bulan dan konten planner.';
        return;
    }
    if (form.elements._method.value === 'POST') form.action = selectedBrand.dataset.storeUrl;
    message.textContent = 'Memuat konten dari planner…';
    try {
        const url = new URL(selectedBrand.dataset.pickerUrl);
        if (month) url.searchParams.set('month', month);
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal });
        if (!response.ok) throw new Error('planner');
        const data = await response.json();
        if (state.controller !== controller) return;
        state.loading = false;
        populateDrivePicker(form, data, planId, folderId);
    } catch (error) {
        if (error.name === 'AbortError' || state.controller !== controller) return;
        state.loading = false;
        state.data = { plans: [] };
        form.elements.content_plan_id.replaceChildren(new Option('Data planner belum dimuat', ''));
        form.querySelector('[data-drive-plan-choice]').open = true;
        message.textContent = 'Data planner belum dapat dimuat. Coba kembali; caption tetap tersimpan di form.';
        const retry = document.createElement('button');
        retry.type = 'button'; retry.className = 'btn drive-picker-retry'; retry.textContent = 'Coba lagi'; retry.dataset.drivePickerRetry = '';
        retry.addEventListener('click', () => loadDrivePicker(form, { month, planId, folderId }));
        message.after(retry);
    }
}

// Populate forms before the shared modal handler opens and focuses them.
document.addEventListener('click', (event) => {
    const packageButton = event.target.closest('[data-drive-new-package], [data-drive-package]');
    if (packageButton) {
        const form = document.querySelector('[data-drive-package-form]');
        if (!form) return;
        const data = packageButton.dataset.drivePackage ? JSON.parse(packageButton.dataset.drivePackage) : null;
        const captionOnly = packageButton.hasAttribute('data-drive-caption-edit') && Boolean(data?.content_plan_id);
        form.reset();
        form.classList.toggle('is-caption-edit', captionOnly);
        form.querySelector('[data-drive-plan-choice]').open = !captionOnly;
        form.querySelector('[data-drive-choice-title]').textContent = captionOnly ? `Konten: ${data.title}` : 'Pilih konten dari planner';
        form.action = data?.url || form.dataset.createUrl;
        form.elements._method.value = data ? 'PUT' : 'POST';
        form.elements.drive_entity_id.value = data?.id || '';
        form.elements.caption.value = data?.caption || '';
        const brandId = String(data?.brand_id || form.dataset.defaultBrand);
        [...form.elements.brand_id.options].forEach((option) => { option.disabled = Boolean(data) && option.value !== brandId; });
        form.elements.brand_id.value = brandId;
        loadDrivePicker(form, { month: data?.planner_month || '', planId: data?.content_plan_id || '', folderId: data?.folder_id ?? form.dataset.defaultFolder });
        document.getElementById('drive-package-modal-title').textContent = captionOnly ? 'Edit caption' : (data ? 'Edit paket konten' : 'Siapkan konten');
        form.querySelector('.modal-caption').textContent = captionOnly ? 'Perbarui caption final, hashtag, dan mention untuk konten ini.' : 'Pilih dari planner. Judul, format, dan jadwal terisi otomatis.';
        form.querySelector('[data-drive-form-note]').textContent = data ? 'Perubahan disimpan pada paket ini. File yang sudah diunggah tetap tersimpan.' : 'Berikutnya: unggah file final. Konten tersimpan sebagai Draft sampai ditandai siap publish.';
        form.querySelector('[data-drive-package-submit]').textContent = data ? 'Simpan perubahan' : 'Lanjut ke file';
        form.querySelector('.drive-notice')?.remove();
    }
    const folderButton = event.target.closest('[data-drive-new-folder], [data-drive-folder]');
    if (folderButton) {
        const form = document.querySelector('[data-drive-folder-form]');
        if (!form) return;
        const data = folderButton.dataset.driveFolder ? JSON.parse(folderButton.dataset.driveFolder) : null;
        form.reset();
        form.action = data?.url || form.dataset.createUrl;
        form.elements._method.value = data ? 'PUT' : 'POST';
        form.elements.drive_entity_id.value = data?.id || '';
        form.elements.parent_id.disabled = Boolean(data);
        form.elements.name.value = data?.name || '';
        document.getElementById('drive-folder-modal-title').textContent = data ? 'Ubah nama folder' : 'Folder baru';
        form.querySelector('.drive-notice')?.remove();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-drive-inline-gallery]').forEach((gallery) => {
        const buttons = [...gallery.querySelectorAll('[data-drive-inline-preview]')];
        const stage = gallery.querySelector('[data-drive-inline-stage]');
        let current = 0;
        function showFile(index) {
            const button = buttons[index];
            if (!button) return;
            current = index;
            const file = button.dataset;
            stage.querySelectorAll('video,audio').forEach((media) => media.pause());
            stage.replaceChildren();
            const type = file.previewType;
            if (['image', 'video', 'audio', 'pdf', 'text'].includes(type)) {
                const framed = ['pdf', 'text'].includes(type);
                const media = document.createElement(type === 'image' ? 'img' : framed ? 'iframe' : type);
                media.src = file.previewUrl;
                if (type === 'image') media.alt = file.previewName;
                if (framed) { media.title = file.previewName; media.setAttribute('sandbox', ''); }
                if (['video', 'audio'].includes(type)) { media.controls = true; media.preload = 'metadata'; }
                if (type === 'video') { media.playsInline = true; if (file.previewPoster) media.poster = file.previewPoster; }
                stage.append(media);
            } else {
                const empty = document.createElement('p');
                empty.className = 'drive-inline-empty';
                empty.textContent = 'Preview belum tersedia untuk file ini. Gunakan unduhan untuk membuka file asli.';
                stage.append(empty);
            }
            buttons.forEach((item, i) => item.setAttribute('aria-pressed', String(i === current)));
            gallery.querySelector('[data-drive-inline-name]').textContent = file.previewName;
            gallery.querySelector('[data-drive-inline-counter]').textContent = `${current + 1} / ${buttons.length} file`;
            const notes = gallery.querySelector('[data-drive-inline-notes]');
            notes.textContent = file.previewNotes || ''; notes.hidden = !file.previewNotes;
            const download = gallery.querySelector('[data-drive-inline-download]');
            if (download) download.href = file.downloadUrl;
            const previous = gallery.querySelector('[data-drive-inline-prev]');
            const next = gallery.querySelector('[data-drive-inline-next]');
            if (previous) previous.disabled = current === 0;
            if (next) next.disabled = current === buttons.length - 1;
        }
        buttons.forEach((button, index) => button.addEventListener('click', () => showFile(index)));
        gallery.querySelector('[data-drive-inline-prev]')?.addEventListener('click', () => showFile(current - 1));
        gallery.querySelector('[data-drive-inline-next]')?.addEventListener('click', () => showFile(current + 1));
    });
    document.querySelectorAll('[data-drive-guide]').forEach((guide) => { guide.open = window.matchMedia('(min-width: 761px)').matches; });
    document.querySelectorAll('[data-drive-package-form]').forEach((form) => {
        showDrivePlanner(form);
        form.elements.brand_id.addEventListener('change', () => loadDrivePicker(form));
        form.elements.planner_month.addEventListener('change', () => loadDrivePicker(form, { month: form.elements.planner_month.value, folderId: form.elements.folder_id.value }));
        form.elements.content_plan_id.addEventListener('change', () => showDrivePlanner(form));
    });
    const dialog = document.querySelector('[data-drive-preview-dialog]');
    let previewFiles = [];
    let previewIndex = 0;
    const body = dialog?.querySelector('[data-drive-preview-body]');
    function renderPreview() {
        const file = previewFiles[previewIndex];
        body.replaceChildren();
        dialog.querySelector('#drive-preview-title').textContent = file.previewName;
        const type = file.previewType;
        const media = document.createElement(type === 'image' ? 'img' : ['video', 'audio'].includes(type) ? type : 'iframe');
        media.src = file.previewUrl;
        if (type === 'image') media.alt = file.previewName;
        if (['video', 'audio'].includes(type)) { media.controls = true; media.preload = 'metadata'; }
        if (media.tagName === 'IFRAME') { media.title = file.previewName; media.setAttribute('sandbox', ''); }
        body.append(media);
        dialog.querySelector('[data-drive-preview-counter]').textContent = `${previewIndex + 1} / ${previewFiles.length}`;
        dialog.querySelector('[data-drive-preview-prev]').disabled = previewIndex === 0;
        dialog.querySelector('[data-drive-preview-next]').disabled = previewIndex === previewFiles.length - 1;
    }
    function stepPreview(delta) {
        previewIndex = Math.min(previewFiles.length - 1, Math.max(0, previewIndex + delta));
        renderPreview();
    }
    document.addEventListener('click', async (event) => {
        const opener = event.target.closest('[data-drive-preview]');
        if (opener && dialog) {
            const unique = new Map();
            document.querySelectorAll('[data-drive-preview]').forEach((button) => unique.set(button.dataset.fileId, { ...button.dataset }));
            previewFiles = [...unique.values()];
            previewIndex = previewFiles.findIndex((file) => file.fileId === opener.dataset.fileId);
            renderPreview();
            dialog.showModal();
        }
        const copyButton = event.target.closest('[data-drive-copy]');
        if (copyButton) {
            const field = document.getElementById(copyButton.dataset.driveCopy);
            const status = copyButton.closest('.drive-caption').querySelector('[data-drive-copy-status]');
            if (!field.value) { status.textContent = 'Caption belum diisi Cam-Edit.'; return; }
            const copied = await copyPlainText(field.value, field);
            status.textContent = copied ? 'Caption berhasil disalin.' : 'Teks dipilih. Tekan Ctrl+C atau salin dari menu perangkat.';
        }
    });
    dialog?.querySelector('[data-drive-preview-close]').addEventListener('click', () => dialog.close());
    dialog?.querySelector('[data-drive-preview-prev]').addEventListener('click', () => stepPreview(-1));
    dialog?.querySelector('[data-drive-preview-next]').addEventListener('click', () => stepPreview(1));
    dialog?.addEventListener('keydown', (event) => {
        if (event.target.matches('video,audio,iframe')) return;
        if (event.key === 'ArrowLeft') { event.preventDefault(); stepPreview(-1); }
        if (event.key === 'ArrowRight') { event.preventDefault(); stepPreview(1); }
    });
    dialog?.addEventListener('close', () => { body.replaceChildren(); });
    dialog?.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });

    const captionForm = document.querySelector('[data-drive-caption-form]');
    const caption = captionForm?.elements.caption;
    const captionKey = captionForm ? 'imm-drive-caption:' + captionForm.dataset.driveCaptionForm : null;
    const handoff = document.querySelector('form[action$="/handoff"]');
    const handoffButton = handoff?.querySelector('button[type=submit]');
    const handoffBlocked = handoffButton?.disabled;
    let materialChanged = false;
    const uploading = () => Boolean(document.querySelector('[data-drive-upload][aria-busy=true]'));
    const normalizeCaption = (value) => value.replace(/\r\n?/g, '\n');
    const savedCaption = captionForm ? normalizeCaption(captionForm.dataset.savedCaption) : '';
    const captionDirty = () => Boolean(caption && normalizeCaption(caption.value) !== savedCaption);
    const preserveCaption = () => {
        if (!captionKey) return;
        try {
            if (captionDirty()) sessionStorage.setItem(captionKey, caption.value);
            else sessionStorage.removeItem(captionKey);
        } catch { /* Caption editing still works without browser storage. */ }
    };
    const updateCaptionState = () => {
        const dirty = captionDirty();
        const reminder = document.querySelector('[data-drive-caption-reminder]');
        const unsaved = captionForm?.querySelector('[data-drive-caption-unsaved]');
        if (reminder) reminder.hidden = !dirty;
        if (unsaved) unsaved.hidden = !dirty;
        if (handoffButton) handoffButton.disabled = handoffBlocked || dirty || uploading() || materialChanged;
    };
    handoff?.addEventListener('submit', (event) => {
        if (captionDirty() || uploading() || handoffBlocked || materialChanged) {
            event.preventDefault();
            updateCaptionState();
        }
    });
    if (caption && captionKey) {
        try {
            const draft = sessionStorage.getItem(captionKey);
            if (draft !== null && !captionForm.hasAttribute('data-returned-caption')) caption.value = draft;
        } catch { /* Forms still work when browser storage is unavailable. */ }
        caption.addEventListener('input', () => { preserveCaption(); updateCaptionState(); });
        preserveCaption();
        updateCaptionState();
    }

    document.querySelectorAll('[data-drive-jump]').forEach((link) => {
        link.addEventListener('click', () => {
            const target = document.getElementById(link.hash.slice(1));
            if (target?.tagName === 'DETAILS') target.open = true;
        });
    });

    const pending = document.querySelector('[data-drive-pending]');
    const pendingForm = pending?.closest('.drive-upload-area').querySelector('[data-drive-upload]');
    const uploadOwner = pending?.dataset.drivePending;
    let cancelling = false;
    function renderPendingUploads() {
        if (!pendingForm) return;
        const entries = pendingDriveUploads(uploadOwner, pendingForm.action);
        const pendingStatus = pending.querySelector('[data-drive-pending-status]');
        pending.hidden = !entries.length && !pendingStatus.textContent;
        const names = {asset: 'Konten utama / slide', attachment: 'File pendukung', thumbnail: 'Thumbnail'};
        pending.querySelector('[data-drive-pending-list]').replaceChildren(...entries.map(entry => {
            const row = document.createElement('li');
            const caption = document.createElement('span');
            caption.textContent = `${entry.name} · ${names[entry.kind] ?? 'File'}`;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn';
            button.textContent = 'Batalkan upload';
            button.setAttribute('aria-label', `Batalkan upload ${entry.name}`);
            button.disabled = cancelling || Boolean(document.querySelector('[data-drive-upload][aria-busy=true]'));
            button.addEventListener('click', async () => {
                if (cancelling) return;
                cancelling = true;
                pendingStatus.textContent = '';
                renderPendingUploads();
                try {
                    await cancelDriveUpload({
                        owner: uploadOwner, url: pendingForm.action, token: entry.token, csrf: pendingForm.elements._token.value,
                    });
                } catch (error) { pendingStatus.textContent = error.message || 'Upload belum dapat dibatalkan.'; }
                finally { cancelling = false; renderPendingUploads(); }
            });
            row.append(caption, button);
            return row;
        }));
    }
    renderPendingUploads();
    window.addEventListener('storage', renderPendingUploads);

    document.querySelectorAll('[data-drive-upload]').forEach((form) => {
        const input = form.querySelector('input[type=file]');
        const picked = form.querySelector('[data-drive-picked]');
        input.addEventListener('change', () => {
            uploadRetries.delete(form);
            if (!picked) return;
            const files = [...input.files];
            picked.textContent = files.length
                ? files.length + ' file dipilih · ' + files.slice(0, 2).map(file => file.name).join(', ') + (files.length > 2 ? ' +' + (files.length - 2) : '')
                : 'Belum ada file dipilih.';
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (cancelling || document.querySelector('[data-drive-upload][aria-busy=true]')) return;
            const files = uploadRetries.get(form) || [...input.files];
            if (!files.length) return;
            const progressArea = form.querySelector('.drive-upload-progress');
            const progress = progressArea.querySelector('progress');
            const status = progressArea.querySelector('[role=status]');
            progressArea.hidden = false;
            const total = files.reduce((sum, file) => sum + file.size, 0);
            if (files.length > 50 || files.some((file) => file.size > 512 * 1024 * 1024)) {
                status.textContent = 'Pilih maksimal 50 file, dengan ukuran maksimal 512 MB per file.'; return;
            }
            let sent = 0;
            // Freeze request metadata before disabling controls: group/CSRF cannot drift mid-batch.
            const fields = [...new FormData(form)].filter(([name]) => name !== 'files[]');
            const locked = [...new Set([
                ...document.querySelectorAll('[data-drive-upload] button[type=submit],.drive-page form button[type=submit],.drive-page [data-drive-package]'),
                ...form.querySelectorAll('input[type=file],select,[data-select-trigger]'),
            ])].map(control => ({control, disabled: control.disabled}));
            form.setAttribute('aria-busy', 'true');
            locked.forEach(({control}) => { control.disabled = true; });
            renderPendingUploads();
            let failed;
            try {
                failed = await uploadDriveBatch(files, async (file, index) => {
                    const progressLabel = `Mengunggah ${index + 1}/${files.length}: ${file.name}`;
                    status.textContent = file.size > DRIVE_CHUNK_BYTES ? `Memeriksa file: ${file.name}` : progressLabel;
                    try {
                        await uploadDriveFile({url: form.action, fields, file, owner: uploadOwner,
                            onProgress: fraction => {
                                if (status.textContent !== progressLabel) status.textContent = progressLabel;
                                progress.value = Math.min(99, ((sent + file.size * fraction) / Math.max(1, total)) * 100);
                            }});
                        materialChanged = true;
                    } finally { sent += file.size; }
                });
            } finally {
                form.removeAttribute('aria-busy');
                locked.forEach(({control, disabled}) => { control.disabled = disabled; });
                updateCaptionState();
                renderPendingUploads();
            }
            if (!failed.length) { uploadRetries.delete(form); progress.value = 100; status.textContent = 'Semua file tersimpan. Memuat paket…'; preserveCaption(); window.location.reload(); return; }
            uploadRetries.set(form, failed.map(({file}) => file));
            progress.value = (total - failed.reduce((bytes, {file}) => bytes + file.size, 0)) / Math.max(1, total) * 100;
            try {
                const remaining = new DataTransfer();
                failed.forEach(({ file }) => remaining.items.add(file));
                input.files = remaining.files;
            } catch { /* The retry list also works in browsers that cannot replace a FileList. */ }
            status.textContent = `${files.length - failed.length} file tersimpan. ${failed.length} gagal: ${failed.map(({ file, message }) => `${file.name} — ${message}`).join('; ')}. Tombol Upload akan mencoba file yang gagal saja.`;
            let reload = progressArea.querySelector('button');
            if (!reload) { reload = document.createElement('button'); reload.type = 'button'; reload.className = 'btn'; reload.textContent = 'Lihat file tersimpan'; reload.addEventListener('click', () => { preserveCaption(); window.location.reload(); }); progressArea.append(reload); }
        });
    });
    window.addEventListener('beforeunload', (event) => { if (document.querySelector('[data-drive-upload][aria-busy=true]')) { event.preventDefault(); event.returnValue = ''; } });
});
