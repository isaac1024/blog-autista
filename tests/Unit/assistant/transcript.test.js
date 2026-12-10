import assert from 'node:assert/strict';
import { test } from 'node:test';
import { HISTORY, LIMIT, MESSAGE_LIMIT, history, restored, stored, withMessage } from '../../../assets/assistant/transcript.js';

const user = (text) => ({ role: 'user', text });

test('keeps the last turns and drops the oldest when the conversation is full', () => {
    const messages = Array.from({ length: LIMIT }, (_, index) => user(String(index)));

    const next = withMessage(messages, user('new'));

    assert.equal(next.length, LIMIT);
    assert.equal(next[0].text, '1');
    assert.equal(next.at(-1)?.text, 'new');
    assert.equal(messages.length, LIMIT);
});

test('sends only the latest turns, with their words and no actions', () => {
    const messages = Array.from({ length: HISTORY + 2 }, (_, index) => ({
        role: index % 2 === 0 ? 'user' : 'assistant',
        text: String(index),
        actions: [{ field: 'title', label: 'Option', value: 'Value' }],
        base: { title: 'Title', slug: 'slug', meta_description: '', section: '', author: '', tags: [], content: '{}' },
    }));

    const sent = history(messages);

    assert.equal(sent.length, HISTORY);
    assert.equal(sent[0].content, '2');
    assert.deepEqual(Object.keys(sent[0]), ['role', 'content']);
});

test('cuts a turn longer than the endpoint accepts and leaves a visible mark', () => {
    const sent = history([{ role: 'assistant', text: 'á'.repeat(MESSAGE_LIMIT + 1) }]);

    assert.equal(Array.from(sent[0].content).length, MESSAGE_LIMIT);
    assert.equal(sent[0].content.endsWith('[… mensaje recortado …]'), true);
});

test('keeps a turn of exactly the length the endpoint accepts', () => {
    const text = 'á'.repeat(MESSAGE_LIMIT);

    assert.equal(history([user(text)])[0].content, text);
});

test('keeps only the words and the role when the conversation is stored', () => {
    const messages = [{
        role: 'assistant',
        text: 'Hello',
        actions: [{ field: 'title', label: 'Option', value: 'Value' }],
        base: { title: 'Title', slug: 'slug', meta_description: '', section: '', author: '', tags: [], content: '{}' },
    }];

    assert.deepEqual(stored(messages), [{ role: 'assistant', text: 'Hello' }]);
});

test('reads back the turns of a stored conversation and drops anything else', () => {
    assert.deepEqual(restored([
        { role: 'user', text: 'Hello' },
        { role: 'assistant', text: 'Hi' },
        { role: 'system', text: 'No' },
        { role: 'user', text: '   ' },
        { role: 'user' },
        'no',
        null,
    ]), [
        { role: 'user', text: 'Hello' },
        { role: 'assistant', text: 'Hi' },
    ]);
});

test('reads back nothing when the stored value is not a conversation', () => {
    assert.deepEqual(restored(null), []);
    assert.deepEqual(restored({ role: 'user', text: 'Hello' }), []);
});
