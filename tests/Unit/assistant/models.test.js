import assert from 'node:assert/strict';
import { test } from 'node:test';
import { MODEL_KEY, chosenModel, modelLabel, modelsFrom, modelsOf, refusesModel } from '../../../assets/assistant/models.js';

const answered = (body, { ok = true, type = 'application/json' } = {}) => ({
    ok,
    headers: { get: () => type },
    json: async () => body,
});

test('reads the models of the list the endpoint answers, each with what it can do', () => {
    const models = [{ name: 'glm-5.4', capabilities: ['completion', 'tools', 'vision'] }];

    assert.deepEqual(modelsOf(models), models);
    assert.deepEqual(modelsOf([
        { name: 'glm-5.4', capabilities: 'vision' },
        { name: 'gpt-oss:20b', capabilities: ['tools', 3, null] },
        { name: '', capabilities: ['tools'] },
        { capabilities: ['tools'] },
        'gpt-oss:120b',
        null,
    ]), [{ name: 'glm-5.4', capabilities: [] }, { name: 'gpt-oss:20b', capabilities: ['tools'] }]);
    assert.deepEqual(modelsOf({ models }), []);
    assert.deepEqual(modelsOf(['glm-5.4']), []);
    assert.deepEqual(modelsOf(null), []);
});

test('names a model after what it can do, with the icons of the panel', () => {
    const icons = { tools: '🛠', vision: '👁', thinking: '💭' };

    assert.equal(modelLabel({ name: 'glm-5.4', capabilities: ['completion', 'tools', 'vision'] }, icons), 'glm-5.4 🛠 👁');
    assert.equal(modelLabel({ name: 'gpt-oss:20b', capabilities: ['tools'] }, icons), 'gpt-oss:20b 🛠');
    assert.equal(modelLabel({ name: 'beam', capabilities: [] }, icons), 'beam');
    assert.equal(modelLabel({ name: 'beam', capabilities: ['embeddings'] }, icons), 'beam');
});

test('chooses the model the browser keeps while the list has it, and the first otherwise', () => {
    const models = [{ name: 'glm-5.4', capabilities: [] }, { name: 'gpt-oss:20b', capabilities: [] }];

    assert.equal(chosenModel(models, 'gpt-oss:20b'), 'gpt-oss:20b');
    assert.equal(chosenModel(models, 'deepseek-v4.1-flash'), 'glm-5.4');
    assert.equal(chosenModel(models, null), 'glm-5.4');
    assert.equal(chosenModel(models, models[1]), 'glm-5.4');
    assert.equal(chosenModel([], 'glm-5.4'), '');
});

test('knows when the chat was refused because of its model', () => {
    assert.equal(refusesModel({ error: 'unknown_model' }), true);
    assert.equal(refusesModel({ error: 'unavailable' }), false);
    assert.equal(refusesModel([{ name: 'glm-5.4' }]), false);
    assert.equal(refusesModel(null), false);
    assert.equal(refusesModel('unknown_model'), false);
});

test('asks the endpoint for its models', async () => {
    const asked = [];
    const model = { name: 'glm-5.4', capabilities: ['tools'] };

    assert.deepEqual(await modelsFrom('/assistant/models', async (url, options) => {
        asked.push([url, options]);

        return answered([model]);
    }), [model]);
    assert.deepEqual(asked, [['/assistant/models', { headers: { Accept: 'application/json' } }]]);
});

test('answers null when the endpoint does not answer a list', async () => {
    assert.equal(await modelsFrom('/assistant/models', async () => answered({ error: 'unavailable' }, { ok: false })), null);
    assert.equal(await modelsFrom('/assistant/models', async () => answered([{ name: 'glm-5.4' }], { ok: false })), null);
    assert.equal(await modelsFrom('/assistant/models', async () => answered([{ name: 'glm-5.4' }], { type: 'text/html' })), null);
    assert.equal(await modelsFrom('/assistant/models', async () => { throw new TypeError('Failed to fetch'); }), null);
});

test('binds the request to the signal of its owner', async () => {
    const controller = new AbortController();
    /** @type {RequestInit|undefined} */
    let sent;

    await modelsFrom('/assistant/models', async (url, options) => {
        sent = options;

        return answered([]);
    }, controller.signal);

    assert.equal(sent.signal, controller.signal);
});

test('keeps the model apart from the width and the conversations', () => {
    assert.equal(MODEL_KEY, 'assistant:model');
});
