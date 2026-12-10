import assert from 'node:assert/strict';
import test from 'node:test';
import { requestId } from '../../../assets/assistant/request_id.js';

const SHAPE = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

test('it asks the browser for its own UUID when it can', () => {
    const source = /** @type {Crypto} */ (/** @type {unknown} */ ({
        randomUUID: () => '6f9619ff-8b86-4d01-b42d-00cf4fc964ff',
    }));

    assert.equal(requestId(source), '6f9619ff-8b86-4d01-b42d-00cf4fc964ff');
});

test('it builds a version 4 UUID from the random bytes of an insecure page', () => {
    const source = /** @type {Crypto} */ (/** @type {unknown} */ ({
        getRandomValues: (bytes) => {
            for (let index = 0; index < bytes.length; ++index) {
                bytes[index] = index;
            }

            return bytes;
        },
    }));

    const id = requestId(source);
    assert.match(id, SHAPE);
    assert.equal(id, '00010203-0405-4607-8809-0a0b0c0d0e0f');
});

test('it still builds one when the browser has no random source at all', () => {
    const source = /** @type {Crypto} */ (/** @type {unknown} */ ({}));
    const id = requestId(source);

    assert.match(id, SHAPE);
});
