import assert from 'node:assert/strict';
import test from 'node:test';
import { settle } from '../../support/dom.js';
import { openEditor } from '../../support/rich_text_editor.js';

const corrected = {
    type: 'doc',
    content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Corregido' }] }],
};

test('a document another controller prepares replaces the one of the editor and the form gets it', async () => {
    const page = await openEditor();
    const root = page.document.querySelector('[data-controller~="rich-text-editor"]');
    assert.equal(root instanceof page.window.HTMLElement, true);
    let applied = false;

    root?.dispatchEvent(new page.window.CustomEvent('rich-text:set-content', {
        detail: { content: JSON.stringify(corrected), applied: (/** @type {boolean} */ result) => { applied = result; } },
        bubbles: true,
    }));
    await settle();

    assert.equal(applied, true);
    assert.deepEqual(page.posted(), corrected);
    assert.equal(page.editor.state.doc.textContent, 'Corregido');
});

test('a document the editor cannot hold leaves it as it was and says it was refused', async () => {
    const page = await openEditor();
    const root = page.document.querySelector('[data-controller~="rich-text-editor"]');
    const before = page.posted();
    let applied = true;

    root?.dispatchEvent(new page.window.CustomEvent('rich-text:set-content', {
        detail: {
            content: JSON.stringify({ type: 'doc', content: [{ type: 'not-a-block' }] }),
            applied: (/** @type {boolean} */ result) => { applied = result; },
        },
        bubbles: true,
    }));
    await settle();

    assert.equal(applied, false);
    assert.deepEqual(page.posted(), before);
});

test('a document with attributes the editor does not know is accepted without them', async () => {
    const page = await openEditor();
    const root = page.document.querySelector('[data-controller~="rich-text-editor"]');
    let applied = false;

    root?.dispatchEvent(new page.window.CustomEvent('rich-text:set-content', {
        detail: {
            content: JSON.stringify({
                type: 'doc',
                content: [{ type: 'paragraph', attrs: { unknown: 'x' }, content: [{ type: 'text', text: 'Normalizado' }] }],
            }),
            applied: (/** @type {boolean} */ result) => { applied = result; },
        },
        bubbles: true,
    }));
    await settle();

    assert.equal(applied, true);
    assert.deepEqual(page.posted(), { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Normalizado' }] }] });
    assert.equal(page.editor.state.doc.textContent, 'Normalizado');
});

test('a text that is not a document leaves the editor as it was and says it was refused', async () => {
    const page = await openEditor();
    const root = page.document.querySelector('[data-controller~="rich-text-editor"]');
    const before = page.posted();
    let applied = true;

    root?.dispatchEvent(new page.window.CustomEvent('rich-text:set-content', {
        detail: { content: '{', applied: (/** @type {boolean} */ result) => { applied = result; } },
        bubbles: true,
    }));
    await settle();

    assert.equal(applied, false);
    assert.deepEqual(page.posted(), before);
});
