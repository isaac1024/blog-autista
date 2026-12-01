/**
 * @typedef {{field: string, kind: 'field'|'content', label: string, value: string}} Action
 */

/**
 * @param {unknown} value
 * @returns {value is Record<string, unknown>}
 */
const isRecord = (value) => typeof value === 'object' && value !== null;

/**
 * @param {unknown} value
 * @returns {value is Action}
 */
const isAction = (value) => isRecord(value)
    && typeof value.field === 'string'
    && (value.kind === 'field' || value.kind === 'content')
    && typeof value.label === 'string'
    && typeof value.value === 'string';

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
    if (!isRecord(value)) {
        return null;
    }

    return {
        reply: typeof value.reply === 'string' ? value.reply.trim() : '',
        actions: Array.isArray(value.actions) ? value.actions.filter(isAction) : [],
        warnings: warningsOf(value.warnings),
    };
};
