// Copyright 2014 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
import { spriteDefinitionByType } from '../config/offline_sprite_definitions.js';
import { isHiDpi } from '../config/constants.js';

const ASSET_TIMEOUT_MS = 5000;
const SPRITE_1X_URL = new URL('../../assets/sprite-1x.png', import.meta.url).href;
const SPRITE_2X_URL = new URL('../../assets/sprite-2x.png', import.meta.url).href;

export class DinoAssetError extends Error {
    constructor(code, message) {
        super(message);
        this.name = code;
        this.code = code;
    }
}

/** Owns loading and disposing the two Vite-managed sprite assets. */
export class AssetManager {
    constructor(loadImage) {
        this.loadImage = loadImage || this.fetchImage.bind(this);
        this.imageSprite = null;
        this.origImageSprite = null;
        this.spriteDef = null;
        this.spriteDefinition = spriteDefinitionByType.original;
        this.objectUrls = new Set();
    }

    async loadImages() {
        let image1x;
        try {
            image1x = await this.loadImage(SPRITE_1X_URL, 'SPRITE_1X_UNAVAILABLE');
        }
        catch (error) {
            if (error instanceof DinoAssetError) throw error;
            throw new DinoAssetError('SPRITE_1X_UNAVAILABLE', 'Das Dino-Sprite in einfacher Auflösung fehlt.');
        }

        let image2x = null;
        try {
            image2x = await this.loadImage(SPRITE_2X_URL, 'ASSET_TIMEOUT');
        }
        catch {
            image2x = null;
        }

        const use2x = isHiDpi() && image2x !== null;
        this.imageSprite = use2x ? image2x : image1x;
        this.origImageSprite = this.imageSprite;
        this.spriteDef = use2x ? this.spriteDefinition.hdpi : this.spriteDefinition.ldpi;
    }

    async fetchImage(url, errorCode) {
        const controller = new AbortController();
        let timedOut = false;
        const timeout = window.setTimeout(() => {
            timedOut = true;
            controller.abort();
        }, ASSET_TIMEOUT_MS);
        try {
            const response = await fetch(url, { signal: controller.signal });
            if (!response.ok) {
                throw new DinoAssetError(errorCode, 'Das Dino-Sprite konnte nicht geladen werden.');
            }
            const objectUrl = URL.createObjectURL(await response.blob());
            this.objectUrls.add(objectUrl);
            return await this.decodeImage(objectUrl, errorCode);
        }
        catch (error) {
            if (timedOut) {
                throw new DinoAssetError('ASSET_TIMEOUT', 'Das Laden der Dino-Grafik hat zu lange gedauert.');
            }
            if (error instanceof DinoAssetError) throw error;
            throw new DinoAssetError(errorCode, 'Das Dino-Sprite konnte nicht geladen werden.');
        }
        finally {
            window.clearTimeout(timeout);
        }
    }

    decodeImage(url, errorCode) {
        return new Promise((resolve, reject) => {
            const image = new Image();
            image.alt = '';
            image.addEventListener('load', () => {
                if (image.naturalWidth > 0) resolve(image);
                else reject(new DinoAssetError(errorCode, 'Das Dino-Sprite ist ungültig.'));
            }, { once: true });
            image.addEventListener('error', () => {
                reject(new DinoAssetError(errorCode, 'Das Dino-Sprite konnte nicht dekodiert werden.'));
            }, { once: true });
            image.src = url;
        });
    }

    getSpriteDef() { return this.spriteDef; }
    getSpriteDefinition() { return this.spriteDefinition; }
    getOrigImageSprite() { return this.origImageSprite; }
    getRunnerImageSprite() { return this.imageSprite; }

    destroy() {
        for (const url of this.objectUrls) URL.revokeObjectURL(url);
        this.objectUrls.clear();
        this.imageSprite = null;
        this.origImageSprite = null;
    }
}
