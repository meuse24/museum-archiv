const HIGH_SCORE_KEY = 'museumArchiv.dino.highScore.v1';
const LEGACY_KEY = 'dinoHighScore';
const MAX_SCORE = 999999;
const DISTANCE_COEFFICIENT = 0.025;

/** @param {unknown} value */
function normalizeScore(value) {
    const score = typeof value === 'number' ? value : Number(value);
    return Number.isInteger(score) && score >= 0 && score <= MAX_SCORE ? score : 0;
}

export class HighScoreStore {
    /** @param {Storage | null} storage */
    constructor(storage = null) {
        this.providedStorage = storage;
    }

    getStorage() {
        if (this.providedStorage) return this.providedStorage;
        try {
            return window.localStorage;
        }
        catch {
            return null;
        }
    }

    load() {
        const storage = this.getStorage();
        if (!storage) return 0;
        try {
            const stored = storage.getItem(HIGH_SCORE_KEY);
            if (stored !== null) return normalizeScore(stored);

            const legacy = Number(storage.getItem(LEGACY_KEY));
            if (!Number.isFinite(legacy) || legacy < 0) return 0;
            const migrated = Math.min(MAX_SCORE, Math.round(legacy * DISTANCE_COEFFICIENT));
            storage.setItem(HIGH_SCORE_KEY, String(migrated));
            storage.removeItem(LEGACY_KEY);
            return migrated;
        }
        catch {
            return 0;
        }
    }

    /** @param {number} score */
    save(score) {
        const storage = this.getStorage();
        if (!storage) return;
        try {
            storage.setItem(HIGH_SCORE_KEY, String(normalizeScore(score)));
        }
        catch {
            // Storage may be disabled (for example in a private iframe).
        }
    }

    clear() {
        const storage = this.getStorage();
        if (!storage) return;
        try {
            storage.removeItem(HIGH_SCORE_KEY);
            storage.removeItem(LEGACY_KEY);
        }
        catch {
            // A blocked storage context must not block the game.
        }
    }
}

export { HIGH_SCORE_KEY, LEGACY_KEY, MAX_SCORE };
