// Copyright 2014 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
import { assert } from '../utils/assert.js';
import { DEFAULT_DIMENSIONS } from '../config/constants.js';

/** Layout and resize lifecycle for the logical game viewport. */
export class LayoutManager {
    constructor(outerContainerEl, config) {
        this.outerContainerEl = outerContainerEl;
        this.config = config;
        this.containerEl = null;
        this.canvasEl = null;
        this.dimensions = { ...DEFAULT_DIMENSIONS };
        this.resizeFrameId = 0;
        this.resizeObserver = null;
    }

    attach(containerEl, canvasEl) {
        assert(!this.containerEl, 'LayoutManager.attach darf nur einmal aufgerufen werden.');
        this.containerEl = containerEl;
        this.canvasEl = canvasEl;
    }

    observe(callback) {
        if ('ResizeObserver' in window) {
            this.resizeObserver = new ResizeObserver(() => this.debounceResize(callback));
            this.resizeObserver.observe(this.outerContainerEl);
        }
    }

    getDimensions() {
        return this.dimensions;
    }

    debounceResize(adjustCallback) {
        if (this.resizeFrameId) return;
        this.resizeFrameId = requestAnimationFrame(() => {
            this.resizeFrameId = 0;
            adjustCallback();
        });
    }

    adjustDimensions(callback) {
        assert(this.containerEl, 'LayoutManager ist noch nicht angehängt.');
        assert(this.canvasEl, 'LayoutManager besitzt noch kein Canvas.');
        const boxStyles = window.getComputedStyle(this.outerContainerEl);
        const paddingLeft = Number.parseFloat(boxStyles.paddingLeft) || 0;
        const paddingRight = Number.parseFloat(boxStyles.paddingRight) || 0;
        const availableWidth = this.outerContainerEl.offsetWidth - paddingLeft - paddingRight;
        const targetWidth = Math.max(1, Math.min(DEFAULT_DIMENSIONS.width, availableWidth || DEFAULT_DIMENSIONS.width));
        this.dimensions = { width: targetWidth, height: DEFAULT_DIMENSIONS.height };

        callback.updateCanvasSize(this.dimensions.width, this.dimensions.height);
        this.containerEl.style.width = `${this.dimensions.width}px`;
        this.containerEl.style.height = `${this.dimensions.height}px`;
        callback.updateEntities(this.dimensions);
    }

    getWidth() {
        return this.dimensions.width;
    }

    destroy() {
        if (this.resizeFrameId) cancelAnimationFrame(this.resizeFrameId);
        this.resizeFrameId = 0;
        this.resizeObserver?.disconnect();
        this.resizeObserver = null;
    }
}
