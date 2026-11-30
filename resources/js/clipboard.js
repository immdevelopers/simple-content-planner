// Return success only after the browser actually copies the plain text.
export async function copyPlainText(value, field = null, environment = globalThis) {
    const text = String(value ?? '');
    if (!text) return false;
    try {
        if (environment.navigator?.clipboard?.writeText) {
            await environment.navigator.clipboard.writeText(text);
            return true;
        }
    } catch { /* Embedded browsers may deny the Clipboard API. */ }
    const doc = environment.document;
    if (!doc) return false;
    const previousFocus = doc.activeElement;
    const target = field || doc.createElement('textarea');
    if (!field) {
        target.value = text;
        target.readOnly = true;
        target.setAttribute('aria-hidden', 'true');
        Object.assign(target.style, { position: 'fixed', left: '-10000px', top: '0' });
        doc.body.append(target);
    }
    try {
        target.focus();
        target.select();
        return Boolean(doc.execCommand('copy'));
    } catch {
        return false;
    } finally {
        if (!field) {
            target.remove();
            previousFocus?.focus?.({ preventScroll: true });
        }
    }
}
