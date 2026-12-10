import { Controller } from '@hotwired/stimulus';
import { answerOf } from '../assistant/answer.js';
import { applyContent, applyField } from '../assistant/apply.js';
import { requestId } from '../assistant/request_id.js';
import { selectionOf } from '../assistant/selection.js';
import { snapshot } from '../assistant/snapshot.js';
import { forget, load, save } from '../assistant/storage.js';
import { MODEL_KEY, chosenModel, modelLabel, modelsFrom, refusesModel } from '../assistant/models.js';
import { history, restored, stored, withMessage } from '../assistant/transcript.js';
import { LatestRequest } from '../shared/latest_request.js';

/**
 * @typedef {import('../assistant/transcript.js').Message} Message
 * @typedef {import('../assistant/transcript.js').Snapshot} Snapshot
 * @typedef {import('../assistant/answer.js').Action & {button?: HTMLButtonElement, card?: HTMLElement, undo?: HTMLButtonElement, applied?: boolean, undoValue?: string}} Action
 */

/**
 * @typedef {object} Labels
 * @property {string} send
 * @property {string} stop
 * @property {string} thinking
 * @property {string} stopped
 * @property {string} error
 * @property {string} unavailable
 * @property {string} rateLimited
 * @property {string} modelChanged
 * @property {Record<string, string>} modelIcons
 * @property {string} invalid
 * @property {string} session
 * @property {string} appliedField
 * @property {string} appliedContent
 * @property {string} stale
 * @property {string} apply
 * @property {string} applied
 * @property {string} prepared
 * @property {string} empty
 * @property {string} reason
 * @property {string} before
 * @property {string} after
 * @property {string} formatWarning
 * @property {string} undo
 * @property {string} undone
 * @property {string} undoStale
 * @property {string} selection
 * @property {string} clearSelection
 * @property {string} changes
 * @property {string} confirmNewChat
 * @property {Record<string, string>} warnings
 * @property {string} title
 * @property {string} slug
 * @property {string} metaDescription
 * @property {string} content
 * @property {string} name
 * @property {string} alt
 * @property {string} summary
 * @property {string} caption
 * @property {string} bio
 * @property {string} resize
 */

/**
 * @typedef {object} Properties
 * @property {HTMLElement} panelTarget
 * @property {HTMLElement} resizerTarget
 * @property {HTMLElement} backdropTarget
 * @property {HTMLElement} emptyTarget
 * @property {HTMLOListElement} messagesTarget
 * @property {HTMLElement} scrollTarget
 * @property {HTMLTextAreaElement} inputTarget
 * @property {HTMLButtonElement} sendTarget
 * @property {HTMLButtonElement} stopTarget
 * @property {HTMLInputElement} thinkingTarget
 * @property {HTMLSelectElement} modelTarget
 * @property {HTMLElement} statusTarget
 * @property {HTMLElement} selectionTarget
 * @property {HTMLElement} selectionTextTarget
 * @property {HTMLButtonElement[]} toggleTargets
 * @property {Labels} labels
 * @property {string} endpoint
 * @property {string} modelsEndpoint
 * @property {string} cancelEndpoint
 * @property {string} cancelToken
 * @property {string} model the model chosen in the panel, '' while there is none
 * @property {'loading'|'ready'|'empty'|'unavailable'} modelsState
 * @property {Promise<import('../assistant/models.js').Model[]>|null} modelsPromise
 * @property {AbortController} owner
 * @property {LatestRequest} modelRequests
 * @property {boolean} waiting
 * @property {boolean} starting
 * @property {string} csrf
 * @property {string} resource
 * @property {string} formId
 * @property {string} key
 * @property {Message[]} messages
 * @property {AbortController|null} pending
 * @property {string} pendingRequestId
 * @property {Message|null} pendingMessage
 * @property {string} pendingText
 * @property {{field: string, texts: number[]}|null} selection
 * @property {() => void} onSelectionChange
 * @property {number} turn
 * @property {HTMLElement|null} openedFrom
 * @property {HTMLElement[]} inerted
 * @property {boolean} modal
 * @property {(event: KeyboardEvent) => void} onKeydown
 * @property {() => void} onPageHide
 * @property {(event: KeyboardEvent) => void} onDrawerKeydown
 * @property {MediaQueryList|null} viewport
 * @property {() => void} onViewportChange
 * @property {number} width
 * @property {{x: number, width: number}|null} resizing
 * @property {(event: PointerEvent) => void} onResize
 * @property {() => void} stopResize
 */

const BaseController = /** @type {import('./controller_types.js').ControllerWith<Properties>} */ (Controller);

/** The widths the panel snaps to, in rem; their classes are generated in app.css. */
const WIDTHS = [18, 20, 22, 24, 26, 28, 30, 32, 34, 36, 38, 40];
const WIDTH_KEY = 'assistant:width';
const DEFAULT_WIDTH = 24;

/*
 * The assistant panel of the CMS: a conversation about the resource the
 * editor has in front of them, or about the blog when there is none. It
 * talks to the endpoint with the fields and the document of the form as they
 * are, saved or not, and applies the changes the editor chooses, never
 * saving anything itself.
 */
export default class extends BaseController {
    static targets = ['panel', 'resizer', 'backdrop', 'empty', 'messages', 'scroll', 'selection', 'selectionText', 'input', 'send', 'stop', 'thinking', 'model', 'status', 'toggle'];

    connect() {
        const data = this.panelTarget.dataset;

        this.endpoint = data.assistantEndpoint ?? '';
        this.modelsEndpoint = data.assistantModels ?? '';
        this.cancelEndpoint = data.assistantCancel ?? '';
        this.cancelToken = data.assistantCancelToken ?? '';
        this.model = '';
        this.csrf = data.assistantCsrf ?? '';
        this.resource = data.assistantResource ?? '';
        this.formId = data.assistantForm ?? '';
        this.labels = /** @type {Labels} */ (JSON.parse(data.assistantLabels ?? '{}'));
        const width = load(window.localStorage, WIDTH_KEY);
        this.width = typeof width === 'number' && WIDTHS.includes(width) ? width : DEFAULT_WIDTH;
        this.setWidth(this.width);
        this.key = `assistant:${this.resource === '' ? 'general' : this.resource}`;
        this.messages = restored(load(window.sessionStorage, this.key));
        this.pending = null;
        this.pendingRequestId = '';
        this.pendingMessage = null;
        this.pendingText = '';
        // A reload during an answer leaves its question as the last turn:
        // it goes back to the box so it can be sent again.
        const unanswered = this.messages.at(-1);

        if (unanswered?.role === 'user') {
            this.messages = this.messages.slice(0, -1);
            this.pendingText = unanswered.text;
            this.inputTarget.value = unanswered.text;
        }

        this.selection = null;
        this.turn = 0;
        this.starting = false;
        this.waiting = false;
        this.openedFrom = null;
        this.inerted = [];
        this.modal = false;
        this.owner = new AbortController();
        this.modelRequests = new LatestRequest(this.owner.signal);
        this.viewport = window.matchMedia?.('(min-width: 1280px)') ?? null;
        this.viewport?.addEventListener('change', this.onViewportChange);
        this.modelsState = 'loading';
        this.modelsPromise = this.loadModels();
        this.renderAll();
        this.renderSelection();
        this.showIfWide();
        this.panelTarget.addEventListener('keydown', this.onKeydown);
        window.addEventListener('pagehide', this.onPageHide);
        document.addEventListener('selectionchange', this.onSelectionChange);
    }

    /**
     * Reads the models the provider offers and chooses the one the browser
     * keeps, or the first of the list when that one is gone.
     *
     * @returns {Promise<import('../assistant/models.js').Model[]>}
     */
    async loadModels() {
        const signal = this.modelRequests.next();
        const models = await modelsFrom(this.modelsEndpoint, fetch, signal);

        if (signal.aborted) {
            return [];
        }

        const select = this.modelTarget;
        select.replaceChildren();

        if (models === null) {
            this.modelsState = 'unavailable';
            this.model = '';
            select.disabled = true;
            this.syncComposer();

            return [];
        }

        for (const model of models) {
            const option = document.createElement('option');

            option.value = model.name;
            option.textContent = modelLabel(model, this.labels.modelIcons);
            select.append(option);
        }

        this.model = chosenModel(models, load(window.localStorage, MODEL_KEY));
        this.modelsState = models.length === 0 ? 'empty' : 'ready';
        select.disabled = this.modelsState !== 'ready';
        select.value = this.model;
        this.syncComposer();

        if (this.model !== '') {
            save(window.localStorage, MODEL_KEY, this.model);
        }

        return models;
    }

    /** The conversation stays: the next message goes to the model chosen. */
    changeModel() {
        this.model = this.modelTarget.value;
        save(window.localStorage, MODEL_KEY, this.model);
    }

    disconnect() {
        const pending = this.pending;
        this.cancelRequest(this.pendingRequestId);
        this.pendingRequestId = '';

        this.turn += 1;
        this.pending = null;
        pending?.abort();
        this.owner.abort();
        this.releaseDrawer();
        this.viewport?.removeEventListener('change', this.onViewportChange);
        window.removeEventListener('pagehide', this.onPageHide);
        document.removeEventListener('pointermove', this.onResize);
        document.removeEventListener('pointerup', this.stopResize);
        document.removeEventListener('selectionchange', this.onSelectionChange);
        this.panelTarget.removeEventListener('keydown', this.onKeydown);
    }

    /** The page is going away: finish the turn, also if it may come from the bfcache. */
    onPageHide = () => {
        this.stop();
    };

    /** @param {KeyboardEvent} event */
    onKeydown = (event) => {
        if (event.key === 'Escape') {
            this.closePanel();
        }
    };

    onSelectionChange = () => {
        const form = this.formElement();

        if (form === null) {
            return;
        }

        const selection = selectionOf(window, form);

        if (selection === null) {
            return;
        }

        this.selection = selection;
        this.renderSelection();
    };

    /** @param {Event} event */
    toggle(event) {
        event.preventDefault();

        if (this.isOpen()) {
            this.closePanel();
        } else {
            this.open(event.currentTarget instanceof HTMLElement ? event.currentTarget : null);
        }
    }

    /** @param {HTMLElement|null} [from] */
    open(from = null) {
        this.show();
        this.openedFrom = from;
        this.inputTarget.focus();
    }

    show() {
        this.panelTarget.classList.remove('hidden');
        this.panelTarget.classList.add('flex');
        this.backdropTarget.classList.remove('hidden');
        this.toggleTargets.forEach((toggle) => toggle.setAttribute('aria-expanded', 'true'));

        this.enterDrawer();
        this.scrollToEnd();
    }

    enterDrawer() {
        if (!this.drawer() || this.modal) {
            return;
        }

        this.modal = true;
        this.panelTarget.setAttribute('role', 'dialog');
        this.panelTarget.setAttribute('aria-modal', 'true');
        this.lockBackground();
        document.addEventListener('keydown', this.onDrawerKeydown);
    }

    onViewportChange = () => {
        if (!this.isOpen()) {
            return;
        }

        if (this.drawer()) {
            this.enterDrawer();
        } else {
            this.releaseDrawer();
        }
    };

    /**
     * Everything outside the branch of the page that holds the panel stops
     * taking clicks and the focus, as a modal drawer does.
     */
    lockBackground() {
        let branch = this.element;
        let parent = branch.parentElement;

        while (parent !== null && parent !== document.documentElement) {
            for (const sibling of parent.children) {
                if (sibling !== branch && sibling instanceof HTMLElement && !sibling.hasAttribute('inert')) {
                    sibling.setAttribute('inert', '');
                    this.inerted.push(sibling);
                }
            }

            branch = parent;
            parent = branch.parentElement;
        }
    }

    releaseDrawer() {
        this.modal = false;
        this.panelTarget.removeAttribute('role');
        this.panelTarget.removeAttribute('aria-modal');
        document.removeEventListener('keydown', this.onDrawerKeydown);

        for (const element of this.inerted) {
            element.removeAttribute('inert');
        }

        this.inerted = [];
    }

    /** @param {KeyboardEvent} event */
    onDrawerKeydown = (event) => {
        if (!this.modal) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            this.closePanel();

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusable = this.focusable();
        const first = focusable[0];
        const last = focusable.at(-1);
        const active = document.activeElement;

        if (undefined === first || undefined === last) {
            return;
        }

        if (!(active instanceof HTMLElement) || !focusable.includes(active)) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
        } else if (event.shiftKey && active === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    };

    /** @returns {HTMLElement[]} */
    focusable() {
        return /** @type {HTMLElement[]} */ ([...this.panelTarget.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')]
            .filter((element) => element instanceof HTMLElement
                && element.tabIndex >= 0
                && !element.hasAttribute('disabled')
                && element.closest('[hidden]') === null
                && !(this.drawer() && element === this.resizerTarget)
                && element.getClientRects().length > 0));
    }

    showIfWide() {
        const media = window.matchMedia?.('(min-width: 1280px)');

        if (media?.matches === true) {
            this.show();
        }
    }

    /** @param {PointerEvent} event */
    startResize(event) {
        event.preventDefault();
        this.resizing = { x: event.clientX, width: this.panelTarget.getBoundingClientRect().width };
        this.resizerTarget.setPointerCapture?.(event.pointerId);
        document.addEventListener('pointermove', this.onResize);
        document.addEventListener('pointerup', this.stopResize, { once: true });
    }

    /** @param {PointerEvent} event */
    onResize = (event) => {
        if (this.resizing === null) {
            return;
        }

        const width = this.resizing.width + (this.resizing.x - event.clientX);
        this.setWidth(this.nearest(width));
    };

    stopResize = () => {
        this.resizing = null;
        document.removeEventListener('pointermove', this.onResize);
        save(window.localStorage, WIDTH_KEY, this.width);
    };

    /** @param {KeyboardEvent} event */
    resizeKey(event) {
        const index = WIDTHS.indexOf(this.width);
        let next;

        if (event.key === 'ArrowLeft') {
            next = Math.max(0, index - 1);
        } else if (event.key === 'ArrowRight') {
            next = Math.min(WIDTHS.length - 1, index + 1);
        } else if (event.key === 'Home') {
            next = 0;
        } else if (event.key === 'End') {
            next = WIDTHS.length - 1;
        } else {
            return;
        }

        event.preventDefault();
        this.setWidth(WIDTHS[next]);
        save(window.localStorage, WIDTH_KEY, this.width);
    }

    /** @param {number} pixels */
    nearest(pixels) {
        return WIDTHS.reduce((nearest, width) => Math.abs(width * 16 - pixels) < Math.abs(nearest * 16 - pixels) ? width : nearest, WIDTHS[0]);
    }

    /** @param {number} width */
    setWidth(width) {
        this.width = width;
        this.panelTarget.classList.remove('w-[min(100%,24rem)]', 'max-w-full', ...WIDTHS.map((step) => `w-[${step}rem]`));
        this.panelTarget.classList.add(`w-[${width}rem]`, 'max-w-full');
        this.resizerTarget.setAttribute('aria-valuenow', String(width));
        this.resizerTarget.setAttribute('aria-valuetext', `${width} rem`);
    }

    closePanel() {
        this.panelTarget.classList.add('hidden');
        this.panelTarget.classList.remove('flex');
        this.backdropTarget.classList.add('hidden');
        this.toggleTargets.forEach((toggle) => toggle.setAttribute('aria-expanded', 'false'));
        this.releaseDrawer();
        const target = this.openedFrom?.isConnected === true
            ? this.openedFrom
            : this.toggleTargets.find((toggle) => toggle.offsetParent !== null) ?? this.toggleTargets[0];
        target?.focus();
        this.openedFrom = null;
    }

    /** @returns {boolean} */
    isOpen() {
        return !this.panelTarget.classList.contains('hidden');
    }

    /** @param {Event} event */
    useSuggestion(event) {
        const prompt = event.currentTarget instanceof HTMLElement ? event.currentTarget.dataset.assistantPrompt ?? '' : '';

        if (prompt === '') {
            return;
        }

        this.selection = null;
        this.renderSelection();
        this.inputTarget.value = prompt;
        void this.submit();
    }

    /** @param {SubmitEvent} event */
    send(event) {
        event.preventDefault();
        void this.submit();
    }

    /** @param {KeyboardEvent} event */
    sendOnEnter(event) {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing || !this.canSubmit()) {
            return;
        }

        event.preventDefault();
        void this.submit();
    }

    /** Whether the panel can send what the box holds now, or after its models arrive. */
    canSubmit() {
        return this.pending === null
            && !this.starting
            && this.inputTarget.value.trim() !== ''
            && (this.modelsState === 'loading' || this.modelsState === 'ready');
    }

    stop() {
        if (this.pending === null) {
            return;
        }

        const pending = this.pending;
        const message = this.pendingMessage;
        const text = this.pendingText;
        this.cancelRequest(this.pendingRequestId);
        this.pendingRequestId = '';
        this.turn += 1;
        this.pending = null;
        pending.abort();
        this.setWaiting(false);

        if (message !== null) {
            this.restore(message, text);
        }

        this.announce(this.labels.stopped);
    }

    /**
     * Tells the server the editor is no longer waiting for a request, so it
     * does not send the repair call nor answer a turn already dismissed.
     *
     * @param {string} requestId
     */
    cancelRequest(requestId) {
        if (requestId === '' || this.cancelEndpoint === '') {
            return;
        }

        void fetch(this.cancelEndpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ _token: this.cancelToken, requestId }),
            keepalive: true,
        }).catch(() => {});
    }

    clearSelection() {
        this.selection = null;
        this.renderSelection();
        this.inputTarget.focus();
    }

    renderSelection() {
        this.selectionTarget.hidden = this.selection === null;
        this.selectionTarget.classList.toggle('hidden', this.selection === null);
        this.selectionTarget.classList.toggle('flex', this.selection !== null);

        if (this.selection === null) {
            this.selectionTextTarget.textContent = '';

            return;
        }

        const count = this.selection.texts.length;
        this.selectionTextTarget.textContent = this.labels.selection.replace('{count}', String(count));
    }

    newChat() {
        if (this.messages.length > 0 && !window.confirm(this.labels.confirmNewChat)) {
            return;
        }

        const pending = this.pending;

        if (pending !== null) {
            this.cancelRequest(this.pendingRequestId);
            this.pendingRequestId = '';
            this.turn += 1;
            this.pending = null;
            this.pendingMessage = null;
            this.pendingText = '';
            pending.abort();
        }

        this.setWaiting(false);
        this.messages = [];
        this.selection = null;
        forget(window.sessionStorage, this.key);
        this.renderAll();
        this.renderSelection();
        this.inputTarget.value = '';
        this.announce('');
        this.inputTarget.focus();
    }

    async submit() {
        if (this.pending !== null || this.starting) {
            return;
        }

        if (this.modelsState === 'loading') {
            this.starting = true;

            try {
                await this.modelsPromise;
            } finally {
                this.starting = false;
            }
        }

        if (this.pending !== null || this.owner.signal.aborted) {
            return;
        }

        const text = this.inputTarget.value.trim();

        if (text === '') {
            return;
        }

        if (this.modelsState !== 'ready' || this.model === '') {
            this.announce(this.labels.unavailable);

            return;
        }

        const form = this.formElement();
        const resource = form === null ? null : snapshot(form);

        if (this.resource !== '' && form === null) {
            this.announce(this.labels.invalid);

            return;
        }

        /** @type {Message} */
        const message = { role: 'user', text };
        this.messages = withMessage(this.messages, message);
        this.renderMessage(message);
        this.save();
        this.inputTarget.value = '';
        this.setWaiting(true);
        const requestedModel = this.model;
        this.pending = new AbortController();
        this.pendingMessage = message;
        this.pendingText = text;
        this.pendingRequestId = requestId();
        const turn = ++this.turn;
        const answer = this.fetchAnswer(turn, this.pendingRequestId);
        this.selection = null;
        this.renderSelection();

        try {
            const data = await answer;

            if (turn !== this.turn || data === null) {
                return;
            }

            /** @type {Message} */
            const assistant = {
                role: 'assistant',
                text: data.reply !== '' ? data.reply : (data.actions.length > 0 ? this.labels.prepared : this.labels.empty),
                actions: data.actions,
                base: resource,
            };
            this.messages = withMessage(this.messages, assistant);
            this.renderMessage(assistant);
            this.save();
            this.emptyTarget.hidden = true;
            this.announce(data.warnings.map((warning) => this.labels.warnings[warning] ?? this.labels.error).join(' '));
        } catch (error) {
            if (turn !== this.turn) {
                return;
            }

            this.restore(message, text);

            if (error instanceof Error && error.message === 'unknown_model') {
                await this.loadModels();

                if (turn !== this.turn) {
                    return;
                }

                this.announce(this.modelsState === 'ready' ? this.messageOfModel(requestedModel) : this.labels.unavailable);

                return;
            }

            this.announce(this.messageFor(error));
        } finally {
            if (turn === this.turn) {
                this.pending = null;
                this.pendingRequestId = '';
                this.pendingMessage = null;
                this.pendingText = '';
                this.setWaiting(false);
            }
        }
    }

    /**
     * @param {number} turn
     * @param {string} requestId
     * @returns {Promise<null|{reply: string, actions: Action[], warnings: string[]}>}
     */
    async fetchAnswer(turn, requestId) {
        const pending = this.pending;

        if (pending === null) {
            return null;
        }

        try {
            const response = await fetch(this.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Request-Id': requestId },
                body: JSON.stringify(this.body()),
                signal: pending.signal,
            });

            if (turn !== this.turn) {
                return null;
            }

            if (!response.ok) {
                const unknownModel = response.status === 422 && refusesModel(await response.json().catch(() => null));

                throw new Error(unknownModel ? 'unknown_model' : this.reasonOf(response.status));
            }

            if (!(response.headers.get('content-type') ?? '').includes('application/json')) {
                throw new Error('session');
            }

            const answer = answerOf(await response.json());

            if (answer === null) {
                throw new Error('error');
            }

            return answer;
        } catch (error) {
            if (turn !== this.turn) {
                return null;
            }

            if (pending.signal.aborted) {
                return null;
            }

            throw error;
        }
    }

    /** @returns {{_token: string, messages: {role: string, content: string}[], resource: null|Record<string, unknown>, thinking: boolean, model: string, selection: {field: string, texts: number[]}|null}} */
    body() {
        const form = this.formElement();
        const resource = form === null ? null : snapshot(form);
        const target = this.resourceEndpoint(resource);

        return {
            _token: this.csrf,
            messages: history(this.messages),
            resource: target,
            thinking: this.thinkingTarget.checked,
            model: this.model,
            selection: this.resource === '' ? null : this.selection,
        };
    }

    /**
     * @param {null|Snapshot} resource
     * @returns {null|Record<string, unknown>}
     */
    resourceEndpoint(resource) {
        if (this.resource === '' || resource === null) {
            return null;
        }

        const [type, id] = this.resource.split(':');

        return { type, id, ...resource };
    }

    /** @returns {HTMLFormElement|null} */
    formElement() {
        if (this.formId === '') {
            return null;
        }

        const form = document.getElementById(this.formId);

        return form instanceof HTMLFormElement ? form : null;
    }

    renderAll() {
        this.messagesTarget.replaceChildren();

        for (const message of this.messages) {
            this.renderMessage(message);
        }

        this.emptyTarget.hidden = this.messages.length > 0;
        this.scrollToEnd();
    }

    /** @param {Message} message */
    renderMessage(message) {
        const item = document.createElement('li');
        item.className = 'flex flex-col gap-2';
        const text = document.createElement('p');
        text.className = message.role === 'user'
            ? 'm-0 self-end max-w-[90%] whitespace-pre-line rounded-card bg-accent-soft px-3 py-2 text-text'
            : 'm-0 max-w-full whitespace-pre-line rounded-card border border-divider bg-bg px-3 py-2 text-text';
        text.textContent = message.text;
        item.append(text);

        if (message.role === 'assistant' && undefined !== message.actions) {
            const actions = document.createElement('div');
            actions.className = 'flex flex-col gap-2';

            for (const action of /** @type {Action[]} */ (message.actions)) {
                actions.append(this.actionElement(action, message));
            }

            item.append(actions);
        }

        message.element = item;
        this.messagesTarget.append(item);
        this.emptyTarget.hidden = true;
        this.scrollToEnd();
    }

    /**
     * @param {Action} action
     * @param {Message} message
     * @returns {HTMLElement}
     */
    actionElement(action, message) {
        const card = document.createElement('div');
        card.className = 'flex flex-col gap-2 rounded-card border border-border bg-bg p-3';
        card.tabIndex = -1;
        action.card = card;
        const title = document.createElement('p');
        title.className = 'm-0 font-bold';
        title.textContent = action.label === '' ? this.fieldLabel(action.field) : `${this.fieldLabel(action.field)} · ${action.label}`;
        card.append(title);

        if (action.reason !== '') {
            const reason = document.createElement('p');
            reason.className = 'm-0 text-[0.9375rem] text-text';
            reason.textContent = action.reason;
            card.append(reason);
        }

        if (action.kind === 'content' && action.changes !== undefined) {
            const count = document.createElement('p');
            count.className = 'm-0 text-[0.8125rem] font-bold uppercase tracking-wide text-muted';
            count.textContent = this.labels.changes.replace('{count}', String(action.changes.length));
            card.append(count);

            for (const change of action.changes) {
                card.append(this.changeElement(change));
            }
        } else if (action.kind !== 'content') {
            if (action.previous !== undefined) {
                card.append(this.previewElement(this.labels.before, action.previous, 'line-through'));
                card.append(this.previewElement(this.labels.after, action.value, ''));
            } else {
                const value = document.createElement('p');
                value.className = 'm-0 whitespace-pre-line text-[0.9375rem] text-muted';
                value.textContent = action.value;
                card.append(value);
            }
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'min-h-11 cursor-pointer self-start rounded-control border border-accent bg-surface px-3 text-[0.9375rem] font-bold text-accent hover:bg-accent hover:text-on-accent disabled:cursor-not-allowed disabled:opacity-60';
        button.textContent = this.labels.apply;
        button.addEventListener('click', () => { this.apply(action, message); });
        action.button = button;
        card.append(button);

        return card;
    }

    /**
     * @param {string} title
     * @param {string} text
     * @param {string} decoration
     * @returns {HTMLElement}
     */
    previewElement(title, text, decoration) {
        const block = document.createElement('div');
        block.className = 'flex flex-col gap-1';
        const heading = document.createElement('p');
        heading.className = 'm-0 text-[0.8125rem] font-bold uppercase tracking-wide text-muted';
        heading.textContent = title;
        const value = document.createElement('p');
        value.className = `m-0 whitespace-pre-line text-[0.9375rem] text-text ${decoration}`;
        value.textContent = text === '' ? '—' : text;
        block.append(heading, value);

        return block;
    }

    /**
     * @param {import('../assistant/answer.js').Change} change
     * @returns {HTMLElement}
     */
    changeElement(change) {
        const block = document.createElement('div');
        block.className = 'flex flex-col gap-1 border-t border-divider pt-2';
        block.append(this.previewElement(this.labels.before, change.before, 'line-through'));
        block.append(this.previewElement(this.labels.after, change.after, ''));

        if (change.reason !== '') {
            const reason = document.createElement('p');
            reason.className = 'm-0 text-[0.9375rem] text-muted';
            reason.textContent = change.reason;
            block.append(reason);
        }

        if (change.losesFormatting) {
            const warning = document.createElement('p');
            warning.className = 'm-0 text-[0.9375rem] font-bold text-accent';
            warning.textContent = this.labels.formatWarning;
            block.append(warning);
        }

        return block;
    }

    /**
     * @param {Action} action
     * @param {Message} message
     */
    apply(action, message) {
        const form = this.formElement();

        if (form === null) {
            this.announce(this.labels.invalid);

            return;
        }

        const field = form.elements.namedItem(action.field);
        const current = field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement
            ? field.value
            : '';
        const expected = action.kind === 'content'
            ? message.base?.contents[action.field]
            : message.base?.fields[action.field];

        if (undefined !== expected && current !== expected && !window.confirm(this.labels.stale)) {
            return;
        }

        if (undefined !== action.changes && action.changes.some((change) => change.losesFormatting) && !window.confirm(this.labels.formatWarning)) {
            return;
        }

        const undoValue = current;
        // On the drawer the field stays behind it, so the focus stays on the
        // card the editor just used until they close the panel.
        const focus = !this.drawer();

        if (action.kind === 'content') {
            if (!applyContent(form, action.value, action.field, focus)) {
                this.announce(this.labels.invalid);

                return;
            }

            this.markApplied(action, undoValue);
            this.afterApply(action, focus);
            this.announce(this.labels.appliedContent);
            return;
        }

        if (!applyField(form, action, focus)) {
            this.announce(this.labels.invalid);

            return;
        }

        this.markApplied(action, undoValue);
        this.afterApply(action, focus);
        this.announce(this.labels.appliedField);
    }

    /** @returns {boolean} */
    drawer() {
        return window.matchMedia?.('(min-width: 1280px)').matches !== true;
    }

    /**
     * @param {Action} action
     * @param {boolean} focused whether the field took the focus
     */
    afterApply(action, focused) {
        if (!focused) {
            action.card?.focus();
        }
    }

    /**
     * @param {Action} action
     * @param {string|undefined} undoValue
     */
    markApplied(action, undoValue) {
        action.applied = true;
        action.undoValue = undoValue;

        if (undefined !== action.button) {
            action.button.disabled = true;
            action.button.textContent = this.labels.applied;
        }

        if (undefined === action.card || undefined === undoValue) {
            return;
        }

        if (undefined !== action.undo) {
            action.undo.disabled = false;

            return;
        }

        const undo = document.createElement('button');
        undo.type = 'button';
        undo.className = 'min-h-11 cursor-pointer self-start rounded-control border border-border bg-bg px-3 text-[0.9375rem] font-bold text-text hover:border-accent hover:text-accent';
        undo.textContent = this.labels.undo;
        undo.addEventListener('click', () => { this.undo(action); });
        action.undo = undo;
        action.card.append(undo);
    }

    /** @param {Action} action */
    undo(action) {
        const form = this.formElement();

        if (form === null || undefined === action.undoValue) {
            return;
        }

        const field = form.elements.namedItem(action.field);
        const current = action.kind === 'content'
            ? field instanceof HTMLInputElement ? field.value : ''
            : field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement ? field.value : '';
        const changed = action.kind === 'content'
            ? !this.sameContent(current, action.value)
            : current !== action.value;

        if (changed) {
            this.announce(this.labels.undoStale);

            return;
        }

        const focus = !this.drawer();
        const applied = action.kind === 'content'
            ? applyContent(form, action.undoValue, action.field, focus)
            : applyField(form, { field: action.field, kind: 'field', label: action.label, reason: action.reason, value: action.undoValue }, focus);

        if (!applied) {
            this.announce(this.labels.invalid);

            return;
        }

        this.afterApply(action, focus);

        action.applied = false;
        action.undoValue = undefined;

        if (undefined !== action.button) {
            action.button.disabled = false;
            action.button.textContent = this.labels.apply;
        }

        if (undefined !== action.undo) {
            action.undo.disabled = true;
        }

        this.announce(this.labels.undone);
    }

    /**
     * @param {string} first
     * @param {string} second
     */
    sameContent(first, second) {
        try {
            return JSON.stringify(JSON.parse(first)) === JSON.stringify(JSON.parse(second));
        } catch {
            return first === second;
        }
    }

    /**
     * @param {Message} message
     * @param {string} text
     */
    restore(message, text) {
        this.messages = this.messages.filter((candidate) => candidate !== message);
        this.renderAll();
        this.inputTarget.value = text;
        this.save();
    }

    save() {
        save(window.sessionStorage, this.key, stored(this.messages));
    }

    /** @param {string} message */
    announce(message) {
        this.statusTarget.textContent = '';
        this.statusTarget.textContent = message;
    }

    /** @param {boolean} waiting */
    setWaiting(waiting) {
        this.waiting = waiting;
        this.stopTarget.hidden = !waiting;
        this.syncComposer();

        if (waiting) {
            this.announce(this.labels.thinking);
        }
    }

    /**
     * The send button is off while the panel thinks, and while there is no
     * model to send to. A model list still on its way does not block a send:
     * it waits for it.
     */
    syncComposer() {
        this.sendTarget.disabled = this.waiting || (this.modelsState !== 'ready' && this.modelsState !== 'loading');
    }

    scrollToEnd() {
        this.scrollTarget.scrollTop = this.scrollTarget.scrollHeight;
    }

    /** @param {string} field */
    fieldLabel(field) {
        switch (field) {
            case 'title':
                return this.labels.title;
            case 'slug':
                return this.labels.slug;
            case 'meta_description':
                return this.labels.metaDescription;
            case 'content':
                return this.labels.content;
            case 'name':
                return this.labels.name;
            case 'alt':
                return this.labels.alt;
            case 'summary':
                return this.labels.summary;
            case 'caption':
                return this.labels.caption;
            case 'bio':
                return this.labels.bio;
            default:
                return field;
        }
    }

    /** @param {number} status */
    reasonOf(status) {
        if (status === 401 || status === 403) {
            return 'session';
        }

        if (status === 429) {
            return 'rate';
        }

        if (status === 422) {
            return 'invalid';
        }

        if (status === 503) {
            return 'unavailable';
        }

        return 'error';
    }

    /** @param {unknown} error */
    messageFor(error) {
        const reason = error instanceof Error ? error.message : 'error';

        switch (reason) {
            case 'stopped':
                return this.labels.stopped;
            case 'session':
                return this.labels.session;
            case 'rate':
                return this.labels.rateLimited;
            case 'invalid':
                return this.labels.invalid;
            case 'unavailable':
                return this.labels.unavailable;
            default:
                return this.labels.error;
        }
    }

    /**
     * What to say when the provider no longer has the model that was sent,
     * once the list has been read again.
     *
     * @param {string} [model]
     */
    messageOfModel(model = this.model) {
        return model === '' ? this.labels.unavailable : this.labels.modelChanged.replace('{model}', model);
    }
}
