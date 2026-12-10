/**
 * A version 4 UUID for the cancellation protocol. `randomUUID` exists only in
 * secure contexts, so the CMS still names its requests when served over plain
 * HTTP on a local network, where the browser hides it.
 *
 * @param {Crypto} [source]
 * @returns {string}
 */
export const requestId = (source = globalThis.crypto) => {
    if (typeof source?.randomUUID === 'function') {
        return source.randomUUID();
    }

    const bytes = new Uint8Array(16);

    if (typeof source?.getRandomValues === 'function') {
        source.getRandomValues(bytes);
    } else {
        for (let index = 0; index < bytes.length; ++index) {
            bytes[index] = Math.floor(Math.random() * 256);
        }
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    return [...bytes].map((byte, index) => {
        const hex = byte.toString(16).padStart(2, '0');

        return [4, 6, 8, 10].includes(index) ? `-${hex}` : hex;
    }).join('');
};
