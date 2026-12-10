import assert from 'node:assert/strict';
import { test } from 'node:test';
import { snapshot } from '../../../assets/assistant/snapshot.js';
import { authorForm, externalForm, imageForm, postForm, termForm } from '../../Markup/assistant.js';
import { mount } from '../support/dom.js';

test('reads the fields and the document of a post as the panel sends them', async () => {
    const page = await mount(postForm(), {});
    const form = page.document.getElementById('post-form');

    assert.equal(form instanceof page.window.HTMLFormElement, true);
    assert.deepEqual(snapshot(/** @type {HTMLFormElement} */ (form)), {
        fields: {
            title: 'Un título',
            slug: 'un-titulo',
            meta_description: 'Una descripción',
            section: 'Vida diaria',
            author: 'Isaac',
        },
        tags: ['Autismo'],
        contents: {
            content: '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Hola"}]}]}',
        },
    });
});

test('reads the names of the tags that are listed, in order', async () => {
    const page = await mount(postForm({ tags: ['Autismo', 'Ruido'] }), {});
    const form = page.document.getElementById('post-form');

    assert.deepEqual(snapshot(/** @type {HTMLFormElement} */ (form)).tags, ['Autismo', 'Ruido']);
});

test('reads the alternative text and the caption of an image', async () => {
    const page = await mount(imageForm(), {});
    const form = page.document.getElementById('image-form');

    assert.deepEqual(snapshot(/** @type {HTMLFormElement} */ (form)), {
        fields: { alt: 'Una imagen de un gato' },
        tags: [],
        contents: {
            caption: '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"El gato en el sofá"}]}]}',
        },
    });
});

test('reads the name, the slug and the meta description of a term', async () => {
    const page = await mount(termForm(), {});
    const form = page.document.getElementById('term-form');

    assert.deepEqual(snapshot(/** @type {HTMLFormElement} */ (form)), {
        fields: { name: 'Vida diaria', slug: 'vida-diaria', meta_description: 'Una descripción' },
        tags: [],
        contents: {},
    });
});

test('reads the biography of an author', async () => {
    const page = await mount(authorForm(), {});
    const form = page.document.getElementById('author-form');
    const read = snapshot(/** @type {HTMLFormElement} */ (form));

    assert.deepEqual(read.fields, { name: 'Isaac', slug: 'isaac', meta_description: 'Una descripción' });
    assert.equal(read.contents.bio?.includes('Escribo sobre autismo.'), true);
});

test('leaves out what is not a field of the resource and keeps what the form posts', async () => {
    const page = await mount(`
        <form id="mixed-form">
            <input name="_token" value="secret">
            <input value="no name">
            <input name="tags[]" value="tag-1">
            <input name="file" type="file">
            <input name="submit" type="submit" value="Send">
            <input name="hidden" type="hidden" value="secret">
            <input name="checkbox" type="checkbox" value="yes">
            <input name="radio" type="radio" value="yes">
            <input name="number" type="number" value="3">
            <textarea name="textarea">Text</textarea>
            <select name="select">
                <option value="a">A</option>
                <option value="b" selected>B</option>
            </select>
            <div data-controller="rich-text-editor">
                <input type="hidden" name="content" data-rich-text-editor-target="input" value='{"type":"doc"}'>
            </div>
        </form>
    `, {});
    const form = page.document.getElementById('mixed-form');

    assert.deepEqual(snapshot(/** @type {HTMLFormElement} */ (form)), {
        fields: { number: '3', textarea: 'Text', select: 'B' },
        tags: ['tag-1'],
        contents: { content: '{"type":"doc"}' },
    });
});

test('reads the title, the summary, the address and the language of an external resource', async () => {
    const page = await mount(externalForm(), {});
    const form = page.document.getElementById('external-form');

    assert.deepEqual(snapshot(/** @type {HTMLFormElement} */ (form)), {
        fields: {
            title: 'Un artículo externo',
            summary: 'Un resumen',
            url: 'https://example.com/article',
            language: 'Español',
        },
        tags: [],
        contents: {},
    });
});
