import assert from 'node:assert/strict';
import test from 'node:test';
import { indexesOf } from '../../../assets/assistant/selection.js';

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
