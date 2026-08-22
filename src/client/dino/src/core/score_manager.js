// Copyright 2014 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
import { HighScoreStore } from '../persistence/high_score_store.js';

const DISTANCE_COEFFICIENT = 0.025;
const MAX_SCORE = 999999;

/**
 * Fuehrt zwei Bestwerte: den origin-lokalen des Geraets und den gemeinsamen
 * dieser Installation. Angezeigt wird stets der groessere von beiden - so
 * ueberlebt der Rekord einen geleerten Browserspeicher, ohne dass ein fremder
 * Wert den eigenen im localStorage ueberschreibt.
 */
export class ScoreManager {
    /**
     * @typedef {{ score: number, updatedAt: string | null }} SharedHighScore
     * @param {HighScoreStore} [store]
     * @param {{ load: () => Promise<SharedHighScore | null>, submit: (score: number) => Promise<SharedHighScore | null> } | null} [remote]
     */
    constructor(store = new HighScoreStore(), remote = null) {
        this.store = store;
        this.remote = remote;
        this.localBest = 0;
        this.remoteBest = 0;
        this.remoteUpdatedAt = null;
    }

    loadHighScore(distanceMeter) {
        this.localBest = this.store.load();
        distanceMeter.setHighScoreValue(this.getHighestScore());
        return this.getHighestScore();
    }

    /**
     * Uebernimmt einen Lauf. Nur ein persoenlicher Rekord wird lokal
     * gespeichert; die Meldung an den Server laeuft im Hintergrund.
     */
    saveHighScore(distanceRan, distanceMeter) {
        const visibleScore = Math.max(0, Math.min(MAX_SCORE, Math.round(distanceRan * DISTANCE_COEFFICIENT)));
        if (visibleScore > this.localBest) {
            this.localBest = visibleScore;
            this.store.save(visibleScore);
        }
        distanceMeter.setHighScoreValue(this.getHighestScore());
        return this.getHighestScore();
    }

    /**
     * Setzt den eigenen Bestwert zurueck. Der gemeinsame Rekord dieser
     * Installation bleibt bewusst bestehen; er ist der Zweck des Servers.
     */
    clearHighScore(distanceMeter) {
        this.localBest = 0;
        this.store.clear();
        distanceMeter.resetHighScore();
        if (this.remoteBest > 0) {
            distanceMeter.setHighScoreValue(this.remoteBest);
        }
    }

    getHighestScore() {
        return Math.max(this.localBest, this.remoteBest);
    }

    getPersonalBest() {
        return this.localBest;
    }

    getSharedBest() {
        return this.remoteBest;
    }

    /** ISO-Zeitpunkt des gemeinsamen Bestwerts, null ohne Serverantwort. */
    getSharedUpdatedAt() {
        return this.remoteUpdatedAt;
    }

    /**
     * Uebernimmt eine Serverantwort. Ein kleinerer Wert kann nicht vorkommen -
     * der Server senkt den Bestwert nie -, wird aber sicherheitshalber ignoriert.
     *
     * @param {SharedHighScore | null} answer
     */
    acceptShared(answer) {
        if (answer === null || answer.score < this.remoteBest) return;
        this.remoteBest = answer.score;
        this.remoteUpdatedAt = answer.updatedAt;
    }

    /**
     * Holt den gemeinsamen Bestwert und traegt einen hoeheren lokalen Wert
     * dorthin nach. Ohne erreichbaren Server bleibt alles beim Alten.
     *
     * @returns {Promise<number | null>} Anzeigewert nach dem Abgleich, null ohne Serverantwort
     */
    async syncSharedHighScore(distanceMeter) {
        if (!this.remote) return null;
        const remote = await this.remote.load();
        if (remote === null) return null;
        this.acceptShared(remote);
        if (this.localBest > this.remoteBest) {
            this.acceptShared(await this.remote.submit(this.localBest));
        }
        distanceMeter.setHighScoreValue(this.getHighestScore());
        return this.getHighestScore();
    }

    /**
     * Meldet einen gerade gelaufenen Wert. Die Antwort kann hoeher ausfallen,
     * wenn zwischenzeitlich jemand anderes besser war.
     *
     * @returns {Promise<number | null>} Anzeigewert nach dem Abgleich, null ohne Serverantwort
     */
    async submitSharedHighScore(score, distanceMeter) {
        if (!this.remote || score <= this.remoteBest) return null;
        const accepted = await this.remote.submit(score);
        if (accepted === null) return null;
        this.acceptShared(accepted);
        distanceMeter.setHighScoreValue(this.getHighestScore());
        return this.getHighestScore();
    }
}

export { DISTANCE_COEFFICIENT, MAX_SCORE };
