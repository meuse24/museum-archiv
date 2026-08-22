import {
    DINO_ERROR_CODES,
    DINO_PROTOCOL_SOURCE,
    DINO_PROTOCOL_VERSION,
    isDinoParentMessage,
} from '../../../src/shared/dinoProtocol.ts';

// Keep a small margin above the theoretical 250 ms boundary so browser timer
// rounding cannot produce more than four running updates in one second.
const STATE_INTERVAL_MS = 275;

/** Versioned, same-origin bridge between the standalone game and its host. */
export class DinoHostBridge {
    constructor() {
        this.runner = null;
        this.readyRequested = false;
        this.lastStateSentAt = 0;
        this.lastMode = null;
        this.lastSerializedSnapshot = '';
        this.pendingSnapshot = null;
        this.pendingTimer = 0;
        this.unsubscribe = null;
        this.controller = new AbortController();
        window.addEventListener('message', (event) => this.onMessage(event), {
            signal: this.controller.signal,
        });
    }

    isEmbedded() {
        return window.parent !== window;
    }

    post(type, payload) {
        if (!this.isEmbedded()) return;
        const message = {
            source: DINO_PROTOCOL_SOURCE,
            version: DINO_PROTOCOL_VERSION,
            type,
            ...(payload === undefined ? {} : { payload }),
        };
        window.parent.postMessage(message, window.location.origin);
    }

    setReady(runner) {
        this.runner = runner;
        this.unsubscribe = runner.subscribeStateChanges((snapshot) => this.queueState(snapshot));
        this.postReady();
    }

    postReady() {
        if (!this.runner) return;
        const snapshot = this.runner.getStateSnapshot();
        this.post('DINO_READY', { muted: snapshot.muted, highScore: snapshot.highScore });
        this.readyRequested = false;
    }

    setError(error) {
        const requestedCode = typeof error?.name === 'string' ? error.name : 'INIT_FAILED';
        const code = DINO_ERROR_CODES.includes(requestedCode) ? requestedCode : 'INIT_FAILED';
        const messages = {
            INIT_FAILED: 'Das Dino-Spiel konnte nicht gestartet werden.',
            SPRITE_1X_UNAVAILABLE: 'Die Dino-Grafik konnte nicht geladen werden.',
            ASSET_TIMEOUT: 'Das Laden der Dino-Grafik hat zu lange gedauert.',
            INVALID_TEST_SEED: 'Der Test-Seed ist ungültig.',
        };
        this.post('DINO_ERROR', { code, message: messages[code] });
    }

    onMessage(event) {
        if (event.origin !== window.location.origin || event.source !== window.parent) return;
        if (!isDinoParentMessage(event.data)) return;
        if (event.data.type === 'DINO_REQUEST_READY') {
            this.readyRequested = true;
            this.postReady();
            return;
        }
        if (!this.runner) return;
        switch (event.data.type) {
            case 'DINO_FOCUS':
                this.runner.focusGame();
                break;
            case 'DINO_PAUSE':
                this.runner.pause();
                break;
            case 'DINO_RESUME':
                this.runner.resume();
                break;
            case 'DINO_RESTART':
                this.runner.restart();
                break;
            case 'DINO_RESET_HIGH_SCORE':
                this.runner.resetHighScore();
                break;
            case 'DINO_SET_MUTED':
                this.runner.setMuted(event.data.payload.muted);
                break;
        }
    }

    queueState(snapshot) {
        const serialized = JSON.stringify(snapshot);
        if (serialized === this.lastSerializedSnapshot) return;
        const now = performance.now();
        const modeChanged = snapshot.mode !== this.lastMode;
        if (snapshot.mode !== 'running' || modeChanged || now - this.lastStateSentAt >= STATE_INTERVAL_MS) {
            this.sendState(snapshot, now);
            return;
        }
        this.pendingSnapshot = snapshot;
        if (!this.pendingTimer) {
            this.pendingTimer = window.setTimeout(() => {
                this.pendingTimer = 0;
                if (this.pendingSnapshot) this.sendState(this.pendingSnapshot, performance.now());
            }, Math.max(0, STATE_INTERVAL_MS - (now - this.lastStateSentAt)));
        }
    }

    sendState(snapshot, now) {
        if (this.pendingTimer) window.clearTimeout(this.pendingTimer);
        this.pendingTimer = 0;
        this.pendingSnapshot = null;
        this.lastStateSentAt = now;
        this.lastMode = snapshot.mode;
        this.lastSerializedSnapshot = JSON.stringify(snapshot);
        this.post('DINO_STATE_CHANGED', snapshot);
    }

    destroy() {
        this.controller.abort();
        this.unsubscribe?.();
        if (this.pendingTimer) window.clearTimeout(this.pendingTimer);
        this.pendingTimer = 0;
    }
}
