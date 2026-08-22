// Copyright 2024 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
// TODO(salg): Use preprocessor to filter IOS code at build time.
export const IS_IOS = /iPad|iPhone|iPod/.test(window.navigator.userAgent) ||
    (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
export const IS_HIDPI = window.devicePixelRatio > 1;
export const IS_MOBILE = window.navigator.maxTouchPoints > 0 ||
    window.matchMedia?.('(pointer: coarse)').matches === true;
export const IS_RTL = document.documentElement.dir === 'rtl';
// Frames per second.
export const FPS = 60;
/**
 * @template {object} T
 * @param {T} value
 * @returns {Readonly<T>}
 */
export function deepFreeze(value) {
    for (const property of Object.values(value)) {
        if (property && typeof property === 'object' && !Object.isFrozen(property)) deepFreeze(property);
    }
    return Object.freeze(value);
}
export const DEFAULT_DIMENSIONS = deepFreeze({
    width: 600,
    height: 150,
});
export function isHiDpi() {
    return window.devicePixelRatio > 1;
}
