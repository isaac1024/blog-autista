import { notifyForm } from '../shared/forms.js';

/**
 * Puts a value the model offered in the field of the form it is about, and
 * tells the form so its counters and previews catch up.
 *
 * @param {HTMLFormElement} form
 * @param {import('./answer.js').Action} action
 * @returns {boolean}
 */
export const applyField = (form, action) => {
    const field = form.elements.namedItem(action.field);

    if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) {
        return false;
    }

    field.value = action.value;
    notifyForm(field);
    field.focus();

    return true;
};

/**
 * Asks the rich text editor of the field to replace its document. The editor
 * writes the hidden input and tells the form itself, so the panel only
 * announces what happened.
 *
 * @param {HTMLFormElement} form
 * @param {string} content the document of the editor, as JSON
 * @param {string} field the name of the hidden input of the editor
 * @returns {boolean}
 */
export const applyContent = (form, content, field) => {
    const input = form.elements.namedItem(field);
    const editor = input instanceof HTMLInputElement ? input.closest('[data-controller~="rich-text-editor"]') : null;

    if (!(editor instanceof HTMLElement)) {
        return false;
    }

    editor.dispatchEvent(new CustomEvent('rich-text:set-content', { detail: { content }, bubbles: true }));

    return true;
};
