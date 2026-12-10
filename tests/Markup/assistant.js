/*
 * The markup of Shared:Assistant and the forms of the resources it edits,
 * with the attributes and targets its template and controller write, without
 * the classes and icons that only style it.
 */

export const LABELS = {
    send: 'Send',
    stop: 'Stop',
    thinking: 'Thinking',
    stopped: 'Stopped',
    error: 'Error',
    unavailable: 'Unavailable',
    rateLimited: 'Too many',
    modelChanged: 'The model {model} is no longer available; another one has been chosen.',
    confirmNewChat: 'Start a new conversation?',
    modelTraits: { tools: 'Tools', vision: 'Sees images', thinking: 'Reasoning' },
    modelIcons: { tools: '🛠', vision: '👁', thinking: '💭' },
    invalid: 'Invalid',
    session: 'Session',
    appliedField: 'Field applied',
    appliedContent: 'Content applied',
    stale: 'The text changed',
    apply: 'Apply',
    applied: 'Applied',
    prepared: 'Prepared',
    empty: 'Empty',
    reason: 'Why',
    before: 'Before',
    after: 'After',
    formatWarning: 'This change loses formatting or links.',
    undo: 'Undo',
    undone: 'Undone',
    undoStale: 'The text changed after applying.',
    selection: 'Only the selection ({count})',
    clearSelection: 'Clear selection',
    changes: 'Changes: {count}',
    warnings: {
        too_many: 'Too many',
        invalid: 'Invalid actions',
        one_content: 'One revision',
        no_resource: 'No resource',
        field: 'Field',
        content: 'Content',
        content_partial: 'Part of the content',
        reason: 'Reason',
        selection: 'Selection',
        no_vision: 'No vision',
        image: 'The image could not be attached',
    },
    title: 'Title',
    slug: 'Slug',
    metaDescription: 'Meta description',
    content: 'Content',
    name: 'Name',
    alt: 'Alternative text',
    summary: 'Summary',
    caption: 'Caption',
    bio: 'Biography',
};

const escapes = (value) => value.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');

/**
 * The panel and its button, the root the controller watches, with the form of
 * the resource inside it and, when given, the turns already in storage.
 *
 * @param {{resource?: string, form?: string, labels?: Record<string, string>, children?: string}} [options]
 */
export const assistant = ({ resource = '', form = '', labels = LABELS, children = '' } = {}) => `
<div data-controller="assistant">
    <button type="button" data-assistant-target="toggle" data-action="assistant#toggle" aria-controls="assistant-panel" aria-expanded="false">Assistant</button>
    <div data-assistant-target="backdrop" data-action="click->assistant#closePanel" class="hidden"></div>
    <aside id="assistant-panel" data-assistant-target="panel" data-assistant-endpoint="/assistant/chat" data-assistant-csrf="csrf-token" data-assistant-resource="${escapes(resource)}" data-assistant-form="${escapes(form)}" data-assistant-models="/assistant/models" data-assistant-cancel="/assistant/cancel" data-assistant-cancel-token="cancel-token" data-assistant-labels="${escapes(JSON.stringify(labels))}" class="hidden">
        <div data-assistant-target="resizer" data-action="pointerdown->assistant#startResize keydown->assistant#resizeKey" role="separator" aria-orientation="vertical" aria-label="Resize" aria-valuemin="18" aria-valuemax="40" aria-valuenow="24" tabindex="0"></div>
        <button type="button" data-action="assistant#newChat">New conversation</button>
        <button type="button" data-action="click->assistant#closePanel">Close</button>
        <div data-assistant-target="scroll">
            <div data-assistant-target="empty">
                <p>Ask what you like.</p>
                <button type="button" data-action="assistant#useSuggestion" data-assistant-prompt="Review this text.">Review</button>
            </div>
            <ol data-assistant-target="messages"></ol>
            <p role="status" data-assistant-target="status"></p>
        </div>
        <form data-action="assistant#send">
            <div data-assistant-target="selection" hidden><span data-assistant-target="selectionText"></span><button type="button" data-action="assistant#clearSelection">Clear selection</button></div>
            <select data-assistant-target="model" data-action="change->assistant#changeModel"><option value="old-model">old-model</option></select>
            <textarea data-assistant-target="input" data-action="keydown->assistant#sendOnEnter" maxlength="4000"></textarea>
            <label><input type="checkbox" data-assistant-target="thinking"> Reasoning</label>
            <button type="submit" data-assistant-target="send">Send</button>
            <button type="button" data-assistant-target="stop" data-action="assistant#stop" hidden>Stop</button>
        </form>
    </aside>
    ${children}
</div>`;

/**
 * The form of a post editor, with the fields the panel reads and the editor
 * the panel asks to replace its text.
 *
 * @param {{title?: string, slug?: string, meta?: string, section?: string, author?: string, tags?: string[], content?: string}} [values]
 */
export const postForm = ({
    title = 'Un título',
    slug = 'un-titulo',
    meta = 'Una descripción',
    section = 'Vida diaria',
    author = 'Isaac',
    tags = ['Autismo'],
    content = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Hola"}]}]}',
} = {}) => `
<form id="post-form">
    <textarea name="title">${escapes(title)}</textarea>
    <input name="slug" value="${escapes(slug)}">
    <textarea name="meta_description">${escapes(meta)}</textarea>
    <select name="section"><option value="section-1" selected>${escapes(section)}</option></select>
    <select name="author"><option value="author-1" selected>${escapes(author)}</option></select>
    <ul>
${tags.map((tag) => `        <li><input type="hidden" name="tags[]" value="${escapes(tag)}"><span data-field="name">${escapes(tag)}</span></li>`).join('\n')}
    </ul>
    <div data-controller="rich-text-editor">
        <input type="hidden" name="content" value="${escapes(content)}" data-rich-text-editor-target="input">
    </div>
</form>`;

/**
 * The form of a page editor.
 *
 * @param {{title?: string, slug?: string, meta?: string, content?: string}} [values]
 */
export const pageForm = ({
    title = 'Una página',
    slug = 'una-pagina',
    meta = 'Una descripción',
    content = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Hola"}]}]}',
} = {}) => `
<form id="page-form">
    <textarea name="title">${escapes(title)}</textarea>
    <input name="slug" value="${escapes(slug)}">
    <textarea name="meta_description">${escapes(meta)}</textarea>
    <div data-controller="rich-text-editor">
        <input type="hidden" name="content" value="${escapes(content)}" data-rich-text-editor-target="input">
    </div>
</form>`;

/**
 * The form of an image editor.
 *
 * @param {{alt?: string, caption?: string}} [values]
 */
export const imageForm = ({
    alt = 'Una imagen de un gato',
    caption = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"El gato en el sofá"}]}]}',
} = {}) => `
<form id="image-form">
    <textarea name="alt">${escapes(alt)}</textarea>
    <div data-controller="rich-text-editor">
        <input type="hidden" name="caption" value="${escapes(caption)}" data-rich-text-editor-target="input">
    </div>
</form>`;

/**
 * The form of an author editor.
 *
 * @param {{name?: string, slug?: string, meta?: string, bio?: string}} [values]
 */
export const authorForm = ({
    name = 'Isaac',
    slug = 'isaac',
    meta = 'Una descripción',
    bio = '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Escribo sobre autismo."}]}]}',
} = {}) => `
<form id="author-form">
    <textarea name="name">${escapes(name)}</textarea>
    <input name="slug" value="${escapes(slug)}">
    <textarea name="meta_description">${escapes(meta)}</textarea>
    <div data-controller="rich-text-editor">
        <input type="hidden" name="bio" value="${escapes(bio)}" data-rich-text-editor-target="input">
    </div>
</form>`;

/**
 * The form of a term editor, a section or a tag.
 *
 * @param {{name?: string, slug?: string, meta?: string}} [values]
 */
export const termForm = ({
    name = 'Vida diaria',
    slug = 'vida-diaria',
    meta = 'Una descripción',
} = {}) => `
<form id="term-form">
    <textarea name="name">${escapes(name)}</textarea>
    <input name="slug" value="${escapes(slug)}">
    <textarea name="meta_description">${escapes(meta)}</textarea>
</form>`;

/**
 * The form of an external resource editor.
 *
 * @param {{title?: string, summary?: string, url?: string, language?: string}} [values]
 */
export const externalForm = ({
    title = 'Un artículo externo',
    summary = 'Un resumen',
    url = 'https://example.com/article',
    language = 'Español',
} = {}) => `
<form id="external-form">
    <textarea name="title">${escapes(title)}</textarea>
    <textarea name="summary">${escapes(summary)}</textarea>
    <input name="url" type="url" value="${escapes(url)}">
    <select name="language"><option value="es" selected>${escapes(language)}</option></select>
</form>`;

export const FORMS = {
    'post-form': postForm,
    'page-form': pageForm,
    'image-form': imageForm,
    'author-form': authorForm,
    'term-form': termForm,
    'external-form': externalForm,
};
