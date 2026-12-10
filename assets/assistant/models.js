/*
 * The models the assistant may talk to: what the endpoint of models answers
 * and which of them the browser uses.
 */

/** Where the browser keeps the model the editor chose. */
export const MODEL_KEY = 'assistant:model';

/**
 * @typedef {object} Model
 * @property {string} name
 * @property {string[]} capabilities in the words of the provider: `tools`, `vision`, `thinking`...
 */

/**
 * The models the endpoint offers, in its order, each with what it can do.
 *
 * @param {unknown} data what the endpoint answered
 * @returns {Model[]}
 */
export const modelsOf = (data) => (Array.isArray(data) ? data.flatMap((model) => {
    if (typeof model !== 'object' || model === null || typeof model.name !== 'string' || model.name === '') {
        return [];
    }

    return [{
        name: model.name,
        capabilities: Array.isArray(model.capabilities) ? model.capabilities.filter((/** @type {unknown} */ capability) => typeof capability === 'string') : [],
    }];
}) : []);

/**
 * How the panel names a model: its name, and an icon for each thing it can do
 * when the panel has an icon for it.
 *
 * @param {Model} model
 * @param {Record<string, string>} icons the icon of the panel for each capability
 * @returns {string}
 */
export const modelLabel = (model, icons) => {
    const shown = model.capabilities.map((capability) => icons[capability] ?? '').filter((icon) => icon !== '');

    return shown.length === 0 ? model.name : `${model.name} ${shown.join(' ')}`;
};

/**
 * The model to talk to: the one the browser keeps when the provider still
 * offers it, and the first of the list when it does not. Nothing when the
 * list is empty.
 *
 * @param {Model[]} models
 * @param {unknown} kept what the browser kept, if anything
 * @returns {string}
 */
export const chosenModel = (models, kept) => {
    // Nothing but a string of the list is ever found in it.
    const wanted = /** @type {string} */ (kept);

    return models.some((model) => model.name === wanted) ? wanted : (models[0]?.name ?? '');
};

/**
 * Whether the chat was refused because of its model.
 *
 * @param {unknown} data what the endpoint answered
 * @returns {boolean}
 */
export const refusesModel = (data) => typeof data === 'object' && data !== null && 'error' in data && data.error === 'unknown_model';

/**
 * Asks the endpoint for its models. Null when it cannot answer, which is not
 * the same as an answer with no models.
 *
 * @param {string} endpoint
 * @param {typeof fetch} [fetcher]
 * @param {AbortSignal} [signal]
 * @returns {Promise<Model[]|null>}
 */
export const modelsFrom = async (endpoint, fetcher = fetch, signal) => {
    try {
        /** @type {RequestInit} */
        const options = { headers: { Accept: 'application/json' } };

        if (undefined !== signal) {
            options.signal = signal;
        }

        const response = await fetcher(endpoint, options);

        if (!response.ok || !(response.headers.get('content-type') ?? '').includes('application/json')) {
            return null;
        }

        return modelsOf(await response.json());
    } catch {
        return null;
    }
};
