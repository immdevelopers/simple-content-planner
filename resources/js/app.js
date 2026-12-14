import './dashboard-tabs';
import './studio-scroll';
import './team';
import './auth';
import './themed-select';
import './dashboard-calendar';
import './calendar-content-dialog';
import './drive';
import { copyPlainText } from './clipboard';
import { plannerPlatforms } from './planner-fields';

const themeKey = 'imm-theme';
const toastTimers = new WeakMap();
const selectedContentFiles = new WeakMap();
const contentPreviewUrls = new WeakMap();
const modalOpeners = new WeakMap();

function dismissToast(toast) {
    if (!toast || toast.classList.contains('is-leaving')) return;

    const state = toastTimers.get(toast);
    if (state?.timer) window.clearTimeout(state.timer);
    toast.classList.add('is-leaving');
    window.setTimeout(() => {
        const stack = toast.parentElement;
        toast.remove();
        if (stack?.matches('.flash-stack') && !stack.children.length) stack.remove();
    }, 200);
}

function startToastTimer(toast, remaining = Number(toast.dataset.toastDuration) || 5000) {
    const state = {
        remaining,
        startedAt: Date.now(),
        timer: window.setTimeout(() => dismissToast(toast), remaining),
    };
    toastTimers.set(toast, state);
}

function pauseToast(toast) {
    const state = toastTimers.get(toast);
    if (!state?.timer || toast.classList.contains('is-leaving')) return;

    window.clearTimeout(state.timer);
    state.remaining = Math.max(0, state.remaining - (Date.now() - state.startedAt));
    state.timer = null;
    toast.classList.add('is-paused');
}

function resumeToast(toast) {
    const state = toastTimers.get(toast);
    if (!state || state.timer || toast.classList.contains('is-leaving')) return;
    if (toast.matches(':hover') || toast.contains(document.activeElement)) return;

    toast.classList.remove('is-paused');
    startToastTimer(toast, state.remaining);
}

function setupToast(toast) {
    startToastTimer(toast);
    toast.addEventListener('mouseenter', () => pauseToast(toast));
    toast.addEventListener('mouseleave', () => resumeToast(toast));
    toast.addEventListener('focusin', () => pauseToast(toast));
    toast.addEventListener('focusout', (event) => {
        if (!toast.contains(event.relatedTarget)) resumeToast(toast);
    });
}

function applyTheme(theme) {
    const selected = theme === 'light' ? 'light' : 'dark';
    document.documentElement.dataset.theme = selected;
    localStorage.setItem(themeKey, selected);
    document.querySelectorAll('button[data-theme]').forEach((button) => {
        button.classList.toggle('active', button.dataset.theme === selected);
        button.setAttribute('aria-pressed', String(button.dataset.theme === selected));
    });
}

function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modalOpeners.set(modal, document.activeElement);
    modal.classList.add('open');
    modal.classList.remove('is-attention');
    document.body.classList.add('form-modal-open');
    modal.querySelectorAll('[data-editor-command][aria-pressed]').forEach((button) => { button.setAttribute('aria-pressed', 'false'); button.classList.remove('is-active'); });
    focusModalField(modal);
}

function closeModal(modal) {
    modal?.classList.remove('open');
    modal?.querySelectorAll('#account-form input[type=password]').forEach((input) => { input.value = ''; });
    if (!document.querySelector('[data-modal].open')) document.body.classList.remove('form-modal-open');
    modalOpeners.get(modal)?.focus({ preventScroll: true });
}

function modalFocusable(modal) {
    return [...modal.querySelectorAll('button, input:not([type=hidden]), select, textarea, a[href], [contenteditable=true], [tabindex]')]
        .filter((element) => !element.disabled && element.tabIndex >= 0 && element.getClientRects().length);
}

function focusModalField(modal) {
    const controls = modalFocusable(modal);
    const target = controls.find((element) => element.matches('[aria-invalid=true]'))
        || controls.find((element) => element.matches('input:not([type=file]),select,textarea,[contenteditable=true],[data-select-trigger]')) || controls[0];
    target?.focus({ preventScroll: true });
}

function syncEditorToolbar(editor) {
    editor.closest('.rich-editor')?.querySelectorAll('[data-editor-command][aria-pressed]').forEach((button) => {
        let active = false;
        try { active = document.queryCommandState(button.dataset.editorCommand); } catch { /* Keep unsupported commands neutral. */ }
        button.setAttribute('aria-pressed', String(active));
        button.classList.toggle('is-active', active);
    });
}

document.addEventListener('mousedown', (event) => {
    if (event.target.closest('[data-editor-command]')) event.preventDefault();
});
document.addEventListener('selectionchange', () => {
    const anchor = document.getSelection()?.anchorNode;
    const element = anchor?.nodeType === 1 ? anchor : anchor?.parentElement;
    const editor = element?.closest('[data-editor-for]');
    if (editor) syncEditorToolbar(editor);
});

document.addEventListener('keydown', (event) => {
    const filePicker = event.target.closest('label[for][role=button]');
    if (filePicker && ['Enter', ' '].includes(event.key)) {
        event.preventDefault();
        document.getElementById(filePicker.htmlFor)?.click();
        return;
    }
    const modal = document.querySelector('[data-modal].open');
    if (!modal) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        closeModal(modal);
    }
    if (event.key === 'Tab') {
        const controls = modalFocusable(modal);
        const target = event.shiftKey ? controls.at(-1) : controls[0];
        if (!modal.contains(document.activeElement) || document.activeElement === (event.shiftKey ? controls[0] : controls.at(-1))) {
            event.preventDefault();
            target?.focus();
        }
    }
});

function keepModalOpen(modal) {
    if (!modal) return;
    modal.classList.remove('is-attention');
    window.requestAnimationFrame(() => modal.classList.add('is-attention'));
    focusModalField(modal);
}

function resetAccountForm() {
    const form = document.getElementById('account-form');
    if (!form) return;
    form.reset();
    form.action = form.dataset.createUrl;
    form.dataset.draftContext = 'new-account';
    form.querySelector('[data-method-input]').value = 'POST';
    ['account_id', 'name', 'email', 'password', 'password_confirmation'].forEach((name) => { form.elements[name].value = ''; });
    form.elements.role.value = 'copywriter';
    form.querySelector('[name=is_active][type=checkbox]').checked = true;
    form.querySelectorAll('input[type=password]').forEach((input) => { input.required = true; });
    form.querySelector('[data-password-optional]').hidden = true;
    form.querySelector('[data-account-password-help]').textContent = 'Password awal minimal 10 karakter, berisi huruf dan angka.';
    form.querySelector('.account-form-errors')?.remove();
    document.getElementById('account-modal-title').textContent = 'Tambah akun';
}

function fillAccountForm(payload) {
    const form = document.getElementById('account-form');
    resetAccountForm();
    form.action = payload.update_url;
    form.dataset.draftContext = `account-${payload.id}`;
    form.querySelector('[data-method-input]').value = 'PUT';
    form.elements.account_id.value = payload.id;
    ['name', 'email', 'role'].forEach((name) => { form.elements[name].value = payload[name]; });
    form.querySelector('[name=is_active][type=checkbox]').checked = Boolean(payload.is_active);
    form.querySelectorAll('input[type=password]').forEach((input) => { input.required = false; });
    form.querySelector('[data-password-optional]').hidden = false;
    form.querySelector('[data-account-password-help]').textContent = 'Kosongkan kedua kolom untuk mempertahankan password. Password baru mengakhiri sesi login akun ini.';
    document.getElementById('account-modal-title').textContent = 'Edit akun';
}

function resetBrandForm() {
    const form = document.getElementById('brand-form');
    if (!form) return;
    form.reset();
    form.action = form.dataset.createUrl || form.action;
    form.querySelector('[data-method-input]').value = 'POST';
    form.querySelector('[name=name]').value = '';
    document.getElementById('brand-modal-title').textContent = 'Tambah brand';
    const preview = form.querySelector('[data-upload-preview]');
    preview.src = '';
    preview.closest('.upload').classList.remove('has-image');
    preview.closest('.upload').classList.remove('is-removing');
    form.querySelector('[data-remove-logo-input]').value = '0';
    const removeButton = form.querySelector('[data-remove-brand-logo]');
    removeButton.hidden = true;
    removeButton.classList.add('danger');
    removeButton.innerHTML = '<span class="icon"><svg><use href="#i-trash"/></svg></span>Hapus logo';
    form.querySelector('[data-brand-logo-help]').textContent = 'JPG, PNG, atau WebP. Maksimal 2 MB.';
    form.dataset.originalLogoUrl = '';
    form.dataset.draftContext = 'new-brand';
}

function fillBrandForm(payload) {
    const form = document.getElementById('brand-form');
    if (!form) return;
    form.action = payload.update_url;
    form.dataset.draftContext = `brand-${payload.id}`;
    form.querySelector('[data-method-input]').value = 'PUT';
    form.querySelector('[name=name]').value = payload.name;
    document.getElementById('brand-modal-title').textContent = 'Edit brand';
    const preview = form.querySelector('[data-upload-preview]');
    if (payload.logo_url) {
        form.dataset.originalLogoUrl = payload.logo_url;
        preview.src = payload.logo_url;
        preview.closest('.upload').classList.add('has-image');
        form.querySelector('[data-remove-brand-logo]').hidden = false;
        form.querySelector('[data-brand-logo-help]').textContent = 'Klik logo untuk memilih pengganti, atau hapus logo saat ini.';
    }
}

function resetContentForm() {
    const form = document.getElementById('content-form');
    if (!form) return;
    const createUrl = form.dataset.createUrl || form.action;
    form.reset();
    form.action = createUrl;
    form.querySelector('[data-method-input]').value = 'POST';
    if (form.elements.workflow_version) form.elements.workflow_version.value = '0';
    if (form.elements.content_plan_id) form.elements.content_plan_id.value = '';
    form.querySelector('[data-content-form-errors]')?.remove();
    ['headline', 'document_link', 'new_type'].forEach((name) => { form.elements[name].value = ''; });
    form.elements.posting_date.value = form.dataset.defaultDate;
    form.querySelectorAll('[data-editor-for]').forEach((editor) => { editor.innerHTML = ''; });
    setTimePickerValue(form, '18:30');
    form.querySelector('[data-content-type-select]').value = 'carousel';
    toggleNewContentType(form);
    form.querySelector('[name="platforms[instagram]"][type=checkbox]').checked = true;
    form.querySelector('[name="platforms[tiktok]"][type=checkbox]').checked = false;
    form.querySelector('[data-existing-images]').innerHTML = '';
    form.querySelector('[data-existing-media-section]').hidden = true;
    form.querySelector('[data-media-edit-help]').hidden = true;
    selectedContentFiles.set(form, []);
    renderSelectedContentFiles(form);
    updateMediaCount(form);
    form.dataset.draftContext = 'new-content';
    form.dataset.draftBaseline = contentDraftState(form);
}

function contentDraftState(form) {
    const values = [...new FormData(form)].filter(([, value]) => typeof value === 'string');
    const editors = [...form.querySelectorAll('[data-editor-for]')].map(editor => editor.innerHTML);
    const files = (selectedContentFiles.get(form) || []).map(fileIdentity);
    return JSON.stringify([values, editors, files]);
}

function canReplaceContentDraft(form) {
    if (!form) return true;
    if (!form.dataset.recoveredDraft && form.dataset.draftBaseline === contentDraftState(form)) return true;
    if (window.confirm('Perubahan brief ini belum tersimpan. Buang perubahan dan buka form lain? Pilih Batal untuk mempertahankan draf.')) return true;
    openModal('content-modal');
    return false;
}

function fillContentForm(payload) {
    const form = document.getElementById('content-form');
    if (!form) return;
    form.action = payload.update_url;
    form.dataset.draftContext = `content-${payload.id}`;
    form.querySelector('[data-method-input]').value = 'PUT';
    if (form.elements.workflow_version) form.elements.workflow_version.value = payload.workflow_version ?? 0;
    if (form.elements.content_plan_id) form.elements.content_plan_id.value = payload.id;
    ['posting_date', 'type', 'headline', 'document_link'].forEach((name) => {
        const field = form.querySelector(`[name="${name}"]`);
        if (field) field.value = payload[name] || '';
    });
    setTimePickerValue(form, payload.posting_time || '');
    toggleNewContentType(form);
    for (const [platform, enabled] of Object.entries(plannerPlatforms(payload.platforms))) {
        form.querySelector(`[name="platforms[${platform}]"][type=checkbox]`).checked = enabled;
    }
    form.querySelector('[data-editor-for=detail_html]').innerHTML = payload.detail_html || '';
    form.querySelector('[data-editor-for=note_html]').innerHTML = payload.note_html || '';
    form.querySelector('[data-existing-images]').innerHTML = (payload.images || []).map((image) => `
        <div class="existing-image" data-existing-image>
            <img src="${image.url}" alt="${escapeHtml(image.name)}">
            <span class="media-card-name" title="${escapeHtml(image.name)}">${escapeHtml(image.name)}</span>
            <input type="checkbox" name="retain_images[]" value="${image.id}" checked hidden>
            <button class="btn danger media-card-action" type="button" data-remove-existing-image>
                Hapus
            </button>
        </div>
    `).join('');
    form.querySelector('[data-existing-media-section]').hidden = !(payload.images || []).length;
    form.querySelector('[data-media-edit-help]').hidden = false;
    updateMediaCount(form);
    form.dataset.draftBaseline = contentDraftState(form);
}

function setTimePickerValue(form, value) {
    const timePicker = form?.querySelector('[data-time-picker]');
    const hiddenInput = form?.querySelector('[data-time-value]');
    if (!timePicker || !hiddenInput) return;

    const [hour = '', minute = ''] = String(value).split(':');
    timePicker.querySelector('[data-time-hour]').value = hour;
    timePicker.querySelector('[data-time-minute]').value = minute.slice(0, 2);
    hiddenInput.value = hour && minute ? `${hour}:${minute.slice(0, 2)}` : '';
}

function syncTimePicker(form) {
    const timePicker = form?.querySelector('[data-time-picker]');
    const hiddenInput = form?.querySelector('[data-time-value]');
    if (!timePicker || !hiddenInput) return;

    const hour = timePicker.querySelector('[data-time-hour]').value;
    const minuteSelect = timePicker.querySelector('[data-time-minute]');
    if (hour && !minuteSelect.value) minuteSelect.value = '00';
    const minute = minuteSelect.value;
    hiddenInput.value = hour && minute ? `${hour}:${minute}` : '';
}

function fileIdentity(file) {
    return `${file.name}:${file.size}:${file.lastModified}`;
}

function syncContentFileInput(form) {
    const input = form.querySelector('[data-multiple-preview]');
    const transfer = new DataTransfer();
    (selectedContentFiles.get(form) || []).forEach((file) => transfer.items.add(file));
    input.files = transfer.files;
}

function renderSelectedContentFiles(form) {
    (contentPreviewUrls.get(form) || []).forEach((url) => URL.revokeObjectURL(url));

    const files = selectedContentFiles.get(form) || [];
    const urls = files.map((file) => URL.createObjectURL(file));
    contentPreviewUrls.set(form, urls);
    form.querySelector('[data-image-preview-list]').innerHTML = files.map((file, index) => `
        <div class="image-thumb">
            <img src="${urls[index]}" alt="${escapeHtml(file.name)}">
            <span class="media-card-name" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</span>
            <button class="btn danger media-card-action" type="button" data-remove-new-image="${index}">
                Batalkan
            </button>
        </div>
    `).join('');
    form.querySelector('[data-new-media-section]').hidden = files.length === 0;
    updateMediaCount(form);
}

function updateMediaCount(form) {
    const retained = form.querySelectorAll('[name="retain_images[]"]:checked').length;
    const added = (selectedContentFiles.get(form) || []).length;
    const total = retained + added;
    const counter = form.querySelector('[data-media-count]');
    counter.textContent = `${total} / 12`;
    counter.classList.toggle('is-over', total > 12);
}

function toggleNewContentType(form) {
    const select = form?.querySelector('[data-content-type-select]');
    const field = form?.querySelector('[data-new-content-type]');
    if (!select || !field) return;

    const isNew = select.value === '__new';
    field.hidden = !isNew;
    field.querySelector('input').required = isNew;
    if (isNew) field.querySelector('input').focus();
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[character]));
}

document.addEventListener('DOMContentLoaded', () => {
    applyTheme(localStorage.getItem(themeKey) || 'dark');
    document.querySelectorAll('[data-toast]').forEach(setupToast);
    const brandForm = document.getElementById('brand-form');
    const contentForm = document.getElementById('content-form');
    if (brandForm) {
        brandForm.dataset.createUrl ||= brandForm.action;
        brandForm.dataset.draftContext ||= 'new-brand';
    }
    if (contentForm) {
        contentForm.dataset.createUrl ||= contentForm.action;
        contentForm.dataset.draftContext ||= 'new-content';
        updateMediaCount(contentForm);
    }
    if (contentForm) toggleNewContentType(contentForm);
    if (contentForm) syncTimePicker(contentForm);
    if (contentForm) contentForm.dataset.draftBaseline = contentDraftState(contentForm);
    const recoveringModal = document.querySelector('[data-modal].open');
    if (recoveringModal) openModal(recoveringModal.id);
    else {
        const requestedEdit = new URLSearchParams(location.search).get('edit_content');
        if (/^\d+$/.test(requestedEdit || '')) document.querySelector('[data-team-edit-id="'+requestedEdit+'"]')?.click();
    }
});

document.addEventListener('click', async (event) => {
    const toastClose = event.target.closest('[data-toast-close]');
    if (toastClose) dismissToast(toastClose.closest('[data-toast]'));

    const themeButton = event.target.closest('button[data-theme]');
    if (themeButton) applyTheme(themeButton.dataset.theme);

    const calendarDay = event.target.closest('[data-calendar-day]');
    if (calendarDay) {
        const calendar = calendarDay.closest('.calendar-board');
        const target = document.getElementById(calendarDay.dataset.calendarTarget);
        const willOpen = target?.hidden ?? false;

        calendar.querySelectorAll('[data-calendar-day]').forEach((button) => {
            button.classList.remove('is-selected');
            button.setAttribute('aria-expanded', 'false');
        });
        calendar.querySelectorAll('[data-calendar-panel]').forEach((panel) => {
            panel.hidden = true;
        });

        if (target && willOpen) {
            target.hidden = false;
            calendarDay.classList.add('is-selected');
            calendarDay.setAttribute('aria-expanded', 'true');
        }
    }

    const opener = event.target.closest('[data-open-modal]');
    if (opener) {
        if (opener.hasAttribute('data-new-account')) {
            const form = document.getElementById('account-form');
            if (form?.dataset.draftContext !== 'new-account') resetAccountForm();
        }
        if (opener.dataset.account) {
            const payload = JSON.parse(opener.dataset.account);
            const form = document.getElementById('account-form');
            if (form?.dataset.draftContext !== `account-${payload.id}`) fillAccountForm(payload);
        }
        if (opener.hasAttribute('data-new-brand')) {
            const form = document.getElementById('brand-form');
            if (form?.dataset.draftContext !== 'new-brand') resetBrandForm();
        }
        if (opener.dataset.brand) {
            const payload = JSON.parse(opener.dataset.brand);
            const form = document.getElementById('brand-form');
            if (form?.dataset.draftContext !== `brand-${payload.id}`) {
                resetBrandForm();
                fillBrandForm(payload);
            }
        }
        if (opener.hasAttribute('data-new-content')) {
            const form = document.getElementById('content-form');
            if (form?.dataset.draftContext !== 'new-content') {
                if (!canReplaceContentDraft(form)) return;
                delete form.dataset.recoveredDraft;
                resetContentForm();
            }
        }
        if (opener.dataset.content) {
            const payload = JSON.parse(opener.dataset.content);
            const form = document.getElementById('content-form');
            if (form?.dataset.draftContext !== `content-${payload.id}`) {
                if (!canReplaceContentDraft(form)) return;
                delete form.dataset.recoveredDraft;
                resetContentForm();
                fillContentForm(payload);
            }
        }
        openModal(opener.dataset.openModal);
    }

    const removeBrandLogo = event.target.closest('[data-remove-brand-logo]');
    if (removeBrandLogo) {
        const form = removeBrandLogo.closest('form');
        const preview = form.querySelector('[data-upload-preview]');
        const isRemoving = form.querySelector('[data-remove-logo-input]').value === '1';
        const willRemove = !isRemoving;
        const originalLogoUrl = form.dataset.originalLogoUrl || '';
        if (willRemove) {
            form.querySelector('[name="logo"]').value = '';
            preview.src = originalLogoUrl;
            preview.closest('.upload').classList.toggle('has-image', Boolean(originalLogoUrl));
        }
        if (!originalLogoUrl && willRemove) {
            form.querySelector('[data-remove-logo-input]').value = '0';
            removeBrandLogo.hidden = true;
            form.querySelector('[data-brand-logo-help]').textContent = 'JPG, PNG, atau WebP. Maksimal 2 MB.';
            return;
        }
        form.querySelector('[data-remove-logo-input]').value = isRemoving ? '0' : '1';
        removeBrandLogo.classList.toggle('danger', isRemoving);
        removeBrandLogo.innerHTML = isRemoving
            ? '<span class="icon"><svg><use href="#i-trash"/></svg></span>Hapus logo'
            : 'Batalkan hapus';
        preview.closest('.upload').classList.toggle('is-removing', willRemove);
        form.querySelector('[data-brand-logo-help]').textContent = isRemoving
            ? 'Klik logo untuk memilih pengganti, atau hapus logo saat ini.'
            : 'Logo akan dihapus setelah perubahan disimpan.';
    }

    const removeExistingImage = event.target.closest('[data-remove-existing-image]');
    if (removeExistingImage) {
        const card = removeExistingImage.closest('[data-existing-image]');
        const checkbox = card.querySelector('[name="retain_images[]"]');
        checkbox.checked = !checkbox.checked;
        card.classList.toggle('is-removed', !checkbox.checked);
        removeExistingImage.classList.toggle('danger', checkbox.checked);
        removeExistingImage.textContent = checkbox.checked ? 'Hapus' : 'Batalkan hapus';
        updateMediaCount(removeExistingImage.closest('form'));
    }

    const removeNewImage = event.target.closest('[data-remove-new-image]');
    if (removeNewImage) {
        const form = removeNewImage.closest('form');
        const files = selectedContentFiles.get(form) || [];
        files.splice(Number(removeNewImage.dataset.removeNewImage), 1);
        selectedContentFiles.set(form, files);
        syncContentFileInput(form);
        renderSelectedContentFiles(form);
    }

    const closer = event.target.closest('[data-close-modal]');
    if (closer) closeModal(closer.closest('[data-modal]'));
    if (event.target.matches('[data-modal]')) keepModalOpen(event.target);

    const editorTool = event.target.closest('[data-editor-command]');
    if (editorTool) {
        event.preventDefault();
        const editor = editorTool.closest('.rich-editor').querySelector('[contenteditable]');
        editor.focus();
        let argument = null;
        if (editorTool.dataset.editorCommand === 'createLink') {
            argument = window.prompt('Masukkan URL http/https:');
            if (!argument) return;
        }
        document.execCommand(editorTool.dataset.editorCommand, false, argument);
        syncEditorToolbar(editor);
    }

    const copyButton = event.target.closest('[data-copy]');
    if (copyButton) {
        const copied = await copyPlainText(copyButton.dataset.copy);
        copyButton.textContent = copied ? 'Tersalin' : 'Gagal menyalin';
        copyButton.setAttribute('aria-live', 'polite');
    }

    const shareButton = event.target.closest('[data-share-summary]');
    if (shareButton) {
        const text = shareButton.dataset.shareSummary.trim();
        if (navigator.share) {
            try {
                await navigator.share({ title: document.title, text });
                return;
            } catch (error) { if (error.name === 'AbortError') return; }
        }
        const copied = await copyPlainText(text);
        shareButton.textContent = copied ? 'Ringkasan tersalin' : 'Gagal menyalin ringkasan';
        shareButton.setAttribute('aria-live', 'polite');
    }
});

document.addEventListener('change', (event) => {
    if (event.target.matches('[data-time-hour], [data-time-minute]')) {
        syncTimePicker(event.target.closest('form'));
    }

    if (event.target.matches('[data-content-type-select]')) {
        toggleNewContentType(event.target.closest('form'));
    }

    if (event.target.matches('[data-preview-input]')) {
        const file = event.target.files?.[0];
        if (!file) return;
        const form = event.target.closest('form');
        const preview = form.querySelector('[data-upload-preview]');
        preview.src = URL.createObjectURL(file);
        preview.closest('.upload').classList.add('has-image');
        preview.closest('.upload').classList.remove('is-removing');
        form.querySelector('[data-remove-logo-input]').value = '0';
        form.querySelector('[data-remove-brand-logo]').hidden = false;
        form.querySelector('[data-remove-brand-logo]').innerHTML = '<span class="icon"><svg><use href="#i-trash"/></svg></span>Hapus logo';
        form.querySelector('[data-remove-brand-logo]').classList.add('danger');
        form.querySelector('[data-brand-logo-help]').textContent = 'Logo baru dipilih dan akan menggantikan logo lama saat disimpan.';
    }

    if (event.target.matches('[data-multiple-preview]')) {
        const form = event.target.closest('form');
        const current = selectedContentFiles.get(form) || [];
        const identities = new Set(current.map(fileIdentity));
        const additions = Array.from(event.target.files || []).filter((file) => !identities.has(fileIdentity(file)));
        selectedContentFiles.set(form, [...current, ...additions]);
        syncContentFileInput(form);
        renderSelectedContentFiles(form);
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented) return;
    if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
        return;
    }
    syncTimePicker(form);
    form.querySelectorAll('[data-editor-for]').forEach((editor) => {
        form.querySelector(`[name="${editor.dataset.editorFor}"]`).value = editor.innerHTML.trim();
    });
    if (form.method.toLowerCase() === 'post') {
        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');
        form.querySelectorAll('button[type=submit],button:not([type]),input[type=submit]').forEach((button) => {
            if (!button.disabled) { button.dataset.submissionLocked = 'true'; button.disabled = true; }
        });
    }
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting=true]').forEach((form) => {
        delete form.dataset.submitting;
        form.removeAttribute('aria-busy');
        form.querySelectorAll('[data-submission-locked]').forEach((button) => { button.disabled = false; delete button.dataset.submissionLocked; });
    });
});
