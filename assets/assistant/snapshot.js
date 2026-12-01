/**
 * @typedef {import('./transcript.js').Snapshot} Snapshot
 */

/**
 * The value of a field of the form, or nothing when it has none.
 *
 * @param {HTMLFormElement} form
 * @param {string} name
 * @returns {string}
 */
const value = (form, name) => {
    const field = form.elements.namedItem(name);

    return field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement
        ? field.value
        : '';
};

/**
 * What a select shows for the option chosen, which names the section, the
 * author or the language as the editor reads them.
 *
 * @param {HTMLFormElement} form
 * @param {string} name
 * @returns {string}
 */
const chosen = (form, name) => {
    const field = form.elements.namedItem(name);

    return field instanceof HTMLSelectElement ? (field.selectedOptions[0]?.textContent ?? '').trim() : value(form, name);
};

/**
 * The names of the tags the form holds, in order.
 *
 * @param {HTMLFormElement} form
 * @returns {string[]}
 */
const tags = (form) => [...form.querySelectorAll('input[name="tags[]"]')].map((field) => {
    const name = field.closest('li')?.querySelector('[data-field="name"]')?.textContent?.trim();

    return name ?? (field instanceof HTMLInputElement ? field.value : '');
});

/**
 * The fields the kind of resource has no use for, which the endpoint filters
 * out anyway.
 */
const IGNORED = new Set(['_token']);

/**
 * Whether a field of the form posts its own value as a whole one: the hidden
 * input of a rich text editor holds a document, which is sent apart.
 *
 * @param {Element} element
 * @returns {element is HTMLInputElement}
 */
const isDocument = (element) => element instanceof HTMLInputElement
    && element.type === 'hidden'
    && element.dataset.richTextEditorTarget === 'input';

/**
 * What the panel sends about the resource in front of the editor: every field
 * of its form, as it is now, saved or not, and the documents the editors hold.
 * The endpoint keeps only those the kind of resource has, so the form itself
 * says what the kind is made of.
 *
 * @param {HTMLFormElement} form
 * @returns {Snapshot}
 */
export const snapshot = (form) => {
    /** @type {Record<string, string>} */
    const fields = {};
    /** @type {Record<string, string>} */
    const contents = {};

    for (const element of form.elements) {
        if (!(element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement || element instanceof HTMLSelectElement)) {
            continue;
        }

        const name = element.name;

        if (name === '' || IGNORED.has(name) || name.endsWith('[]')) {
            continue;
        }

        if (isDocument(element)) {
            contents[name] = element.value;
            continue;
        }

        if (element instanceof HTMLInputElement && ['file', 'submit', 'button', 'reset', 'checkbox', 'radio', 'hidden'].includes(element.type)) {
            continue;
        }

        fields[name] = chosen(form, name);
    }

    return { fields, tags: tags(form), contents };
};
