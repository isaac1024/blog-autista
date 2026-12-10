import assert from 'node:assert/strict';
import test from 'node:test';
import { indexesOf, selectionOf } from '../../../assets/assistant/selection.js';
import { mount } from '../support/dom.js';

const documentOf = (content) => JSON.stringify({ type: 'doc', content });

test('a paragraph, a heading and the paragraphs of a quote count one unit each', () => {
    const content = documentOf([
        { type: 'paragraph' },
        { type: 'heading' },
        { type: 'blockquote', content: [{ type: 'paragraph' }, { type: 'paragraph' }] },
    ]);

    assert.deepEqual(indexesOf(content, [0]), [0]);
    assert.deepEqual(indexesOf(content, [1]), [1]);
    assert.deepEqual(indexesOf(content, [2]), [2, 3]);
});

test('a whole list selects its items and a whole table its cells', () => {
    const content = documentOf([
        { type: 'paragraph' },
        { type: 'bulletList', content: [{ type: 'listItem' }, { type: 'listItem' }] },
        { type: 'table', content: [{ type: 'tableRow', content: [{}, {}] }, { type: 'tableRow', content: [{}, {}, {}] }] },
    ]);

    assert.deepEqual(indexesOf(content, [1]), [1, 2]);
    assert.deepEqual(indexesOf(content, [2]), [3, 4, 5, 6, 7]);
});

test('blocks without editable units add nothing and still keep the numbering', () => {
    const content = documentOf([
        { type: 'paragraph' },
        { type: 'image' },
        { type: 'paragraph' },
    ]);

    assert.deepEqual(indexesOf(content, [2]), [1]);
    assert.deepEqual(indexesOf(content, [1]), []);
});

test('a selection across blocks returns every unit in order', () => {
    const content = documentOf([
        { type: 'paragraph' },
        { type: 'paragraph' },
        { type: 'paragraph' },
    ]);

    assert.deepEqual(indexesOf(content, [0, 2]), [0, 2]);
});

test('a document that cannot be read selects nothing', () => {
    assert.deepEqual(indexesOf('not json', [0]), []);
    assert.deepEqual(indexesOf('{"type":"doc","content":"no"}', [0]), []);
});

test('reads the units of the blocks touched by a selection inside the form', async () => {
    const page = await mount(`
        <form id="selection-form">
            <div data-controller="rich-text-editor">
                <input type="hidden" name="content" data-rich-text-editor-target="input"
                    value='{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Uno"}]},{"type":"paragraph","content":[{"type":"text","text":"Dos"}]}]}'>
                <div data-rich-text-editor-target="editor">
                    <div class="ProseMirror"><p>Uno</p><p>Dos</p></div>
                </div>
            </div>
        </form>
    `, {});
    const form = page.document.getElementById('selection-form');
    const surface = page.document.querySelector('.ProseMirror');
    const second = surface?.children[1] ?? null;

    assert.equal(form instanceof page.window.HTMLFormElement, true);
    assert.equal(second instanceof page.window.HTMLElement, true);

    const selection = /** @type {Selection} */ (/** @type {unknown} */ ({
        rangeCount: 1,
        isCollapsed: false,
        getRangeAt: () => ({
            commonAncestorContainer: surface,
            intersectsNode: (/** @type {Node} */ node) => node === second,
        }),
    }));
    const window = /** @type {Window} */ (/** @type {unknown} */ ({ getSelection: () => selection }));

    assert.deepEqual(selectionOf(window, /** @type {HTMLFormElement} */ (form)), { field: 'content', texts: [1] });
});

test('a collapsed selection, or one outside the form, selects nothing', async () => {
    const page = await mount('<form id="selection-form"><div id="outside"></div></form>', {});
    const form = page.document.getElementById('selection-form');
    const outside = page.document.getElementById('outside');
    const collapsed = /** @type {Selection} */ (/** @type {unknown} */ ({
        rangeCount: 1,
        isCollapsed: true,
        getRangeAt: () => ({ commonAncestorContainer: outside, intersectsNode: () => true }),
    }));
    const selected = /** @type {Selection} */ (/** @type {unknown} */ ({
        rangeCount: 1,
        isCollapsed: false,
        getRangeAt: () => ({ commonAncestorContainer: outside, intersectsNode: () => true }),
    }));

    assert.equal(selectionOf(/** @type {Window} */ (/** @type {unknown} */ ({ getSelection: () => collapsed })), /** @type {HTMLFormElement} */ (form)), null);
    assert.equal(selectionOf(/** @type {Window} */ (/** @type {unknown} */ ({ getSelection: () => selected })), /** @type {HTMLFormElement} */ (form)), null);
});
