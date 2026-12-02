import { assistant, postForm } from '../Markup/assistant.js';
import { expect, loadController, test } from './support/test.js';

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
    await loadController(page, 'assistant', assistant({ resource: 'post:1', form: 'post-form', children: postForm() }), { styled: true });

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

test('reasoning is off by default and can be turned on', async ({ page }) => {
    await loadController(page, 'assistant', assistant({ resource: 'post:1', form: 'post-form', children: postForm() }), { styled: true });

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
