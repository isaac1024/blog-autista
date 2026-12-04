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
    })?.actions;

    assert.deepEqual(actions, [{ field: 'caption', kind: 'content', label: 'Caption', reason: '', value: '{}' }]);
});

test('drops the actions that are not one', () => {
    assert.deepEqual(answerOf({
        reply: 'Hello.',
        actions: [
            { field: 'title', kind: 'field', label: 'Option', value: 'Value' },
            { field: 'title', kind: 'field' },
            { field: 'title', label: 'Option', value: 'Value' },
            null,
            'no',
        ],
    })?.actions, [{ field: 'title', kind: 'field', label: 'Option', reason: '', value: 'Value' }]);
});

test('keeps the reason, the previous value and the changes of an action', () => {
    assert.deepEqual(answerOf({
        reply: 'Hello.',
        actions: [{
            field: 'content',
            kind: 'content',
            label: 'Review',
            reason: 'It reads better.',
            value: '{}',
            changes: [{ text: 0, before: 'Before', after: 'After', reason: 'Clearer.', losesFormatting: true }],
        }],
    })?.actions, [{
        field: 'content',
        kind: 'content',
        label: 'Review',
        reason: 'It reads better.',
        value: '{}',
        changes: [{ text: 0, before: 'Before', after: 'After', reason: 'Clearer.', losesFormatting: true }],
    }]);
});

test('answers nothing when the value is not an answer', () => {
    assert.equal(answerOf(null), null);
    assert.equal(answerOf('Hello.'), null);
    assert.deepEqual(answerOf({}), { reply: '', actions: [], warnings: [] });
});
