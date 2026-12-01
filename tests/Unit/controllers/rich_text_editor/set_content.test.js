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

    root?.dispatchEvent(new page.window.CustomEvent('rich-text:set-content', {
        detail: { content: JSON.stringify(corrected) },
        bubbles: true,
    }));
    await settle();

    assert.deepEqual(page.posted(), corrected);
    assert.equal(page.editor.state.doc.textContent, 'Corregido');
});

test('a text that is not a document leaves the editor as it was', async () => {
    const page = await openEditor();
    const root = page.document.querySelector('[data-controller~="rich-text-editor"]');
    const before = page.posted();

    root?.dispatchEvent(new page.window.CustomEvent('rich-text:set-content', {
        detail: { content: '{' },
        bubbles: true,
    }));
    await settle();

    assert.deepEqual(page.posted(), before);
});
