import assert from 'node:assert/strict';
import test from 'node:test';
import Assistant from '../../../assets/controllers/assistant_controller.js';
import { FORMS, assistant } from '../../Markup/assistant.js';
import { MODEL_KEY } from '../../../assets/assistant/models.js';
import { load, save } from '../../../assets/assistant/storage.js';
import { assertFocused, later, mount, serve, settle } from '../support/dom.js';

const json = (body) => ({
    ok: true,
    status: 200,
    headers: { get: () => 'application/json' },
    json: async () => body,
});

const failure = (status) => ({
    ok: false,
    status,
    headers: { get: () => 'application/json' },
    json: async () => ({}),
});

/**
 * Opens the panel with the form of a post, and answers its requests with the
 * given answer. The body of each request is kept to be read.
 */
const refused = {
    ok: false,
    status: 422,
    headers: { get: () => 'application/json' },
    json: async () => ({ error: 'unknown_model' }),
};

/**
 * `models` is the list the endpoint of models answers, or a function that
 * answers it each time it is asked; `refuse` makes the chat refuse the model.
 */
const open = async ({ reply = 'Hola.', actions = [], warnings = [], models = ['glm-5.4', 'gpt-oss:20b'], refuse = false, resource = 'post:1', form = 'post-form', before = () => {} } = {}) => {
    const bodies = [];
    const served = serve((url, options) => {
        if (url === '/assistant/models') {
            return json((typeof models === 'function' ? models() : models).map((name) => ({ name, capabilities: name === 'glm-5.4' ? ['tools', 'vision'] : ['tools'] })));
        }

        bodies.push(JSON.parse(String(options.body)));

        return refuse ? refused : json({ reply, actions, warnings });
    });
    const build = FORMS[form];
    const page = await mount(assistant({ resource, form, children: build === undefined ? '' : build() }), { assistant: Assistant }, {
        before: (window) => {
            window.localStorage.clear();
            before(window);
        },
    });

    await settle();
    const panel = page.document.getElementById('assistant-panel');
    const toggle = page.document.querySelector('[data-assistant-target="toggle"]');
    const input = page.document.querySelector('[data-assistant-target="input"]');
    const select = page.document.querySelector('[data-assistant-target="model"]');
    const thinking = page.document.querySelector('[data-assistant-target="thinking"]');
    const messages = page.document.querySelector('[data-assistant-target="messages"]');
    const status = page.document.querySelector('[data-assistant-target="status"]');
    const empty = page.document.querySelector('[data-assistant-target="empty"]');
    const formElement = form === '' ? null : page.document.getElementById(form);
    const composer = input.closest('form');

    assert.equal(panel instanceof page.window.HTMLElement, true);
    assert.equal(toggle instanceof page.window.HTMLButtonElement, true);
    assert.equal(input instanceof page.window.HTMLTextAreaElement, true);
    assert.equal(select instanceof page.window.HTMLSelectElement, true);
    assert.equal(thinking instanceof page.window.HTMLInputElement, true);
    assert.equal(messages instanceof page.window.HTMLOListElement, true);
    assert.equal(status instanceof page.window.HTMLElement, true);
    assert.equal(empty instanceof page.window.HTMLElement, true);
    assert.equal(composer instanceof page.window.HTMLFormElement, true);

    return {
        ...page,
        bodies,
        // The list of models is read when the panel connects, before any message.
        get requests() {
            return served.filter((request) => request.url !== '/assistant/models');
        },
        panel: /** @type {HTMLElement} */ (panel),
        toggle: /** @type {HTMLButtonElement} */ (toggle),
        input: /** @type {HTMLTextAreaElement} */ (input),
        select: /** @type {HTMLSelectElement} */ (select),
        thinking: /** @type {HTMLInputElement} */ (thinking),
        messages: /** @type {HTMLOListElement} */ (messages),
        status: /** @type {HTMLElement} */ (status),
        empty: /** @type {HTMLElement} */ (empty),
        form: /** @type {HTMLFormElement|null} */ (formElement),
        submit: () => {
            const form = /** @type {HTMLFormElement} */ (composer);
            form.dispatchEvent(new page.window.Event('submit', { bubbles: true, cancelable: true }));
        },
    };
};

const visible = (panel) => !panel.classList.contains('hidden');

test('the button opens the panel on the form and focuses what the editor writes', async () => {
    const page = await open();

    assert.equal(visible(page.panel), false);
    assert.equal(page.toggle.getAttribute('aria-expanded'), 'false');

    page.toggle.click();
    await settle();

    assert.equal(visible(page.panel), true);
    assert.equal(page.toggle.getAttribute('aria-expanded'), 'true');
    assertFocused(page.input);
});

test('on a wide screen the panel starts open without stealing the focus', async () => {
    const page = await open({
        before: (window) => {
            window.matchMedia = () => /** @type {MediaQueryList} */ ({ matches: true });
        },
    });

    assert.equal(visible(page.panel), true);
    assert.equal(page.toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(page.document.activeElement === page.document.body, true);
});

test('dragging the left edge changes the width and keeps it for later', async () => {
    const page = await open();
    page.toggle.click();
    await settle();

    const resizer = page.document.querySelector('[data-assistant-target="resizer"]');
    assert.equal(resizer instanceof page.window.HTMLElement, true);
    page.panel.getBoundingClientRect = () => /** @type {DOMRect} */ ({ width: 384 });
    const pointer = (type, clientX) => new page.window.PointerEvent(type, { clientX, pointerId: 1, bubbles: true });

    resizer?.dispatchEvent(pointer('pointerdown', 1000));
    resizer?.dispatchEvent(pointer('pointermove', 900));
    resizer?.dispatchEvent(pointer('pointerup', 900));
    await settle();

    assert.equal(page.panel.classList.contains('w-[30rem]'), true);
    assert.equal(resizer?.getAttribute('aria-valuenow'), '30');
    assert.equal(page.window.localStorage.getItem('assistant:width'), '30');
});

test('the arrow keys move the width one step and the width is restored', async () => {
    const page = await open();
    page.toggle.click();
    await settle();

    const resizer = page.document.querySelector('[data-assistant-target="resizer"]');
    resizer?.dispatchEvent(new page.window.KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    await settle();

    assert.equal(page.panel.classList.contains('w-[26rem]'), true);
    assert.equal(resizer?.getAttribute('aria-valuenow'), '26');
    assert.equal(page.window.localStorage.getItem('assistant:width'), '26');

    resizer?.dispatchEvent(new page.window.KeyboardEvent('keydown', { key: 'End', bubbles: true }));
    await settle();

    assert.equal(page.panel.classList.contains('w-[40rem]'), true);
    assert.equal(resizer?.getAttribute('aria-valuenow'), '40');
    assert.equal(page.window.localStorage.getItem('assistant:width'), '40');
});

test('a width kept by the browser comes back when the panel opens again', async () => {
    const page = await open({
        before: (window) => {
            window.localStorage.setItem('assistant:width', '32');
        },
    });

    assert.equal(page.panel.classList.contains('w-[32rem]'), true);
    assert.equal(page.document.querySelector('[data-assistant-target="resizer"]')?.getAttribute('aria-valuenow'), '32');
});

test('Escape closes the panel and gives the focus back to its button', async () => {
    const page = await open();
    page.toggle.click();
    await settle();

    page.panel.dispatchEvent(new page.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await settle();

    assert.equal(visible(page.panel), false);
    assert.equal(page.toggle.getAttribute('aria-expanded'), 'false');
    assertFocused(page.toggle);
});

test('sending a message shows it, asks the endpoint with the resource and shows the answer', async () => {
    const page = await open({ reply: 'He revisado el texto.' });
    page.toggle.click();
    await settle();
    page.input.value = 'Revisa el texto.';

    page.submit();
    await settle();
    await settle();

    assert.equal(page.requests.length, 1);
    assert.equal(page.requests[0].url, '/assistant/chat');
    assert.deepEqual(page.bodies[0], {
        _token: 'csrf-token',
        messages: [{ role: 'user', content: 'Revisa el texto.' }],
        model: 'glm-5.4',
        resource: {
            type: 'post',
            id: '1',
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
        },
        thinking: false,
        selection: null,
    });
    assert.equal(page.messages.querySelectorAll('li').length, 2);
    assert.equal(page.messages.textContent?.includes('Revisa el texto.'), true);
    assert.equal(page.messages.textContent?.includes('He revisado el texto.'), true);
    assert.equal(page.status.textContent, '');
    assert.equal(page.empty.hidden, true);
    assert.equal(page.input.value, '');
    assert.equal(page.window.sessionStorage.getItem('assistant:post:1')?.includes('He revisado el texto.'), true);
});

test('the selection of the editor limits the request and is shown until it is sent', async () => {
    const page = await open({ reply: 'Hola.' });
    page.toggle.click();
    await settle();
    const input = page.form?.elements.namedItem('content');
    const editor = page.form?.querySelector('[data-controller~="rich-text-editor"]');

    if (input instanceof page.window.HTMLInputElement && editor instanceof page.window.HTMLElement) {
        input.value = JSON.stringify({ type: 'doc', content: [
            { type: 'paragraph', content: [{ type: 'text', text: 'Uno' }] },
            { type: 'paragraph', content: [{ type: 'text', text: 'Dos' }] },
            { type: 'paragraph', content: [{ type: 'text', text: 'Tres' }] },
        ] });
        const canvas = page.document.createElement('div');
        canvas.dataset.richTextEditorTarget = 'editor';
        const first = page.document.createElement('p');
        first.textContent = 'Uno';
        const second = page.document.createElement('p');
        second.textContent = 'Dos';
        const third = page.document.createElement('p');
        third.textContent = 'Tres';
        canvas.append(first, second, third);
        editor.append(canvas);
        const range = page.document.createRange();
        range.setStart(first, 0);
        range.setEnd(second, 1);
        const selection = page.window.getSelection();
        selection?.removeAllRanges();
        selection?.addRange(range);
        page.document.dispatchEvent(new page.window.Event('selectionchange'));
        await settle();

        const chip = page.document.querySelector('[data-assistant-target="selection"]');
        assert.equal(chip instanceof page.window.HTMLElement ? chip.hidden : null, false);
        assert.equal(chip?.textContent?.includes('Only the selection (2)'), true);
    }

    page.input.value = 'Revisa solo esto.';
    page.submit();
    await settle();
    await settle();

    assert.deepEqual(page.bodies[0].selection, { field: 'content', texts: [0, 1] });
    const chip = page.document.querySelector('[data-assistant-target="selection"]');
    assert.equal(chip instanceof page.window.HTMLElement ? chip.hidden : null, true);
});

test('reasoning is off by default and travels only when the editor turns it on', async () => {
    const page = await open({ reply: 'Hola.' });
    page.toggle.click();
    await settle();
    page.input.value = 'Primera revisión.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.thinking.checked, false);
    assert.equal(page.bodies[0].thinking, false);

    page.thinking.checked = true;
    page.input.value = 'Segunda revisión.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.thinking.checked, true);
    assert.equal(page.bodies[1].thinking, true);
});

test('Enter sends the message without waiting for the button', async () => {
    const page = await open({ reply: 'Hola.' });
    page.toggle.click();
    await settle();
    page.input.value = 'Revisa el texto.';
    const enter = new page.window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });

    page.input.dispatchEvent(enter);
    await settle();
    await settle();

    assert.equal(enter.defaultPrevented, true);
    assert.equal(page.requests.length, 1);
    assert.equal(page.bodies[0].messages[0].content, 'Revisa el texto.');
    assert.equal(page.input.value, '');
});

test('Shift + Enter leaves the line break to the browser instead of sending', async () => {
    const page = await open();
    page.toggle.click();
    await settle();
    page.input.value = 'Primera línea';
    const shiftEnter = new page.window.KeyboardEvent('keydown', { key: 'Enter', shiftKey: true, bubbles: true, cancelable: true });

    page.input.dispatchEvent(shiftEnter);
    await settle();

    assert.equal(shiftEnter.defaultPrevented, false);
    assert.equal(page.requests.length, 0);
    assert.equal(page.input.value, 'Primera línea');
});

test('Enter while composing does not send', async () => {
    const page = await open();
    page.toggle.click();
    await settle();
    page.input.value = 'にゅうりょく';
    const composing = new page.window.KeyboardEvent('keydown', { key: 'Enter', isComposing: true, bubbles: true, cancelable: true });

    page.input.dispatchEvent(composing);
    await settle();

    assert.equal(composing.defaultPrevented, false);
    assert.equal(page.requests.length, 0);
    assert.equal(page.input.value, 'にゅうりょく');
});

test('a suggestion fills the box and sends it at once', async () => {
    const page = await open();
    page.toggle.click();
    await settle();

    page.document.querySelector('[data-action="assistant#useSuggestion"]')?.click();
    await settle();
    await settle();

    assert.equal(page.requests.length, 1);
    assert.equal(page.bodies[0].messages[0].content, 'Review this text.');
});

test('a field action is applied to its field, never saved', async () => {
    const page = await open({ actions: [{ field: 'meta_description', kind: 'field', label: 'Opción 1', value: 'Una descripción nueva' }] });
    page.toggle.click();
    await settle();
    page.input.value = 'Dame otra descripción.';
    page.submit();
    await settle();
    await settle();
    let told = 0;
    page.form?.addEventListener('input', () => { ++told; });

    page.messages.querySelector('button')?.click();
    await settle();

    const field = page.form?.elements.namedItem('meta_description');

    assert.equal(field instanceof page.window.HTMLTextAreaElement ? field.value : null, 'Una descripción nueva');
    assert.equal(told, 1);
    assert.equal(page.status.textContent, 'Field applied');
    assert.equal(page.messages.querySelector('button')?.disabled, true);
});

test('a field action shows why it changes the field and can be undone', async () => {
    const page = await open({
        actions: [{
            field: 'meta_description',
            kind: 'field',
            label: 'Opción 1',
            reason: 'Es más concreta.',
            previous: 'Una descripción',
            value: 'Una descripción nueva',
        }],
    });
    page.toggle.click();
    await settle();
    page.input.value = 'Dame otra descripción.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.messages.textContent?.includes('Es más concreta.'), true);
    assert.equal(page.messages.textContent?.includes('Before'), true);
    assert.equal(page.messages.textContent?.includes('After'), true);
    const field = page.form?.elements.namedItem('meta_description');
    page.messages.querySelector('button')?.click();
    await settle();

    assert.equal(field instanceof page.window.HTMLTextAreaElement ? field.value : null, 'Una descripción nueva');
    const applied = page.messages.querySelectorAll('button');
    assert.equal(applied.length, 2);
    assert.equal(applied[1].textContent, 'Undo');

    applied[1].click();
    await settle();

    assert.equal(field instanceof page.window.HTMLTextAreaElement ? field.value : null, 'Una descripción');
    assert.equal(page.status.textContent, 'Undone');
});

test('a whole rewrite that loses formatting asks before applying', async () => {
    const content = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Corregido"}]}]}';
    const page = await open({
        actions: [{
            field: 'content',
            kind: 'content',
            label: 'Reescritura',
            reason: 'Se lee mejor.',
            value: content,
            changes: [{ text: 0, before: 'Hola', after: 'Corregido', reason: 'Más claro.', losesFormatting: true }],
        }],
    });
    page.toggle.click();
    await settle();
    page.input.value = 'Reescribe.';
    page.submit();
    await settle();
    await settle();
    const editor = page.form?.querySelector('[data-controller~="rich-text-editor"]');
    /** @type {string[]} */
    const applied = [];
    editor?.addEventListener('rich-text:set-content', (event) => {
        applied.push(/** @type {CustomEvent<{content: string}>} */ (event).detail.content);
    });
    let asked = '';
    page.window.confirm = (message) => {
        asked = String(message);

        return false;
    };

    page.messages.querySelector('button')?.click();
    await settle();

    assert.equal(asked, 'This change loses formatting or links.');
    assert.deepEqual(applied, []);

    page.window.confirm = () => true;
    page.messages.querySelector('button')?.click();
    await settle();

    assert.deepEqual(applied, [content]);
});

test('a content action can be undone while the editor still holds it', async () => {
    const original = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Hola"}]}]}';
    const content = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Corregido"}]}]}';
    const page = await open({
        actions: [{
            field: 'content',
            kind: 'content',
            label: 'Correcciones',
            reason: 'Corrige una errata.',
            value: content,
            changes: [{ text: 0, before: 'Hola', after: 'Corregido', reason: 'Corrige una errata.', losesFormatting: false }],
        }],
    });
    page.toggle.click();
    await settle();
    page.input.value = 'Corrige.';
    page.submit();
    await settle();
    await settle();
    const hidden = page.form?.elements.namedItem('content');
    const editor = page.form?.querySelector('[data-controller~="rich-text-editor"]');
    editor?.addEventListener('rich-text:set-content', (event) => {
        if (hidden instanceof page.window.HTMLInputElement) {
            hidden.value = /** @type {CustomEvent<{content: string}>} */ (event).detail.content;
        }
    });
    page.messages.querySelector('button')?.click();
    await settle();

    assert.equal(hidden instanceof page.window.HTMLInputElement ? hidden.value : null, content);
    const buttons = page.messages.querySelectorAll('button');
    buttons[1].click();
    await settle();

    assert.equal(hidden instanceof page.window.HTMLInputElement ? hidden.value : null, original);
    assert.equal(page.status.textContent, 'Undone');
});

test('an image sends its alternative text and caption and applies a caption revision', async () => {
    const content = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Un gato"}]}]}';
    const page = await open({
        resource: 'image:1',
        form: 'image-form',
        actions: [{ field: 'caption', kind: 'content', label: 'Pie', value: content }],
    });
    page.toggle.click();
    await settle();
    page.input.value = 'Revisa el pie.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.bodies[0].resource?.type, 'image');
    assert.deepEqual(page.bodies[0].resource?.fields, { alt: 'Una imagen de un gato' });
    assert.deepEqual(page.bodies[0].resource?.contents, {
        caption: '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"El gato en el sofá"}]}]}',
    });
    const editor = page.form?.querySelector('[data-controller~="rich-text-editor"]');
    /** @type {string[]} */
    const applied = [];
    editor?.addEventListener('rich-text:set-content', (event) => {
        applied.push(/** @type {CustomEvent<{content: string}>} */ (event).detail.content);
    });

    page.messages.querySelector('button')?.click();
    await settle();

    assert.deepEqual(applied, [content]);
    assert.equal(page.status.textContent, 'Content applied');
});

test('a term sends its name and applies the one offered', async () => {
    const page = await open({
        resource: 'section:1',
        form: 'term-form',
        actions: [{ field: 'name', kind: 'field', label: 'Nombre', value: 'Vida cotidiana' }],
    });
    page.toggle.click();
    await settle();
    page.input.value = 'Dame otro nombre.';
    page.submit();
    await settle();
    await settle();

    assert.deepEqual(page.bodies[0].resource, {
        type: 'section',
        id: '1',
        fields: { name: 'Vida diaria', slug: 'vida-diaria', meta_description: 'Una descripción' },
        tags: [],
        contents: {},
    });
    const field = page.form?.elements.namedItem('name');
    assert.equal(field instanceof page.window.HTMLTextAreaElement ? field.value : null, 'Vida diaria');

    page.messages.querySelector('button')?.click();
    await settle();

    assert.equal(field instanceof page.window.HTMLTextAreaElement ? field.value : null, 'Vida cotidiana');
    assert.equal(page.status.textContent, 'Field applied');
});

test('a content action asks the editor to replace its document', async () => {
    const content = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Corregido"}]}]}';
    const page = await open({ actions: [{ field: 'content', kind: 'content', label: 'Correcciones', value: content }] });
    page.toggle.click();
    await settle();
    page.input.value = 'Corrige.';
    page.submit();
    await settle();
    await settle();
    const editor = page.form?.querySelector('[data-controller~="rich-text-editor"]');
    assert.equal(editor instanceof page.window.HTMLElement, true);
    /** @type {string[]} */
    const applied = [];
    editor?.addEventListener('rich-text:set-content', (event) => {
        applied.push(/** @type {CustomEvent<{content: string}>} */ (event).detail.content);
    });

    page.messages.querySelector('button')?.click();
    await settle();

    assert.deepEqual(applied, [content]);
    assert.equal(page.status.textContent, 'Content applied');
});

test('a field action asks first when the field changed after the answer and does nothing when told no', async () => {
    const page = await open({ actions: [{ field: 'meta_description', kind: 'field', label: 'Opción 1', value: 'Una descripción nueva' }] });
    page.toggle.click();
    await settle();
    page.input.value = 'Dame otra descripción.';
    page.submit();
    await settle();
    await settle();
    const field = page.form?.elements.namedItem('meta_description');
    if (field instanceof page.window.HTMLTextAreaElement) {
        field.value = 'La he cambiado mientras tanto';
    }
    let asked = 0;
    page.window.confirm = () => {
        ++asked;

        return false;
    };

    page.messages.querySelector('button')?.click();
    await settle();

    assert.equal(asked, 1);
    assert.equal(field instanceof page.window.HTMLTextAreaElement ? field.value : null, 'La he cambiado mientras tanto');
    assert.equal(page.messages.querySelector('button')?.disabled, false);
});

test('a content action asks first when the text changed after the answer and does nothing when told no', async () => {
    const content = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Corregido"}]}]}';
    const page = await open({ actions: [{ field: 'content', kind: 'content', label: 'Correcciones', value: content }] });
    page.toggle.click();
    await settle();
    page.input.value = 'Corrige.';
    page.submit();
    await settle();
    await settle();
    const hidden = page.form?.elements.namedItem('content');
    if (hidden instanceof page.window.HTMLInputElement) {
        hidden.value = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Cambiado"}]}]}';
    }
    /** @type {string[]} */
    const applied = [];
    page.form?.querySelector('[data-controller~="rich-text-editor"]')?.addEventListener('rich-text:set-content', (event) => {
        applied.push(/** @type {CustomEvent<{content: string}>} */ (event).detail.content);
    });
    page.window.confirm = () => false;

    page.messages.querySelector('button')?.click();
    await settle();

    assert.deepEqual(applied, []);
    assert.equal(page.messages.querySelector('button')?.disabled, false);
});

test('a rate-limited answer is said and the message goes back to the box', async () => {
    const page = await open();
    serve(() => failure(429));
    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';

    page.submit();
    await settle();
    await settle();

    assert.equal(page.status.textContent, 'Too many');
    assert.equal(page.messages.querySelectorAll('li').length, 0);
    assert.equal(page.input.value, 'Hola.');
    assert.deepEqual(JSON.parse(page.window.sessionStorage.getItem('assistant:post:1') ?? '[]'), []);
    assert.equal(page.document.querySelector('[data-assistant-target="send"]')?.hasAttribute('disabled'), false);
});

test('stopping a request takes the unanswered message back to the box', async () => {
    const pending = later();
    const page = await open();
    serve(() => pending.promise);
    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';
    page.submit();
    await settle();
    assert.equal(page.messages.querySelectorAll('li').length, 1);

    page.document.querySelector('[data-assistant-target="stop"]')?.click();
    await settle();

    assert.equal(page.status.textContent, 'Stopped');
    assert.equal(page.messages.querySelectorAll('li').length, 0);
    assert.equal(page.input.value, 'Hola.');
    assert.deepEqual(JSON.parse(page.window.sessionStorage.getItem('assistant:post:1') ?? '[]'), []);
    pending.resolve(json({ reply: 'Tarde', actions: [], warnings: [] }));
    await settle();
    assert.equal(page.messages.querySelectorAll('li').length, 0);
});

test('a new conversation empties the transcript and what the browser kept', async () => {
    const page = await open({ reply: 'Hola.' });
    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';
    page.submit();
    await settle();
    await settle();
    assert.equal(page.messages.querySelectorAll('li').length, 2);

    page.document.querySelector('[data-action="assistant#newChat"]')?.click();
    await settle();

    assert.equal(page.messages.querySelectorAll('li').length, 0);
    assert.equal(page.empty.hidden, false);
    assert.equal(page.input.value, '');
    assert.equal(page.window.sessionStorage.getItem('assistant:post:1'), null);
});

test('the transcript comes back when the resource is opened again, without its actions', async () => {
    const page = await open({
        before: (window) => {
            window.sessionStorage.setItem('assistant:post:1', JSON.stringify([
                { role: 'user', text: 'Hola.' },
                { role: 'assistant', text: 'Hola.', actions: [{ field: 'title', label: 'Opción', value: 'Otro' }] },
            ]));
        },
    });

    assert.equal(page.messages.querySelectorAll('li').length, 2);
    assert.equal(page.messages.querySelector('button') === null, true);
    assert.equal(page.empty.hidden, true);
});

test('the general chat sends no resource', async () => {
    const page = await open({ resource: '', form: '' });
    page.toggle.click();
    await settle();
    page.input.value = '¿Qué escribo?';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.bodies[0].resource, null);
    assert.equal(page.bodies[0].messages[0].content, '¿Qué escribo?');
});

test('an answer without words says what it prepared', async () => {
    const page = await open({ reply: '', actions: [{ field: 'title', kind: 'field', label: 'Título', value: 'Otro título' }] });
    page.toggle.click();
    await settle();
    page.input.value = 'Cambia el título.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.messages.textContent?.includes('Prepared'), true);
    assert.equal(page.messages.textContent?.includes('Empty'), false);
});

test('an answer without words nor actions says it could not answer', async () => {
    const page = await open({ reply: '' });
    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.messages.textContent?.includes('Empty'), true);
});

test('a warning of the answer is said in the status', async () => {
    const page = await open({ warnings: ['field', 'content_partial'] });
    page.toggle.click();
    await settle();
    page.input.value = 'Corrige.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.status.textContent, 'Field Part of the content');
});

test('the focus stays on the button that opened the panel when the backdrop closes it', async () => {
    const page = await open();
    page.toggle.click();
    await settle();

    const backdrop = page.document.querySelector('[data-assistant-target="backdrop"]');
    assert.equal(backdrop instanceof page.window.HTMLElement, true);
    backdrop?.click();
    await settle();

    assert.equal(visible(page.panel), false);
    assertFocused(page.toggle);
});

test('the panel lists the models, keeps the chosen one and sends it with every message', async () => {
    const page = await open();
    const select = /** @type {HTMLSelectElement} */ (page.document.querySelector('[data-assistant-target="model"]'));

    assert.deepEqual([...select.options].map((option) => option.value), ['glm-5.4', 'gpt-oss:20b']);
    assert.deepEqual([...select.options].map((option) => option.textContent), ['glm-5.4 🛠 👁', 'gpt-oss:20b 🛠']);
    assert.equal(select.disabled, false);
    assert.equal(select.value, 'glm-5.4');
    assert.equal(load(page.window.localStorage, MODEL_KEY), 'glm-5.4');

    select.value = 'gpt-oss:20b';
    select.dispatchEvent(new page.window.Event('change', { bubbles: true }));
    assert.equal(load(page.window.localStorage, MODEL_KEY), 'gpt-oss:20b');

    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.bodies[0].model, 'gpt-oss:20b');
    assert.equal(page.messages.children.length, 2);

    select.value = 'glm-5.4';
    select.dispatchEvent(new page.window.Event('change', { bubbles: true }));
    page.input.value = 'Otra.';
    page.submit();
    await settle();
    await settle();

    // The conversation stays when the model changes.
    assert.equal(page.bodies[1].model, 'glm-5.4');
    assert.equal(page.bodies[1].messages.length, 3);
});

test('a message sent before the list arrives names no model', async () => {
    const page = await open({ models: () => later().promise });
    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';
    page.submit();
    await settle();

    assert.equal(page.bodies[0].model, '');
});

test('the model the browser keeps is chosen while the provider still offers it', async () => {
    const page = await open({ before: (window) => { save(window.localStorage, MODEL_KEY, 'gpt-oss:20b'); } });

    assert.equal(page.select.value, 'gpt-oss:20b');
    assert.equal(load(page.window.localStorage, MODEL_KEY), 'gpt-oss:20b');
});

test('a model the provider no longer offers gives way to the first of the list', async () => {
    const page = await open({ before: (window) => { save(window.localStorage, MODEL_KEY, 'deepseek-v4.1-flash'); } });

    assert.equal(page.select.value, 'glm-5.4');
    assert.equal(load(page.window.localStorage, MODEL_KEY), 'glm-5.4');
});

test('a panel without models offers none and keeps nothing', async () => {
    const page = await open({ models: [], before: (window) => { save(window.localStorage, MODEL_KEY, 'gpt-oss:20b'); } });

    assert.equal(page.select.options.length, 0);
    assert.equal(page.select.disabled, true);
    assert.equal(load(page.window.localStorage, MODEL_KEY), 'gpt-oss:20b');

    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';
    page.submit();
    await settle();
    await settle();

    assert.equal(page.bodies[0].model, '');
});

test('a model the provider refuses is replaced by the first of a fresh list, and the editor is told', async () => {
    let lists = 0;
    const page = await open({
        refuse: true,
        models: () => (lists++ === 0 ? ['retired-model'] : ['glm-5.4']),
        before: (window) => { save(window.localStorage, MODEL_KEY, 'retired-model'); },
    });
    page.toggle.click();
    await settle();
    page.input.value = 'Hola.';
    page.submit();
    await settle();
    await settle();
    await settle();

    assert.equal(lists, 2);
    assert.equal(page.bodies[0].model, 'retired-model');
    assert.equal(page.select.value, 'glm-5.4');
    assert.equal(load(page.window.localStorage, MODEL_KEY), 'glm-5.4');
    assert.equal(page.status.textContent, 'The saved model is gone; it has switched to glm-5.4.');
    assert.equal(page.input.value, 'Hola.');
    assert.equal(page.messages.children.length, 0);
});
