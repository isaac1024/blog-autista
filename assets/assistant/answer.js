/**
 * @typedef {{text: number, before: string, after: string, reason: string, losesFormatting: boolean}} Change
 * @typedef {{field: string, kind: 'field'|'content', label: string, reason: string, value: string, previous?: string, changes?: Change[]}} Action
 */

/**
 * @param {unknown} value
 * @returns {value is Record<string, unknown>}
 */
const isRecord = (value) => typeof value === 'object' && value !== null;

/**
 * @param {unknown} value
 * @returns {value is Change}
 */
const isChange = (value) => isRecord(value)
    && typeof value.text === 'number'
    && typeof value.before === 'string'
    && typeof value.after === 'string'
    && typeof value.reason === 'string'
    && typeof value.losesFormatting === 'boolean';

/**
 * @param {unknown} value
 * @returns {value is Action}
 */
const isAction = (value) => isRecord(value)
    && typeof value.field === 'string'
    && (value.kind === 'field' || value.kind === 'content')
    && typeof value.label === 'string'
    && typeof value.value === 'string'
    && (undefined === value.reason || typeof value.reason === 'string')
    && (undefined === value.previous || typeof value.previous === 'string')
    && (undefined === value.changes || (Array.isArray(value.changes) && value.changes.every(isChange)));

/**
 * @param {Action & Record<string, unknown>} action
 * @returns {Action}
 */
const actionOf = (action) => {
    /** @type {Action} */
    const answer = {
        field: action.field,
        kind: action.kind,
        label: action.label,
        reason: typeof action.reason === 'string' ? action.reason.trim() : '',
        value: action.value,
    };

    if (typeof action.previous === 'string') {
        answer.previous = action.previous;
    }

    if (Array.isArray(action.changes)) {
        answer.changes = action.changes;
    }

    return answer;
};

/**
 * The warnings the endpoint names, which the panel tells in its own words.
 *
 * @param {unknown} value
 * @returns {string[]}
 */
const warningsOf = (value) => Array.isArray(value)
    ? value.filter((warning) => typeof warning === 'string').map((warning) => warning.trim()).filter((warning) => warning !== '')
    : [];

/**
 * The answer of the endpoint, or null when it is not one: a login page, an
 * error page or anything else that does not say what the panel expects.
 *
 * @param {unknown} value
 * @returns {null|{reply: string, actions: Action[], warnings: string[]}}
 */
export const answerOf = (value) => {
    if (!isRecord(value)
        || typeof value.reply !== 'string'
        || !Array.isArray(value.actions)
        || !value.actions.every(isAction)
        || !Array.isArray(value.warnings)
        || !value.warnings.every((warning) => typeof warning === 'string')) {
        return null;
    }

    return {
        reply: value.reply.trim(),
        actions: value.actions.map(actionOf),
        warnings: warningsOf(value.warnings),
    };
};
