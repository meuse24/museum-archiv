import { beforeEach, describe, expect, it, vi } from 'vitest';

import { ScoreManager } from '../src/core/score_manager.js';
import { RemoteHighScoreStore } from '../src/persistence/remote_high_score_store.js';

function fakeMeter() {
    return {
        highScore: 0,
        reset: 0,
        setHighScoreValue(score) { this.highScore = score; },
        resetHighScore() { this.reset += 1; this.highScore = 0; },
    };
}

function fakeLocalStore(initial = 0) {
    return {
        value: initial,
        load() { return this.value; },
        save(score) { this.value = score; },
        clear() { this.value = 0; },
    };
}

function jsonResponse(payload, ok = true) {
    return { ok, json: async () => payload };
}

describe('RemoteHighScoreStore', () => {
    it('liest den gemeinsamen Bestwert und meldet einen Lauf', async () => {
        const fetchImpl = vi.fn()
            .mockResolvedValueOnce(jsonResponse({ high_score: 42, updated_at: '2026-08-22T12:00:00+00:00' }))
            .mockResolvedValueOnce(jsonResponse({ high_score: 77, updated_at: '2026-08-22T12:01:00+00:00' }));
        const store = new RemoteHighScoreStore({ fetchImpl });

        expect(await store.load()).toEqual({ score: 42, updatedAt: '2026-08-22T12:00:00+00:00' });
        expect(await store.submit(77)).toEqual({ score: 77, updatedAt: '2026-08-22T12:01:00+00:00' });

        const [, submitInit] = fetchImpl.mock.calls[1];
        expect(submitInit.method).toBe('POST');
        expect(JSON.parse(submitInit.body)).toEqual({ score: 77 });
        expect(submitInit.credentials).toBe('omit');
    });

    it('bleibt bei Netzwerkfehler, Fehlerstatus und unbrauchbarer Antwort still', async () => {
        const failing = new RemoteHighScoreStore({ fetchImpl: vi.fn().mockRejectedValue(new Error('offline')) });
        expect(await failing.load()).toBeNull();

        const rejecting = new RemoteHighScoreStore({ fetchImpl: vi.fn().mockResolvedValue(jsonResponse({}, false)) });
        expect(await rejecting.load()).toBeNull();

        const garbage = new RemoteHighScoreStore({ fetchImpl: vi.fn().mockResolvedValue(jsonResponse({ high_score: 'viele' })) });
        expect(await garbage.load()).toBeNull();

        // Ein unbrauchbarer Zeitstempel kostet nur das Datum, nicht den Wert.
        const undatiert = new RemoteHighScoreStore({ fetchImpl: vi.fn().mockResolvedValue(jsonResponse({ high_score: 9, updated_at: 'irgendwann' })) });
        expect(await undatiert.load()).toEqual({ score: 9, updatedAt: null });

        const negative = new RemoteHighScoreStore({ fetchImpl: vi.fn().mockResolvedValue(jsonResponse({ high_score: -1 })) });
        expect(await negative.load()).toBeNull();
    });

    it('sendet ohne aktivierten Store und bei unbrauchbarem Wert gar nicht erst', async () => {
        const fetchImpl = vi.fn();
        const disabled = new RemoteHighScoreStore({ enabled: false, fetchImpl });
        expect(await disabled.load()).toBeNull();
        expect(await disabled.submit(10)).toBeNull();

        const enabled = new RemoteHighScoreStore({ fetchImpl });
        expect(await enabled.submit(Number.NaN)).toBeNull();
        expect(await enabled.submit(1_000_000)).toBeNull();
        expect(fetchImpl).not.toHaveBeenCalled();
    });

    it('bricht eine haengende Anfrage nach der Frist ab', async () => {
        vi.useFakeTimers();
        try {
            const fetchImpl = vi.fn((_url, init) => new Promise((_resolve, reject) => {
                init.signal?.addEventListener('abort', () => reject(new Error('aborted')));
            }));
            const store = new RemoteHighScoreStore({ fetchImpl, timeoutMs: 50 });
            const pending = store.load();
            await vi.advanceTimersByTimeAsync(60);
            expect(await pending).toBeNull();
        } finally {
            vi.useRealTimers();
        }
    });
});

describe('ScoreManager mit gemeinsamem Bestwert', () => {
    let meter;

    beforeEach(() => {
        meter = fakeMeter();
    });

    it('zeigt den hoeheren von lokalem und gemeinsamem Wert', async () => {
        const manager = new ScoreManager(fakeLocalStore(10), {
            load: async () => ({ score: 90, updatedAt: '2026-08-20T10:00:00+00:00' }),
            submit: async () => ({ score: 90, updatedAt: '2026-08-20T10:00:00+00:00' }),
        });
        manager.loadHighScore(meter);
        expect(meter.highScore).toBe(10);

        expect(await manager.syncSharedHighScore(meter)).toBe(90);
        expect(meter.highScore).toBe(90);
        expect(manager.getPersonalBest()).toBe(10);
        expect(manager.getSharedBest()).toBe(90);
        expect(manager.getSharedUpdatedAt()).toBe('2026-08-20T10:00:00+00:00');
    });

    it('traegt einen hoeheren lokalen Wert beim Start nach', async () => {
        const submit = vi.fn(async (score) => ({ score, updatedAt: '2026-08-22T09:30:00+00:00' }));
        const manager = new ScoreManager(fakeLocalStore(120), {
            load: async () => ({ score: 30, updatedAt: '2026-01-02T09:00:00+00:00' }),
            submit,
        });
        manager.loadHighScore(meter);

        await manager.syncSharedHighScore(meter);
        expect(submit).toHaveBeenCalledWith(120);
        expect(manager.getSharedBest()).toBe(120);
        // Der eigene Lauf ist jetzt der Rekord - mit seinem Datum.
        expect(manager.getSharedUpdatedAt()).toBe('2026-08-22T09:30:00+00:00');
    });

    it('speichert nur persoenliche Rekorde lokal, meldet aber jeden hoeheren Lauf', async () => {
        const local = fakeLocalStore(100);
        const submit = vi.fn(async (score) => ({ score, updatedAt: '2026-08-22T09:30:00+00:00' }));
        const manager = new ScoreManager(local, { load: async () => ({ score: 0, updatedAt: null }), submit });
        manager.loadHighScore(meter);

        // Schwaecher als der eigene Rekord: kein lokaler Schreibvorgang.
        manager.saveHighScore(80 / 0.025, meter);
        expect(local.value).toBe(100);

        manager.saveHighScore(140 / 0.025, meter);
        expect(local.value).toBe(140);
        expect(await manager.submitSharedHighScore(140, meter)).toBe(140);
        expect(submit).toHaveBeenCalledWith(140);
        expect(manager.getSharedBest()).toBe(140);
    });

    it('uebernimmt einen inzwischen hoeheren fremden Rekord aus der Antwort', async () => {
        const manager = new ScoreManager(fakeLocalStore(0), {
            load: async () => ({ score: 0, updatedAt: null }),
            submit: async () => ({ score: 500, updatedAt: '2026-08-21T18:00:00+00:00' }),
        });
        manager.loadHighScore(meter);

        expect(await manager.submitSharedHighScore(200, meter)).toBe(500);
        expect(meter.highScore).toBe(500);
        expect(manager.getPersonalBest()).toBe(0);
    });

    it('laesst den gemeinsamen Rekord beim lokalen Zuruecksetzen stehen', async () => {
        const manager = new ScoreManager(fakeLocalStore(300), {
            load: async () => ({ score: 800, updatedAt: '2026-08-19T08:00:00+00:00' }),
            submit: async () => ({ score: 800, updatedAt: '2026-08-19T08:00:00+00:00' }),
        });
        manager.loadHighScore(meter);
        await manager.syncSharedHighScore(meter);

        manager.clearHighScore(meter);
        expect(manager.getPersonalBest()).toBe(0);
        expect(meter.reset).toBe(1);
        expect(meter.highScore).toBe(800);
    });

    it('funktioniert unveraendert ohne gemeinsamen Store', async () => {
        const manager = new ScoreManager(fakeLocalStore(50));
        manager.loadHighScore(meter);
        expect(meter.highScore).toBe(50);
        expect(await manager.syncSharedHighScore(meter)).toBeNull();
        expect(await manager.submitSharedHighScore(999, meter)).toBeNull();
        expect(manager.getHighestScore()).toBe(50);
    });

    it('meldet nichts, wenn der Server nicht antwortet', async () => {
        const manager = new ScoreManager(fakeLocalStore(50), { load: async () => null, submit: async () => null });
        manager.loadHighScore(meter);
        expect(await manager.syncSharedHighScore(meter)).toBeNull();
        expect(await manager.submitSharedHighScore(999, meter)).toBeNull();
        expect(meter.highScore).toBe(50);
        expect(manager.getSharedUpdatedAt()).toBeNull();
    });
});
