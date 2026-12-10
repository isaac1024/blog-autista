import assert from 'node:assert/strict';
import { test } from 'node:test';
import { applyContent, applyField } from '../../../assets/assistant/apply.js';
import { imageForm, postForm } from '../../Markup/assistant.js';
import { mount } from '../support/dom.js';

test('writes the value of an action in its field and tells the form', async () => {
    const page = await mount(postForm(), {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('post-form'));
    let told = 0;
    form.addEventListener('input', () => { ++told; });
    const field = form.elements.namedItem('title');

    const applied = applyField(form, { field: 'title', kind: 'field', label: 'Option', value: 'Otro título' });

    assert.equal(applied, true);
    assert.equal(field instanceof page.window.HTMLTextAreaElement ? field.value : null, 'Otro título');
    assert.equal(told, 1);
    assert.equal(page.document.activeElement === field, true);
});

test('leaves the field unfocused when the panel asks it to', async () => {
    const page = await mount(postForm(), {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('post-form'));
    const field = form.elements.namedItem('title');

    assert.equal(applyField(form, { field: 'title', kind: 'field', label: 'Option', value: 'Otro título' }, false), true);
    assert.equal(page.document.activeElement === field, false);
});

test('refuses a field the form does not hold', async () => {
    const page = await mount(postForm(), {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('post-form'));

    assert.equal(applyField(form, { field: 'robots', kind: 'field', label: 'Option', value: 'index' }), false);
});

test('asks the editor of the field to replace its document', async () => {
    const page = await mount(postForm(), {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('post-form'));
    const editor = page.document.querySelector('[data-controller~="rich-text-editor"]');
    assert.equal(editor instanceof page.window.HTMLElement, true);
    let sent = '';
    editor?.addEventListener('rich-text:set-content', (event) => {
        const detail = /** @type {CustomEvent<{content: string, applied: (result: boolean) => void}>} */ (event).detail;
        sent = detail.content;
        detail.applied(true);
    });

    assert.equal(applyContent(form, '{"type":"doc","content":[]}', 'content'), true);
    assert.equal(sent, '{"type":"doc","content":[]}');
});

test('sends the request to the form and leaves the focus alone when asked to', async () => {
    const page = await mount(postForm(), {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('post-form'));
    let focus = true;

    form.addEventListener('rich-text:set-content', (event) => {
        const detail = /** @type {CustomEvent<{focus: boolean, applied: (result: boolean) => void}>} */ (event).detail;
        focus = detail.focus;
        detail.applied(true);
    });

    assert.equal(applyContent(form, '{"type":"doc","content":[]}', 'content', false), true);
    assert.equal(focus, false);
});

test('refuses to say the text changed when its editor does not confirm it', async () => {
    const page = await mount(postForm(), {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('post-form'));
    const editor = page.document.querySelector('[data-controller~="rich-text-editor"]');
    assert.equal(editor instanceof page.window.HTMLElement, true);
    editor?.addEventListener('rich-text:set-content', () => {});

    assert.equal(applyContent(form, '{"type":"doc","content":[]}', 'content'), false);
});

test('asks the caption editor of an image, not another rich text', async () => {
    const page = await mount(imageForm(), {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('image-form'));
    const editor = page.document.querySelector('[data-controller~="rich-text-editor"]');
    let sent = '';
    editor?.addEventListener('rich-text:set-content', (event) => {
        const detail = /** @type {CustomEvent<{content: string, applied: (result: boolean) => void}>} */ (event).detail;
        sent = detail.content;
        detail.applied(true);
    });

    assert.equal(applyContent(form, '{"type":"doc","content":[]}', 'caption'), true);
    assert.equal(sent, '{"type":"doc","content":[]}');
    assert.equal(applyContent(form, '{"type":"doc","content":[]}', 'content'), false);
});

test('refuses to replace a text when the form has no editor', async () => {
    const page = await mount('<form id="post-form"></form>', {});
    const form = /** @type {HTMLFormElement} */ (page.document.getElementById('post-form'));

    assert.equal(applyContent(form, '{"type":"doc","content":[]}', 'content'), false);
});
