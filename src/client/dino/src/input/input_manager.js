// Copyright 2024 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.

const KEYCODES = {
    JUMP: [38, 32],
    DUCK: [40],
    RESTART: [13],
    FULLSCREEN: [70],
};
const SWIPE_THRESHOLD = 18;

export const InputEventType = Object.freeze({
    JUMP: 0,
    DUCK: 1,
    RESTART: 2,
    TOUCH_START: 3,
    A11Y_ACTIVATE: 4,
    FULLSCREEN: 5,
});

export class InputManager {
    /**
     * @param {HTMLElement} containerEl Spielflaeche mit dem Canvas.
     * @param {HTMLCanvasElement} canvas
     * @param {(event: object) => void} callback
     * @param {HTMLElement} [surface] Flaeche, die Zeigereingaben annimmt.
     *   Standardmaessig das gesamte Dokument: Wer auf einem kleinen Bildschirm
     *   spielt, verdeckt mit Finger oder Zeiger sonst genau das Spielfeld, das
     *   er im Blick behalten muss. Bedienelemente darin bleiben ausgenommen.
     */
    constructor(containerEl, canvas, callback, surface = undefined) {
        this.containerEl = containerEl;
        this.canvas = canvas;
        this.callback = callback;
        this.surface = surface ?? document.body;
        this.ignoredKeyTargets = new Set();
        this.abortController = null;
        this.activePointerId = null;
        this.pointerStartX = 0;
        this.pointerStartY = 0;
        this.pointerAction = null;
    }

    setIgnoredKeyTargets(targets) {
        this.ignoredKeyTargets = new Set(targets.filter(Boolean));
    }

    setTouchController() {
        // Pointer Events on the game container replaced the document-wide overlay.
    }

    startListening() {
        this.destroy();
        this.abortController = new AbortController();
        const options = { signal: this.abortController.signal };
        document.addEventListener('keydown', (event) => this.onKeyDown(event), options);
        document.addEventListener('keyup', (event) => this.onKeyUp(event), options);
        this.surface.addEventListener('pointerdown', (event) => this.onPointerDown(event), options);
        this.surface.addEventListener('pointermove', (event) => this.onPointerMove(event), options);
        this.surface.addEventListener('pointerup', (event) => this.onPointerUp(event), options);
        this.surface.addEventListener('pointercancel', (event) => this.onPointerCancel(event), options);
        this.surface.addEventListener('lostpointercapture', (event) => this.onPointerCancel(event), options);
        this.surface.addEventListener('contextmenu', (event) => this.onContextMenu(event), options);
    }

    onKeyDown(event) {
        if (this.shouldIgnoreKeyEvent(event)) return;
        if (KEYCODES.JUMP.includes(event.keyCode)) {
            event.preventDefault();
            this.callback({ type: InputEventType.JUMP, value: true, originalEvent: event });
        }
        else if (KEYCODES.DUCK.includes(event.keyCode)) {
            event.preventDefault();
            this.callback({ type: InputEventType.DUCK, value: true, originalEvent: event });
        }
        else if (KEYCODES.RESTART.includes(event.keyCode)) {
            this.callback({ type: InputEventType.RESTART, originalEvent: event });
        }
        else if (KEYCODES.FULLSCREEN.includes(event.keyCode)) {
            event.preventDefault();
            this.callback({ type: InputEventType.FULLSCREEN, originalEvent: event });
        }
    }

    onKeyUp(event) {
        if (this.shouldIgnoreKeyEvent(event)) return;
        if (KEYCODES.JUMP.includes(event.keyCode)) {
            this.callback({ type: InputEventType.JUMP, value: false, originalEvent: event });
        }
        else if (KEYCODES.DUCK.includes(event.keyCode)) {
            this.callback({ type: InputEventType.DUCK, value: false, originalEvent: event });
        }
    }

    onPointerDown(event) {
        if (!this.acceptsPointer(event)) return;
        if (event.pointerType === 'mouse') {
            if (event.button === 0) {
                event.preventDefault();
                this.callback({ type: InputEventType.JUMP, value: true, originalEvent: event });
            }
            else if (event.button === 2) {
                event.preventDefault();
                this.callback({ type: InputEventType.DUCK, value: true, originalEvent: event });
            }
            return;
        }
        if (this.activePointerId !== null) return;
        this.activePointerId = event.pointerId;
        this.pointerStartX = event.clientX;
        this.pointerStartY = event.clientY;
        this.pointerAction = null;
        this.surface.setPointerCapture?.(event.pointerId);
    }

    onPointerMove(event) {
        if (event.pointerId !== this.activePointerId || this.pointerAction) return;
        const deltaX = event.clientX - this.pointerStartX;
        const deltaY = event.clientY - this.pointerStartY;
        if (Math.abs(deltaY) < SWIPE_THRESHOLD || Math.abs(deltaY) < Math.abs(deltaX)) return;
        if (deltaY < 0) {
            this.pointerAction = 'jump';
            this.callback({ type: InputEventType.JUMP, value: true, originalEvent: event });
        }
        else {
            this.pointerAction = 'duck';
            this.callback({ type: InputEventType.DUCK, value: true, originalEvent: event });
        }
    }

    onPointerUp(event) {
        if (event.pointerType === 'mouse') {
            if (!this.acceptsPointer(event)) return;
            if (event.button === 0) this.callback({ type: InputEventType.JUMP, value: false, originalEvent: event });
            if (event.button === 2) this.callback({ type: InputEventType.DUCK, value: false, originalEvent: event });
            return;
        }
        if (event.pointerId !== this.activePointerId) return;
        if (!this.pointerAction) {
            this.callback({ type: InputEventType.JUMP, value: true, originalEvent: event });
            this.pointerAction = 'jump';
        }
        this.endPointerAction(event);
    }

    onPointerCancel(event) {
        if (event.pointerId === this.activePointerId) this.endPointerAction(event);
    }

    endPointerAction(event) {
        if (this.pointerAction === 'jump') {
            this.callback({ type: InputEventType.JUMP, value: false, originalEvent: event });
        }
        else if (this.pointerAction === 'duck') {
            this.callback({ type: InputEventType.DUCK, value: false, originalEvent: event });
        }
        this.activePointerId = null;
        this.pointerAction = null;
    }

    onContextMenu(event) {
        if (this.acceptsPointer(event)) {
            event.preventDefault();
        }
    }

    shouldIgnoreKeyEvent(event) {
        return this.ignoredKeyTargets.has(event.target) || this.isInteractiveTarget(event.target);
    }

    isInteractiveTarget(target) {
        if (!(target instanceof Element)) return false;
        // `label` gehoert dazu: Ein Klick auf die Beschriftung schaltet die
        // zugehoerige Option und darf nicht zusaetzlich als Sprung gelten.
        const interactive = target.closest('button, a, input, label, select, textarea, [role="button"]');
        return Boolean(interactive && interactive !== this.containerEl);
    }

    /** Nimmt die Eingabe an, sofern sie auf der Flaeche und nicht auf einem
     * Bedienelement liegt. */
    acceptsPointer(event) {
        const target = event.target;
        if (!(target instanceof Node) || !this.surface.contains(target)) return false;
        return !this.isInteractiveTarget(target);
    }

    destroy() {
        this.abortController?.abort();
        this.abortController = null;
        if (this.activePointerId !== null && this.pointerAction) {
            const type = this.pointerAction === 'jump' ? InputEventType.JUMP : InputEventType.DUCK;
            this.callback({ type, value: false, originalEvent: new Event('pointercancel') });
        }
        this.activePointerId = null;
        this.pointerAction = null;
    }
}
