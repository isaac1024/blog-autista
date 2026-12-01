import assert from 'node:assert/strict';
import { test } from 'node:test';
import { forget, load, save } from '../../../assets/assistant/storage.js';

const memory = () => {
    const values = new Map();

    return {
        values,
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => { values.set(key, String(value)); },
        removeItem: (key) => { values.delete(key); },
    };
};

test('keeps a conversation under its key and reads it back', () => {
    const storage = memory();
    const messages = [{ role: 'user', text: 'Hello' }];

    save(storage, 'assistant:general', messages);

    assert.deepEqual(load(storage, 'assistant:general'), messages);
});

test('keeps the width of the panel under its own key', () => {
    const storage = memory();

    save(storage, 'assistant:width', 30);

    assert.equal(load(storage, 'assistant:width'), 30);
});

test('reads nothing when there is nothing stored or it cannot be read', () => {
    const storage = memory();

    assert.equal(load(storage, 'assistant:general'), null);
    storage.setItem('assistant:general', '{');

    assert.equal(load(storage, 'assistant:general'), null);
});

test('forgets a conversation and survives a storage that refuses to work', () => {
    const storage = memory();
    save(storage, 'assistant:general', [{ role: 'user', text: 'Hello' }]);

    forget(storage, 'assistant:general');

    assert.equal(load(storage, 'assistant:general'), null);

    const broken = {
        getItem: () => { throw new Error('no'); },
        setItem: () => { throw new Error('no'); },
        removeItem: () => { throw new Error('no'); },
    };

    assert.deepEqual(load(broken, 'key'), null);
    assert.doesNotThrow(() => save(broken, 'key', []));
    assert.doesNotThrow(() => forget(broken, 'key'));
});
