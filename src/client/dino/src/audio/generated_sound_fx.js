// Copyright 2024 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.

/** Oscillator-only game sounds. */
export class GeneratedSoundFx {
    constructor(context) {
        this.context = context;
        this.bgSoundIntervalId = 0;
    }
    playNote(frequency, duration, volume = 0.04, delay = 0) {
        if (this.context.state !== 'running') return;
        const start = this.context.currentTime + delay;
        const oscillator = this.context.createOscillator();
        const gain = this.context.createGain();
        oscillator.type = 'triangle';
        oscillator.frequency.setValueAtTime(frequency, start);
        gain.gain.setValueAtTime(volume, start);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
        oscillator.connect(gain).connect(this.context.destination);
        oscillator.start(start);
        oscillator.stop(start + duration);
    }
    jump() {
        this.playNote(660, 0.08, 0.05);
        this.playNote(880, 0.12, 0.04, 0.07);
    }
    hit() {
        this.playNote(150, 0.22, 0.08);
        this.playNote(90, 0.28, 0.06, 0.05);
    }
    achievement() {
        this.playNote(880, 0.08, 0.05);
        this.playNote(1175, 0.1, 0.05, 0.08);
        this.playNote(1568, 0.14, 0.05, 0.17);
    }
    background() {
        this.stopAll();
        this.bgSoundIntervalId = window.setInterval(() => this.playNote(74, 0.04, 0.018), 280);
    }
    cancelFootSteps() { this.stopAll(); }
    stopAll() {
        if (this.bgSoundIntervalId) window.clearInterval(this.bgSoundIntervalId);
        this.bgSoundIntervalId = 0;
    }
}
