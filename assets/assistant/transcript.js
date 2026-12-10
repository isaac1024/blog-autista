/**
 * @typedef {'user'|'assistant'} Role
 * @typedef {{field: string, kind: 'field'|'content', label: string, value: string}} Action
 * @typedef {{fields: Record<string, string>, tags: string[], contents: Record<string, string>}} Snapshot
 * @typedef {{role: Role, text: string, actions?: Action[], base?: null|Snapshot, element?: HTMLLIElement}} Message
 */

/** The turns sent to the model: enough to keep the thread, few enough to keep the request small. */
export const HISTORY = 12;

/** The turns kept in the panel: older ones are dropped. */
export const LIMIT = 40;

/** The longest text one turn may carry to the endpoint, as it accepts 8000 characters. */
export const MESSAGE_LIMIT = 8000;

const CUT = '\n[… mensaje recortado …]';

/**
 * The conversation with one more turn, the oldest dropped when it is full.
 *
 * @param {Message[]} messages
 * @param {Message} message
 * @returns {Message[]}
 */
export const withMessage = (messages, message) => [...messages, message].slice(-LIMIT);

/**
 * The turns the endpoint receives, without the actions or the snapshot they
 * were prepared against.
 *
 * @param {Message[]} messages
 * @returns {{role: Role, content: string}[]}
 */
export const history = (messages) => messages.slice(-HISTORY).map(({ role, text }) => ({ role, content: shorten(text) }));

/**
 * A turn as the endpoint accepts it, cut with a visible mark: an answer of
 * the model may be longer than the 8000 characters a message may carry, and
 * it must not block every turn after it.
 *
 * @param {string} text
 * @returns {string}
 */
const shorten = (text) => {
    const characters = Array.from(text);

    if (characters.length <= MESSAGE_LIMIT) {
        return text;
    }

    return characters.slice(0, MESSAGE_LIMIT - Array.from(CUT).length).join('') + CUT;
};

/**
 * The conversation as it is kept: words alone, never the actions, which
 * would be applied to a text that may have changed.
 *
 * @param {Message[]} messages
 * @returns {{role: Role, text: string}[]}
 */
export const stored = (messages) => messages.map(({ role, text }) => ({ role, text }));

/**
 * The conversation read back, keeping only what was a turn of one of the two.
 *
 * @param {unknown} value
 * @returns {Message[]}
 */
export const restored = (value) => {
    if (!Array.isArray(value)) {
        return [];
    }

    /** @type {Message[]} */
    const messages = [];

    for (const item of value) {
        if (typeof item !== 'object' || item === null) {
            continue;
        }

        const record = /** @type {Record<string, unknown>} */ (item);
        const role = record.role === 'user' || record.role === 'assistant' ? record.role : null;

        if (role === null || typeof record.text !== 'string' || record.text.trim() === '') {
            continue;
        }

        messages.push({ role, text: record.text });
    }

    return messages;
};
