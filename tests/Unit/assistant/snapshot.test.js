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
