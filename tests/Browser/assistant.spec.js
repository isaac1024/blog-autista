import { assistant, postForm } from '../Markup/assistant.js';
import { richTextEditor } from '../Markup/rich_text_editor.js';
import { expect, loadController, loadPage, test } from './support/test.js';

const MODELS = [
    { name: 'glm-5.4', capabilities: ['completion', 'tools', 'vision'] },
    { name: 'gpt-oss:20b', capabilities: ['completion', 'tools'] },
];

/**
 * @param {import('@playwright/test').Page} page
 */
const mockModels = async (page) => {
    await page.route('**/assistant/models', (route) => route.fulfill({ json: MODELS }));
};

/**
 * @param {import('@playwright/test').Page} page
 * @param {Record<string, unknown>} document
 */
const loadAssistantEditor = async (page, document) => {
    await mockModels(page);
    await loadPage(page, `
        ${assistant({ resource: 'post:1', form: 'post-form', children: `<form id="post-form">${richTextEditor({ document })}</form>` })}
        <script type="module">
            import { Application } from '@hotwired/stimulus';
            import Assistant from '/assets/controllers/assistant_controller.js';
            import RichTextEditor from '/assets/controllers/rich_text_editor_controller.js';

            window.stimulus = Application.start();
            window.stimulus.register('assistant', Assistant);
            window.stimulus.register('rich-text-editor', RichTextEditor);
            requestAnimationFrame(() => { window.controllerLoaded = true; });
        </script>
    `, { styled: true, mocked: ['/api/', '/assistant/'] });
    await page.waitForFunction(() => window.controllerLoaded === true);
    await page.locator('.ProseMirror').waitFor();
};

test('on a wide screen the panel opens without taking the focus', async ({ page }) => {
    await loadController(page, 'assistant', assistant(), { styled: true });

    await expect(page.locator('#assistant-panel')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Assistant' })).toHaveAttribute('aria-expanded', 'true');
    expect(await page.evaluate(() => document.activeElement === document.body)).toBe(true);
});

test('dragging its edge resizes the panel and remembers the width', async ({ page }) => {
    await loadController(page, 'assistant', assistant(), { styled: true });
    await page.addStyleTag({ content: '#assistant-panel { width: 384px; } [data-assistant-target="resizer"] { height: 80px; }' });

    const resizer = page.locator('[data-assistant-target="resizer"]');
    const box = await resizer.boundingBox();
    expect(box).not.toBeNull();

    if (box === null) {
        return;
    }

    const y = box.y + 40;
    await page.mouse.move(box.x + 300, y);
    await page.mouse.down();
    await page.mouse.move(box.x + 180, y, { steps: 4 });
    await page.mouse.up();

    await expect(page.locator('#assistant-panel')).toHaveClass(/w-\[32rem\]/);
    await expect(resizer).toHaveAttribute('aria-valuenow', '32');
    expect(await page.evaluate(() => window.localStorage.getItem('assistant:width'))).toBe('32');
});

test('a message sends the form as it is and shows the answer', async ({ page }) => {
    await mockModels(page);
    await loadController(page, 'assistant', assistant({ resource: 'post:1', form: 'post-form', children: postForm() }), { styled: true, mocked: ['/api/', '/assistant/'] });

    /** @type {{messages: {role: string, content: string}[], resource: {type: string, fields: Record<string, string>, contents: Record<string, string>}, thinking: boolean}|null} */
    let body = null;
    await page.route('**/assistant/chat', async (route) => {
        body = route.request().postDataJSON();
        await route.fulfill({ json: { reply: 'He revisado el texto.', actions: [], warnings: [] } });
    });

    await page.locator('[data-assistant-target="input"]').fill('Revisa el texto.');
    await page.keyboard.press('Enter');

    await expect(page.locator('[data-assistant-target="messages"]')).toContainText('He revisado el texto.');
    expect(body).not.toBeNull();

    if (body === null) {
        return;
    }

    expect(body.messages).toEqual([{ role: 'user', content: 'Revisa el texto.' }]);
    expect(body.resource.type).toBe('post');
    expect(body.resource.fields.title).toBe('Un título');
    expect(body.resource.contents.content).toContain('Hola');
    expect(body.thinking).toBe(false);
});

test('the model chosen in the panel travels with the message and stays in the browser', async ({ page }) => {
    await page.route('**/assistant/models', (route) => route.fulfill({ json: [
        { name: 'glm-5.4', capabilities: ['tools', 'vision'] },
        { name: 'gpt-oss:20b', capabilities: ['tools'] },
    ] }));
    /** @type {string|null} */
    let model = null;
    await page.route('**/assistant/chat', async (route) => {
        model = route.request().postDataJSON().model;
        await route.fulfill({ json: { reply: 'He revisado el texto.', actions: [], warnings: [] } });
    });
    await loadController(page, 'assistant', assistant({ resource: 'post:1', form: 'post-form', children: postForm() }), { styled: true, mocked: ['/api/', '/assistant/'] });

    const select = page.locator('[data-assistant-target="model"]');
    await expect(select).toHaveValue('glm-5.4');
    await expect(select.locator('option')).toHaveText(['glm-5.4 🛠 👁', 'gpt-oss:20b 🛠']);

    await select.selectOption('gpt-oss:20b');
    expect(await page.evaluate(() => window.localStorage.getItem('assistant:model'))).toBe('"gpt-oss:20b"');

    await page.locator('[data-assistant-target="input"]').fill('Revisa el texto.');
    await page.keyboard.press('Enter');

    await expect(page.locator('[data-assistant-target="messages"]')).toContainText('He revisado el texto.');
    expect(model).toBe('gpt-oss:20b');
});

test('a selection of paragraphs is kept while the editor asks the assistant', async ({ page }) => {
    const document = {
        type: 'doc',
        content: [
            { type: 'paragraph', content: [{ type: 'text', text: 'Uno' }] },
            { type: 'paragraph', content: [{ type: 'text', text: 'Dos' }] },
            { type: 'paragraph', content: [{ type: 'text', text: 'Tres' }] },
        ],
    };
    await loadAssistantEditor(page, document);

    const first = await page.locator('.ProseMirror p').nth(0).boundingBox();
    const second = await page.locator('.ProseMirror p').nth(1).boundingBox();

    if (first === null || second === null) {
        throw new Error('The editor paragraphs are not visible.');
    }

    await page.mouse.move(first.x + 1, first.y + first.height / 2);
    await page.mouse.down();
    await page.mouse.move(second.x + second.width - 1, second.y + second.height / 2, { steps: 8 });
    await page.mouse.up();

    await expect(page.locator('[data-assistant-target="selection"]')).toBeVisible();
    await expect(page.locator('[data-assistant-target="selectionText"]')).toHaveText('Only the selection (2)');

    /** @type {{selection: {field: string, texts: number[]}|null}|null} */
    let body = null;
    await page.route('**/assistant/chat', async (route) => {
        body = route.request().postDataJSON();
        await route.fulfill({ json: { reply: 'He revisado la selección.', actions: [], warnings: [] } });
    });

    await page.locator('[data-assistant-target="input"]').fill('Revisa solo la selección.');
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-assistant-target="messages"]')).toContainText('He revisado la selección.');

    expect(body?.selection).toEqual({ field: 'content', texts: [0, 1] });
});

test('a content action is applied to the real editor and can be undone', async ({ page }) => {
    const original = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Hola' }] }] };
    const corrected = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Corregido' }] }] };
    await loadAssistantEditor(page, original);

    await page.route('**/assistant/chat', async (route) => {
        await route.fulfill({
            json: {
                reply: 'He revisado el texto.',
                warnings: [],
                actions: [{
                    field: 'content',
                    kind: 'content',
                    label: 'Correcciones',
                    reason: 'Se lee mejor.',
                    value: JSON.stringify(corrected),
                    changes: [{ text: 0, before: 'Hola', after: 'Corregido', reason: 'Corrige una errata.', losesFormatting: false }],
                }],
            },
        });
    });

    await page.locator('[data-assistant-target="input"]').fill('Corrige el texto.');
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-assistant-target="messages"]')).toContainText('Corrige una errata.');
    await expect(page.locator('[data-assistant-target="messages"]')).toContainText('Before');

    await page.getByRole('button', { name: 'Apply', exact: true }).click();
    await expect(page.locator('.ProseMirror')).toContainText('Corregido');
    await expect.poll(async () => JSON.parse(await page.locator('input[name="content"]').inputValue())).toEqual(corrected);

    await page.locator('#assistant-panel').getByRole('button', { name: 'Undo', exact: true }).click();
    await expect(page.locator('.ProseMirror')).toContainText('Hola');
    await expect.poll(async () => JSON.parse(await page.locator('input[name="content"]').inputValue())).toEqual(original);
    await expect(page.locator('[data-assistant-target="status"]')).toHaveText('Undone');
});

test('on a narrow screen the drawer traps the focus and frees the page when closed', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await mockModels(page);
    await loadController(page, 'assistant', `<main><button type="button">Outside</button></main>${assistant()}`, { styled: true, mocked: ['/api/', '/assistant/'] });

    await page.getByRole('button', { name: 'Assistant', exact: true }).click();
    await expect(page.locator('[data-assistant-target="model"] option')).toHaveCount(2);

    await expect(page.locator('#assistant-panel')).toHaveAttribute('role', 'dialog');
    await expect(page.locator('#assistant-panel')).toHaveAttribute('aria-modal', 'true');
    expect(await page.evaluate(() => document.querySelector('main')?.hasAttribute('inert') === true)).toBe(true);

    await page.locator('[data-assistant-target="send"]').focus();
    await page.keyboard.press('Tab');
    expect(await page.evaluate(() => document.activeElement?.textContent?.trim())).toBe('New conversation');

    await page.keyboard.press('Escape');
    await expect(page.locator('#assistant-panel')).toHaveClass(/hidden/);
    await expect(page.locator('#assistant-panel')).not.toHaveClass(/flex/);
    expect(await page.evaluate(() => document.querySelector('main')?.hasAttribute('inert') === false)).toBe(true);
});

test('the open panel becomes a drawer when the screen narrows', async ({ page }) => {
    await mockModels(page);
    await loadController(page, 'assistant', assistant(), { styled: true, mocked: ['/api/', '/assistant/'] });

    await page.setViewportSize({ width: 375, height: 800 });
    await expect(page.locator('#assistant-panel')).toHaveAttribute('role', 'dialog');

    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(page.locator('#assistant-panel')).not.toHaveAttribute('role', 'dialog');
});

test('on a narrow screen applying leaves the focus inside the drawer', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    const original = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Hola' }] }] };
    const corrected = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Corregido' }] }] };
    await loadAssistantEditor(page, original);
    await page.route('**/assistant/chat', (route) => route.fulfill({
        json: {
            reply: 'He revisado el texto.',
            warnings: [],
            actions: [{
                field: 'content',
                kind: 'content',
                label: 'Correcciones',
                reason: 'Se lee mejor.',
                value: JSON.stringify(corrected),
                changes: [{ text: 0, before: 'Hola', after: 'Corregido', reason: 'Corrige una errata.', losesFormatting: false }],
            }],
        },
    }));

    await page.getByRole('button', { name: 'Assistant', exact: true }).click();
    await page.locator('[data-assistant-target="input"]').fill('Corrige el texto.');
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: 'Apply', exact: true }).click();

    expect(await page.evaluate(() => document.activeElement?.textContent?.includes('Content · Correcciones') === true)).toBe(true);
    expect(await page.locator('input[name="content"]').evaluate((input) => input.ownerDocument.activeElement === input)).toBe(false);
    await expect(page.locator('[data-assistant-target="status"]')).toHaveText('Content applied');
});

test('reasoning is off by default and can be turned on', async ({ page }) => {
    await mockModels(page);
    await loadController(page, 'assistant', assistant({ resource: 'post:1', form: 'post-form', children: postForm() }), { styled: true, mocked: ['/api/', '/assistant/'] });

    /** @type {{thinking: boolean}|null} */
    let body = null;
    await page.route('**/assistant/chat', async (route) => {
        body = route.request().postDataJSON();
        await route.fulfill({ json: { reply: 'Hola.', actions: [], warnings: [] } });
    });

    const thinking = page.locator('[data-assistant-target="thinking"]');
    await expect(thinking).not.toBeChecked();

    await page.locator('[data-assistant-target="input"]').fill('Primera revisión.');
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-assistant-target="messages"]')).toContainText('Hola.');
    expect(body?.thinking).toBe(false);

    await thinking.check();
    await page.locator('[data-assistant-target="input"]').fill('Segunda revisión.');
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-assistant-target="messages"]')).toContainText('Hola.');
    expect(body?.thinking).toBe(true);
});
