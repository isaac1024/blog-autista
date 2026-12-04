/**
 * @typedef {{field: string, texts: number[]}} Selection
 * @typedef {Record<string, unknown>} TiptapNode
 */

/**
 * How many editable text units a Tiptap block contributes, in the same order
 * the server numbers them with ContentUnits.
 *
 * @param {TiptapNode} block
 * @returns {number}
 */
const unitsIn = (block) => {
    const rawChildren = Array.isArray(block.content) ? block.content : [];
    const children = rawChildren.filter((child) => typeof child === 'object' && child !== null);

    switch (block.type) {
        case 'paragraph':
        case 'heading':
            return 1;
        case 'blockquote':
        case 'callout':
            return children.filter((child) => child.type === 'paragraph').length;
        case 'bulletList':
        case 'orderedList':
            return children.filter((child) => child.type === 'listItem').length;
        case 'table':
            return children.reduce((count, row) => count + (row.type === 'tableRow' && Array.isArray(row.content) ? row.content.length : 0), 0);
        default:
            return 0;
    }
};

/**
 * The unit numbers of the selected top-level blocks. A whole list selects
 * its items; a whole table selects its cells.
 *
 * @param {string} content the Tiptap document of the editor
 * @param {number[]} blocks the top-level blocks the browser selection touches
 * @returns {number[]}
 */
export const indexesOf = (content, blocks) => {
    /** @type {unknown} */
    let parsed;

    try {
        parsed = JSON.parse(content);
    } catch {
        return [];
    }

    if (typeof parsed !== 'object' || parsed === null) {
        return [];
    }

    const document = /** @type {{content?: unknown}} */ (parsed);

    if (!Array.isArray(document.content)) {
        return [];
    }

    const selected = new Set(blocks);
    /** @type {number[]} */
    const indexes = [];
    let index = 0;

    for (const [position, raw] of document.content.entries()) {
        if (typeof raw !== 'object' || raw === null) {
            continue;
        }

        const block = /** @type {TiptapNode} */ (raw);
        const count = unitsIn(block);

        if (selected.has(position)) {
            for (let unit = 0; unit < count; ++unit) {
                indexes.push(index + unit);
            }
        }

        index += count;
    }

    return indexes;
};

/**
 * The blocks of the rich text editor the browser selection touches, if it is
 * inside the form. The panel keeps it even after the focus moves to its input.
 *
 * @param {Window} window
 * @param {HTMLFormElement} form
 * @returns {Selection|null}
 */
export const selectionOf = (window, form) => {
    const selection = window.getSelection?.();

    if (selection === null || selection === undefined || selection.rangeCount === 0 || selection.isCollapsed) {
        return null;
    }

    const range = selection.getRangeAt(0);
    const node = range.commonAncestorContainer;
    const element = node.nodeType === Node.ELEMENT_NODE ? /** @type {Element} */ (node) : node.parentElement;

    if (element === null) {
        return null;
    }

    const editor = element.closest('[data-controller~="rich-text-editor"]');

    if (!(editor instanceof HTMLElement) || !form.contains(editor)) {
        return null;
    }

    const input = editor.querySelector('input[data-rich-text-editor-target="input"][name]');

    if (!(input instanceof HTMLInputElement) || input.name === '') {
        return null;
    }

    const canvas = editor.querySelector('[data-rich-text-editor-target="editor"]');

    if (!(canvas instanceof HTMLElement)) {
        return null;
    }

    const surface = canvas.querySelector('.ProseMirror');
    const blocks = [...(surface instanceof HTMLElement ? surface : canvas).children]
        .map((child, index) => range.intersectsNode(child) ? index : -1)
        .filter((index) => index >= 0);
    const texts = indexesOf(input.value, blocks);

    return texts.length === 0 ? null : { field: input.name, texts };
};
