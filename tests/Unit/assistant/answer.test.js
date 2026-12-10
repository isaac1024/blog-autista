import assert from 'node:assert/strict';
import { test } from 'node:test';
import { answerOf } from '../../../assets/assistant/answer.js';

test('reads the words, the actions and the warnings of an answer', () => {
    assert.deepEqual(answerOf({
        reply: '  Hello.  ',
        actions: [{ field: 'title', kind: 'field', label: 'Option', value: 'Value' }],
        warnings: ['  field  ', 'content'],
    }), {
        reply: 'Hello.',
        actions: [{ field: 'title', kind: 'field', label: 'Option', reason: '', value: 'Value' }],
        warnings: ['field', 'content'],
    });
});

test('keeps the kind of a content action', () => {
    const actions = answerOf({
        reply: 'Hello.',
        actions: [{ field: 'caption', kind: 'content', label: 'Caption', value: '{}' }],
        warnings: [],
    })?.actions;

    assert.deepEqual(actions, [{ field: 'caption', kind: 'content', label: 'Caption', reason: '', value: '{}' }]);
});

test('keeps the reason, the previous value and the changes of an action', () => {
    assert.deepEqual(answerOf({
        reply: 'Hello.',
        actions: [{
            field: 'title',
            kind: 'field',
            label: 'Review',
            reason: '  It is clearer.  ',
            value: 'New title',
            previous: 'Old title',
        }, {
            field: 'content',
            kind: 'content',
            label: 'Review',
            reason: 'It reads better.',
            value: '{}',
            changes: [{ text: 0, before: 'Before', after: 'After', reason: 'Clearer.', losesFormatting: true }],
        }],
        warnings: ['  ', ' field ', 'content'],
    })?.actions, [{
        field: 'title',
        kind: 'field',
        label: 'Review',
        reason: 'It is clearer.',
        value: 'New title',
        previous: 'Old title',
    }, {
        field: 'content',
        kind: 'content',
        label: 'Review',
        reason: 'It reads better.',
        value: '{}',
        changes: [{ text: 0, before: 'Before', after: 'After', reason: 'Clearer.', losesFormatting: true }],
    }]);
});

test('rejects an action whose kind, label or value is not what the panel writes', () => {
    const action = { field: 'title', kind: 'field', label: 'Review', value: 'New title' };
    const invalid = [
        { ...action, field: 1 },
        { ...action, kind: 'other' },
        { ...action, label: 1 },
        { ...action, value: 1 },
        { ...action, reason: 1 },
        { ...action, previous: 1 },
        { ...action, changes: {} },
        { ...action, changes: [{ text: 0, before: 'Before', after: 'After', reason: 'Clearer.' }] },
        { ...action, changes: [{ text: 0, before: 'Before', after: 'After', reason: 'Clearer.', losesFormatting: true }, { text: 0 }] },
    ];

    for (const candidate of invalid) {
        assert.equal(answerOf({ reply: 'Hello.', actions: [candidate], warnings: [] }), null);
    }
});

test('rejects a change whose fields do not have the shape of a change', () => {
    const change = { text: 0, before: 'Before', after: 'After', reason: 'Clearer.', losesFormatting: true };
    const action = { field: 'content', kind: 'content', label: 'Review', value: '{}', changes: [change] };
    const invalid = [
        { ...change, text: '0' },
        { ...change, before: 1 },
        { ...change, after: 1 },
        { ...change, reason: 1 },
        { ...change, losesFormatting: 'yes' },
    ];

    for (const candidate of invalid) {
        assert.equal(answerOf({ reply: 'Hello.', actions: [{ ...action, changes: [candidate] }], warnings: [] }), null);
    }
});

test('rejects the whole answer when an action or a change is not one', () => {
    assert.equal(answerOf({
        reply: 'Hello.',
        actions: [
            { field: 'title', kind: 'field', label: 'Option', value: 'Value' },
            { field: 'title', kind: 'field' },
        ],
        warnings: [],
    }), null);
    assert.equal(answerOf({
        reply: 'Hello.',
        actions: [{ field: 'content', kind: 'content', label: 'Review', value: '{}', changes: [{ text: 0 }] }],
        warnings: [],
    }), null);
});

test('rejects a response that does not follow the contract', () => {
    assert.equal(answerOf(null), null);
    assert.equal(answerOf('Hello.'), null);
    assert.equal(answerOf({}), null);
    assert.equal(answerOf({ reply: 'Hello.', warnings: [] }), null);
    assert.equal(answerOf({ reply: 'Hello.', actions: [] }), null);
    assert.equal(answerOf({ actions: [], warnings: [] }), null);
    assert.equal(answerOf({ reply: 1, actions: [], warnings: [] }), null);
    assert.equal(answerOf({ reply: 'Hello.', actions: {}, warnings: [] }), null);
    assert.equal(answerOf({ reply: 'Hello.', actions: [], warnings: 'field' }), null);
    assert.equal(answerOf({ reply: 'Hello.', actions: [], warnings: [1] }), null);
});
