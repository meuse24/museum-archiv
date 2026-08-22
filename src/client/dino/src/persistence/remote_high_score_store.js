const ENDPOINT = '../api/v1/pausengame/index.php';
const REQUEST_TIMEOUT_MS = 4000;
const MAX_SCORE = 999999;

/**
 * @typedef {{ score: number, updatedAt: string | null }} SharedHighScore
 */

/** @param {unknown} value */
function normalizeScore(value) {
    const score = typeof value === 'number' ? value : Number(value);
    return Number.isInteger(score) && score >= 0 && score <= MAX_SCORE ? score : null;
}

/** @param {unknown} value */
function normalizeTimestamp(value) {
    if (typeof value !== 'string' || value === '' || value.length > 40) return null;
    return Number.isNaN(Date.parse(value)) ? null : value;
}

/**
 * Gemeinsamer Bestwert dieser Installation.
 *
 * Der Store ist bewusst folgenlos: Jeder Fehler - fehlendes Backend,
 * Zeitueberschreitung, unerwartete Antwort - endet in null. Das Spiel faellt
 * dann auf den origin-lokalen Highscore zurueck und laeuft unveraendert
 * weiter. Deshalb wirft hier nichts und deshalb wartet auch nichts unbegrenzt.
 */
export class RemoteHighScoreStore {
    /**
     * @param {{ enabled?: boolean, endpoint?: string, fetchImpl?: typeof fetch, timeoutMs?: number }} [options]
     */
    constructor(options = {}) {
        this.enabled = options.enabled !== false;
        this.endpoint = options.endpoint ?? ENDPOINT;
        this.fetchImpl = options.fetchImpl ?? (typeof fetch === 'function' ? fetch.bind(globalThis) : null);
        this.timeoutMs = options.timeoutMs ?? REQUEST_TIMEOUT_MS;
    }

    /** Absolute Endpunkt-URL, aufgeloest gegen das aktuelle Dokument. */
    url() {
        try {
            return new URL(this.endpoint, window.location.href).toString();
        }
        catch {
            return this.endpoint;
        }
    }

    /**
     * @param {RequestInit} init
     * @returns {Promise<SharedHighScore | null>}
     */
    async request(init) {
        if (!this.enabled || !this.fetchImpl) return null;
        const controller = typeof AbortController === 'function' ? new AbortController() : null;
        const timer = controller
            ? setTimeout(() => controller.abort(), this.timeoutMs)
            : null;
        try {
            const response = await this.fetchImpl(this.url(), {
                ...init,
                cache: 'no-store',
                credentials: 'omit',
                ...(controller ? { signal: controller.signal } : {}),
            });
            if (!response.ok) return null;
            const payload = await response.json();
            const score = normalizeScore(payload?.high_score);
            return score === null ? null : { score, updatedAt: normalizeTimestamp(payload?.updated_at) };
        }
        catch {
            return null;
        }
        finally {
            if (timer !== null) clearTimeout(timer);
        }
    }

    /** @returns {Promise<SharedHighScore | null>} */
    load() {
        return this.request({ method: 'GET', headers: { Accept: 'application/json' } });
    }

    /**
     * Meldet einen Lauf. Der Server uebernimmt nur groessere Werte und
     * antwortet immer mit dem gueltigen Bestwert.
     *
     * @param {number} score
     * @returns {Promise<SharedHighScore | null>}
     */
    submit(score) {
        const value = normalizeScore(score);
        if (value === null) return Promise.resolve(null);
        return this.request({
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ score: value }),
        });
    }
}

export { ENDPOINT, MAX_SCORE, REQUEST_TIMEOUT_MS };
