/**
 * The conversation of one resource, kept in the browser of the editor alone:
 * it goes away with the tab and never reaches another device.
 *
 * @param {Storage} storage
 * @param {string} key
 * @returns {unknown}
 */
export const load = (storage, key) => {
    try {
        const value = storage.getItem(key);

        return value === null ? null : JSON.parse(value);
    } catch {
        return null;
    }
};

/**
 * @param {Storage} storage
 * @param {string} key
 * @param {unknown} messages
 */
export const save = (storage, key, messages) => {
    try {
        storage.setItem(key, JSON.stringify(messages));
    } catch {
        // A browser that refuses to store keeps the conversation in memory.
    }
};

/**
 * @param {Storage} storage
 * @param {string} key
 */
export const forget = (storage, key) => {
    try {
        storage.removeItem(key);
    } catch {
        // Nothing to forget when nothing could be stored.
    }
};
