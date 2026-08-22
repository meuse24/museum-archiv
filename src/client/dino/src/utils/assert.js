/**
 * @template T
 * @param {T} condition
 * @param {string=} message
 * @returns {asserts condition}
 */
export function assert(condition, message) {
    if (!condition) throw new Error(message || 'Assertion failed');
}
