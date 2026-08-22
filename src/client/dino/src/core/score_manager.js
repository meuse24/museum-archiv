// Copyright 2014 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
import { HighScoreStore } from '../persistence/high_score_store.js';

const DISTANCE_COEFFICIENT = 0.025;

/** Tracks the visible score unit and delegates persistence to HighScoreStore. */
export class ScoreManager {
    constructor(store = new HighScoreStore()) {
        this.store = store;
        this.highestScore = 0;
    }

    loadHighScore(distanceMeter) {
        this.highestScore = this.store.load();
        distanceMeter.setHighScoreValue(this.highestScore);
        return this.highestScore;
    }

    saveHighScore(distanceRan, distanceMeter) {
        const visibleScore = Math.max(0, Math.min(999999, Math.round(distanceRan * DISTANCE_COEFFICIENT)));
        this.highestScore = visibleScore;
        distanceMeter.setHighScoreValue(visibleScore);
        this.store.save(visibleScore);
        return visibleScore;
    }

    clearHighScore(distanceMeter) {
        this.highestScore = 0;
        this.store.clear();
        distanceMeter.resetHighScore();
    }

    getHighestScore() {
        return this.highestScore;
    }
}
