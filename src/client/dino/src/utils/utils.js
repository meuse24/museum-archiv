// Copyright 2025 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
import { IS_IOS } from '../config/constants.js';
/** @type {() => number} */
let randomSource = Math.random;
/** @type {() => number} */
let timeSource = () => IS_IOS ? new Date().getTime() : performance.now();

/** @param {() => number} source */
export function setRandomSource(source) {
    randomSource = source;
}

/** @param {() => number} source */
export function setTimeSource(source) {
    timeSource = source;
}

export function random() {
    return randomSource();
}

/**
 * @param {number} min
 * @param {number} max
 */
export function getRandomNum(min, max) {
    return Math.floor(random() * (max - min + 1)) + min;
}
/**
 * Return the current timestamp.
 */
export function getTimeStamp() {
    return timeSource();
}
