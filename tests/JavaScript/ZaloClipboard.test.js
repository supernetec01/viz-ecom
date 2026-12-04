import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../resources/js/app.js', import.meta.url), 'utf8');

function mount(clipboard) {
    const input = {
        value: 'Vị trí tuyển dụng: Nội dung tiếng Việt\nXem tin: https://example.test/viec-lam/viec-1?nguon=zalo',
        focused: false,
        selected: false,
        focus() { this.focused = true; },
        select() { this.selected = true; },
    };
    let click;
    const button = { hidden: true, addEventListener(event, callback) { assert.equal(event, 'click'); click = callback; } };
    const status = { textContent: 'copy manually', dataset: { success: 'copied', failure: 'copy failed' } };
    const section = { querySelector: selector => ({ '[data-copy-value]': input, '[data-copy-text-button]': button, '[data-copy-status]': status })[selector] };
    runInNewContext(script, {
        document: { querySelectorAll: selector => selector === '[data-copy-text]' ? [section] : [] },
        navigator: { clipboard },
    });
    return { input, button, status, click: () => click() };
}

test('copies all Vietnamese lines and the tracked URL before announcing success', async () => {
    let written;
    const page = mount({ writeText: async value => { written = value; } });
    assert.equal(page.button.hidden, false);
    assert.notEqual(page.status.textContent, 'copied');
    await page.click();
    assert.equal(written, page.input.value);
    assert.equal(page.status.textContent, 'copied');
    assert.equal(page.input.selected, false);
});

test('selects the text for manual copy when clipboard permission is denied', async () => {
    const page = mount({ writeText: async () => { throw new Error('permission denied'); } });
    await page.click();
    assert.equal(page.input.focused, true);
    assert.equal(page.input.selected, true);
    assert.equal(page.status.textContent, 'copy failed');
});

test('falls back to manual copy when the Clipboard API is unavailable', async () => {
    const page = mount(undefined);
    await page.click();
    assert.equal(page.input.selected, true);
    assert.equal(page.status.textContent, 'copy failed');
});

test('does not announce success while the browser is still writing the clipboard', async () => {
    let finish;
    const page = mount({ writeText: () => new Promise(resolve => { finish = resolve; }) });
    const pending = page.click();
    assert.notEqual(page.status.textContent, 'copied');
    finish();
    await pending;
    assert.equal(page.status.textContent, 'copied');
});
