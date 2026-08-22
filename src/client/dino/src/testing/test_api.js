import { setRandomSource, setTimeSource } from '../utils/utils.js';

const DEFAULT_SEED = 12345;
const UINT32_MAX = 0xffffffff;
const FIXED_STEP_MS = 1000 / 60;

/**
 * @typedef {{
 *   testMode: boolean,
 *   seed: number | null,
 *   now: () => number,
 *   advanceClock: (milliseconds: number) => void,
 * }} TestEnvironment
 */

/** @param {number} seed */
export function mulberry32(seed) {
    let value = seed >>> 0;
    return () => {
        value = (value + 0x6d2b79f5) >>> 0;
        let result = value;
        result = Math.imul(result ^ result >>> 15, result | 1);
        result ^= result + Math.imul(result ^ result >>> 7, result | 61);
        return ((result ^ result >>> 14) >>> 0) / 4294967296;
    };
}

/**
 * @param {string} search
 * @returns {TestEnvironment}
 */
export function configureTestEnvironment(search) {
    const params = new URLSearchParams(search);
    const testMode = params.get('testMode') === '1';
    let virtualNow = 0;
    if (!testMode) {
        return {
            testMode: false,
            seed: null,
            now: () => performance.now(),
            advanceClock: () => {},
        };
    }

    const rawSeed = params.get('seed');
    const seed = rawSeed === null ? DEFAULT_SEED : Number(rawSeed);
    if (!Number.isInteger(seed) || seed < 0 || seed > UINT32_MAX) {
        const error = new Error('Der Test-Seed muss eine Ganzzahl zwischen 0 und 4294967295 sein.');
        error.name = 'INVALID_TEST_SEED';
        throw error;
    }

    setRandomSource(mulberry32(seed));
    setTimeSource(() => virtualNow);
    return {
        testMode: true,
        seed,
        now: () => virtualNow,
        advanceClock: (milliseconds) => {
            virtualNow += milliseconds;
        },
    };
}

/**
 * @param {{ getStateSnapshot: () => unknown, advanceFrame: () => void }} runner
 * @param {TestEnvironment} environment
 */
export function installTestApi(runner, environment) {
    const testWindow = /** @type {Window & typeof globalThis & {
     *   render_game_to_text?: () => string,
     *   advanceTime?: (milliseconds: number) => void,
     * }} */ (window);
    testWindow.render_game_to_text = () => JSON.stringify(runner.getStateSnapshot(), null, 2);
    if (!environment.testMode) {
        delete testWindow.advanceTime;
        return;
    }

    let remainder = 0;
    testWindow.advanceTime = (milliseconds) => {
        if (!Number.isFinite(milliseconds) || milliseconds < 0 || milliseconds > 10_000) {
            throw new RangeError('advanceTime erwartet 0 bis 10000 Millisekunden.');
        }
        remainder += milliseconds;
        while (remainder + Number.EPSILON >= FIXED_STEP_MS) {
            environment.advanceClock(FIXED_STEP_MS);
            runner.advanceFrame();
            remainder -= FIXED_STEP_MS;
        }
    };
}
