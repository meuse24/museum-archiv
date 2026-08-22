// Copyright 2014 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
import { GeneratedSoundFx } from '../audio/generated_sound_fx.js';

const MUTE_KEY = 'museumArchiv.dino.muted.v1';
const RunnerSounds = Object.freeze({ BUTTON_PRESS: 'jump', HIT: 'hit', SCORE: 'achievement' });

export class AudioManager {
    constructor(config, storage = null) {
        this.config = config;
        this.storage = storage;
        this.audioContext = null;
        this.generatedSoundFx = null;
        this.muted = this.loadMuted();
    }
    getStorage() {
        if (this.storage) return this.storage;
        try { return window.localStorage; }
        catch { return null; }
    }
    loadMuted() {
        try { return this.getStorage()?.getItem(MUTE_KEY) === '1'; }
        catch { return false; }
    }
    loadSounds() { this.ensureReady(); }
    ensureReady() {
        if (this.muted) return null;
        if (!this.audioContext) {
            const AudioContextClass = window.AudioContext || window['webkitAudioContext'];
            if (!AudioContextClass) return null;
            try {
                this.audioContext = new AudioContextClass();
                this.generatedSoundFx = new GeneratedSoundFx(this.audioContext);
            }
            catch { return null; }
        }
        if (this.audioContext.state === 'suspended') void this.audioContext.resume();
        return this.generatedSoundFx;
    }
    playSound(sound) {
        if (this.muted || !sound) return;
        const effects = this.ensureReady();
        if (sound === RunnerSounds.BUTTON_PRESS) effects?.jump();
        if (sound === RunnerSounds.HIT) effects?.hit();
        if (sound === RunnerSounds.SCORE) effects?.achievement();
    }
    enableGeneratedSoundFx() { this.ensureReady(); }
    getGeneratedSoundFx() { return this.muted ? null : this.generatedSoundFx; }
    getSoundFx(sound) { return RunnerSounds[sound]; }
    isMuted() { return this.muted; }
    setMuted(muted) {
        this.muted = Boolean(muted);
        if (this.muted) this.stopAll();
        try { this.getStorage()?.setItem(MUTE_KEY, this.muted ? '1' : '0'); }
        catch { /* Storage is optional. */ }
    }
    stopAll() { this.generatedSoundFx?.stopAll(); }
    destroy() {
        this.stopAll();
        if (this.audioContext && this.audioContext.state !== 'closed') void this.audioContext.close();
        this.audioContext = null;
        this.generatedSoundFx = null;
    }
}

export { MUTE_KEY };
