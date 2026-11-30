import test from 'node:test';
import assert from 'node:assert/strict';
import { copyPlainText } from '../../resources/js/clipboard.js';

test('copies the original multiline caption through the Clipboard API', async () => {
    const value = 'Caption final\n\n#IMM';
    let copied;
    assert.equal(await copyPlainText(value, null, { navigator: { clipboard: { writeText: async (text) => { copied = text; } } } }), true);
    assert.equal(copied, value);
});

test('permission denial falls back to the existing caption selection', async () => {
    let selected = false;
    const field = { focus() {}, select() { selected = true; } };
    const env = { navigator: { clipboard: { writeText: async () => { throw new Error('Denied'); } } }, document: { execCommand: () => true } };
    assert.equal(await copyPlainText('Caption', field, env), true);
    assert.equal(selected, true);
});

test('failure never reports success and an empty caption is not copied', async () => {
    let attempts = 0;
    const env = { document: { execCommand: () => { attempts++; return false; } } };
    const field = { focus() {}, select() {} };
    assert.equal(await copyPlainText('', field, env), false);
    assert.equal(attempts, 0);
    assert.equal(await copyPlainText('Caption', field, env), false);
    assert.equal(attempts, 1);
});

test('temporary link-copy field is removed and keyboard focus returns to its button', async () => {
    let removed = false;
    let restored = false;
    let appended;
    const target = { style: {}, setAttribute() {}, focus() {}, select() {}, remove() { removed = true; } };
    const env = { document: { activeElement: { focus() { restored = true; } }, createElement: () => target, body: { append(el) { appended = el; } }, execCommand: () => true } };
    assert.equal(await copyPlainText('https://example.test/brief', null, env), true);
    assert.equal(appended.value, 'https://example.test/brief');
    assert.equal(removed, true);
    assert.equal(restored, true);
});
