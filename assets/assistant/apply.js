import { notifyForm } from '../shared/forms.js';

/**
 * Puts a value the model offered in the field of the form it is about, and
 * tells the form so its counters and previews catch up.
 *
 * @param {HTMLFormElement} form
 * @param {import('./answer.js').Action} action
 * @param {boolean} [focus] whether the field takes the focus once it has the value
 * @returns {boolean}
 */
export const applyField = (form, action, focus = true) => {
    const field = form.elements.namedItem(action.field);

    if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) {
        return false;
    }

    field.value = action.value;
    notifyForm(field);

    if (focus) {
        field.focus();
    }

    return true;
};

/**
 * Asks the rich text editor of the field to replace its document. The editor
 * writes the hidden input, tells the form itself and then confirms whether it
 * accepted the document, so the panel never announces a change it refused.
 *
 * @param {HTMLFormElement} form
 * @param {string} content the document of the editor, as JSON
 * @param {string} field the name of the hidden input of the editor
 * @param {boolean} [focus] whether the editor takes the focus once it has the document
 * @returns {boolean}
 */
export const applyContent = (form, content, field, focus = true) => {
    const input = form.elements.namedItem(field);
    const editor = input instanceof HTMLInputElement ? input.closest('[data-controller~="rich-text-editor"]') : null;

    if (!(editor instanceof HTMLElement)) {
        return false;
    }

    let applied = false;
    editor.dispatchEvent(new CustomEvent('rich-text:set-content', {
        detail: {
            content,
            focus,
            applied: (/** @type {boolean} */ result) => { applied = result; },
        },
        bubbles: true,
    }));

    return applied;
};
