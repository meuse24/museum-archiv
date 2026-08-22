// Copyright 2024 The Chromium Authors
// Use of this source code is governed by a BSD-style license that can be
// found in the LICENSE.chromium file.
import { assert } from '../utils/assert.js';
import { deepFreeze, DEFAULT_DIMENSIONS, FPS, IS_HIDPI } from '../config/constants.js';
import { CollisionBox } from '../config/offline_sprite_definitions.js';
import { getTimeStamp, random } from '../utils/utils.js';
/**
 * T-rex player config.
 */
export const defaultTrexConfig = deepFreeze({
    dropVelocity: -5,
    flashOff: 175,
    flashOn: 100,
    height: 47,
    heightDuck: 25,
    introDuration: 1500,
    speedDropCoefficient: 3,
    spriteWidth: 262,
    startXPos: 50,
    width: 44,
    widthDuck: 59,
    invertJump: false,
});
const slowJumpConfig = {
    gravity: 0.25,
    maxJumpHeight: 50,
    minJumpHeight: 45,
    initialJumpVelocity: -20,
};
const normalJumpConfig = {
    gravity: 0.6,
    maxJumpHeight: 30,
    minJumpHeight: 30,
    initialJumpVelocity: -10,
};
/**
 * Used in collision detection.
 */
const collisionBoxes = {
    ducking: [new CollisionBox(1, 18, 55, 25)],
    running: [
        new CollisionBox(22, 0, 17, 16),
        new CollisionBox(1, 18, 30, 9),
        new CollisionBox(10, 35, 14, 8),
        new CollisionBox(1, 24, 29, 5),
        new CollisionBox(5, 30, 21, 4),
        new CollisionBox(9, 34, 15, 4),
    ],
};
export var Status;
(function (Status) {
    Status[Status["CRASHED"] = 0] = "CRASHED";
    Status[Status["DUCKING"] = 1] = "DUCKING";
    Status[Status["JUMPING"] = 2] = "JUMPING";
    Status[Status["RUNNING"] = 3] = "RUNNING";
    Status[Status["WAITING"] = 4] = "WAITING";
})(Status || (Status = {}));
/**
 * Blinking coefficient.
 */
const BLINK_TIMING = 7000;
const FIRE_INTERVAL_MIN = 2000;
const FIRE_INTERVAL_MAX = 6000;
const FIRE_DURATION_MIN = 700;
const FIRE_DURATION_MAX = 1200;
const FIRE_FRAME_MS = 90;
/**
 * Animation config for different states.
 */
const animFrames = {
    [Status.WAITING]: {
        frames: [44, 0],
        msPerFrame: 1000 / 3,
    },
    [Status.RUNNING]: {
        frames: [88, 132],
        msPerFrame: 1000 / 12,
    },
    [Status.CRASHED]: {
        frames: [220],
        msPerFrame: 1000 / 60,
    },
    [Status.JUMPING]: {
        frames: [0],
        msPerFrame: 1000 / 60,
    },
    [Status.DUCKING]: {
        frames: [264, 323],
        msPerFrame: 1000 / 8,
    },
};
export class Trex {
    /**
     * T-rex game character.
     */
    constructor(canvas, spritePos, resourceProvider) {
        this.playingIntro = false;
        this.xPos = 0;
        this.yPos = 0;
        this.jumpCount = 0;
        this.ducking = false;
        this.blinkCount = 0;
        this.jumping = false;
        this.speedDrop = false;
        this.xInitialPos = 0;
        // Position when on the ground.
        this.groundYPos = 0;
        this.currentFrame = 0;
        this.currentAnimFrames = [];
        this.blinkDelay = 0;
        this.animStartTime = 0;
        this.timer = 0;
        this.msPerFrame = 1000 / FPS;
        // Current status.
        this.status = Status.WAITING;
        this.jumpVelocity = 0;
        this.reachedMinHeight = false;
        this.fireActive = false;
        this.fireTimer = 0;
        this.fireCooldown = 0;
        this.fireDuration = 0;
        this.nextFireDelay = this.getNextFireDelay();
        const canvasContext = canvas.getContext('2d');
        assert(canvasContext);
        this.canvasCtx = canvasContext;
        this.spritePos = spritePos;
        this.resourceProvider = resourceProvider;
        this.config = { ...defaultTrexConfig, ...normalJumpConfig };
        const runnerDefaultDimensions = DEFAULT_DIMENSIONS;
        const runnerBottomPadding = this.resourceProvider.getConfig().bottomPad;
        assert(runnerDefaultDimensions);
        assert(runnerBottomPadding);
        this.groundYPos = runnerDefaultDimensions.height - this.config.height -
            runnerBottomPadding;
        this.yPos = this.groundYPos;
        this.minJumpHeight = this.groundYPos - this.config.minJumpHeight;
        this.draw(0, 0);
        this.update(0, Status.WAITING);
    }
    /**
     * Assign the appropriate jump parameters based on the game speed.
     */
    enableSlowConfig() {
        const jumpConfig = this.resourceProvider.hasSlowdown ? slowJumpConfig : normalJumpConfig;
        this.config = { ...defaultTrexConfig, ...jumpConfig };
    }
    /**
     * Setter for the jump velocity.
     * The appropriate drop velocity is also set.
     */
    setJumpVelocity(setting) {
        this.config.initialJumpVelocity = -setting;
        this.config.dropVelocity = -setting / 2;
    }
    /**
     * Set the animation status.
     */
    update(deltaTime, status) {
        this.timer += deltaTime;
        // Update the status.
        if (status !== undefined) {
            this.status = status;
            this.currentFrame = 0;
            this.msPerFrame = animFrames[status].msPerFrame;
            this.currentAnimFrames = animFrames[status].frames;
            if (status === Status.WAITING) {
                this.animStartTime = getTimeStamp();
                this.setBlinkDelay();
            }
        }
        // Game intro animation, T-rex moves in from the left.
        if (this.playingIntro && this.xPos < this.config.startXPos) {
            this.xPos += Math.round((this.config.startXPos / this.config.introDuration) * deltaTime);
            this.xInitialPos = this.xPos;
        }
        if (this.status === Status.WAITING) {
            this.blink(getTimeStamp());
        }
        else {
            this.draw(this.currentAnimFrames[this.currentFrame], 0);
        }
        this.updateFire(deltaTime);
        // Update the frame position.
        if (this.timer >= this.msPerFrame) {
            this.currentFrame =
                this.currentFrame === this.currentAnimFrames.length - 1 ?
                    0 :
                    this.currentFrame + 1;
            this.timer = 0;
        }
        // Speed drop becomes duck if the down key is still being pressed.
        if (this.speedDrop && this.yPos === this.groundYPos) {
            this.speedDrop = false;
            this.setDuck(true);
        }
    }
    /**
     * Draw the t-rex to a particular position.
     */
    draw(x, y) {
        let sourceX = x;
        let sourceY = y;
        let sourceWidth = this.ducking && this.status !== Status.CRASHED ?
            this.config.widthDuck :
            this.config.width;
        let sourceHeight = this.config.height;
        const outputHeight = sourceHeight;
        const outputWidth = this.config.width;
        const runnerImageSprite = this.resourceProvider.getRunnerImageSprite();
        assert(runnerImageSprite);
        // Apply gold color filter to the dino
        this.canvasCtx.save();
        this.canvasCtx.filter = 'sepia(100%) saturate(300%) brightness(100%) hue-rotate(0deg)';
        if (IS_HIDPI) {
            sourceX *= 2;
            sourceY *= 2;
            sourceWidth *= 2;
            sourceHeight *= 2;
        }
        // Adjustments for sprite sheet position.
        sourceX += this.spritePos.x;
        sourceY += this.spritePos.y;
        // Ducking.
        if (this.ducking && this.status !== Status.CRASHED) {
            this.canvasCtx.drawImage(runnerImageSprite, sourceX, sourceY, sourceWidth, sourceHeight, this.xPos, this.yPos, this.config.widthDuck, outputHeight);
        }
        else {
            // Crashed whilst ducking. Trex is standing up so needs adjustment.
            if (this.ducking && this.status === Status.CRASHED) {
                this.xPos++;
            }
            // Standing / running
            this.canvasCtx.drawImage(runnerImageSprite, sourceX, sourceY, sourceWidth, sourceHeight, this.xPos, this.yPos, outputWidth, outputHeight);
        }
        this.canvasCtx.globalAlpha = 1;
        // Restore canvas state (remove gold filter)
        this.canvasCtx.restore();
        this.drawFire(outputWidth, outputHeight);
    }
    /**
     * Sets a random time for the blink to happen.
     */
    setBlinkDelay() {
        this.blinkDelay = Math.ceil(random() * BLINK_TIMING);
    }
    /**
     * Make t-rex blink at random intervals.
     * @param time Current time in milliseconds.
     */
    blink(time) {
        const deltaTime = time - this.animStartTime;
        if (deltaTime >= this.blinkDelay) {
            this.draw(this.currentAnimFrames[this.currentFrame], 0);
            if (this.currentFrame === 1) {
                // Set new random delay to blink.
                this.setBlinkDelay();
                this.animStartTime = time;
                this.blinkCount++;
            }
        }
    }
    /**
     * Initialise a jump.
     */
    startJump(speed) {
        if (!this.jumping) {
            this.update(0, Status.JUMPING);
            // Tweak the jump velocity based on the speed.
            this.jumpVelocity = this.config.initialJumpVelocity - (speed / 10);
            this.jumping = true;
            this.reachedMinHeight = false;
            this.speedDrop = false;
            if (this.config.invertJump) {
                this.minJumpHeight = this.groundYPos + this.config.minJumpHeight;
            }
        }
    }
    /**
     * Jump is complete, falling down.
     */
    endJump() {
        if (this.reachedMinHeight && this.jumpVelocity < this.config.dropVelocity) {
            this.jumpVelocity = this.config.dropVelocity;
        }
    }
    /**
     * Update frame for a jump.
     */
    updateJump(deltaTime) {
        const msPerFrame = animFrames[this.status].msPerFrame;
        const framesElapsed = deltaTime / msPerFrame;
        // Speed drop makes Trex fall faster.
        if (this.speedDrop) {
            this.yPos += Math.round(this.jumpVelocity * this.config.speedDropCoefficient * framesElapsed);
        }
        else if (this.config.invertJump) {
            this.yPos -= Math.round(this.jumpVelocity * framesElapsed);
        }
        else {
            this.yPos += Math.round(this.jumpVelocity * framesElapsed);
        }
        this.jumpVelocity += this.config.gravity * framesElapsed;
        // Minimum height has been reached.
        if (this.config.invertJump && (this.yPos > this.minJumpHeight) ||
            !this.config.invertJump && (this.yPos < this.minJumpHeight) ||
            this.speedDrop) {
            this.reachedMinHeight = true;
        }
        // Reached max height.
        if (this.config.invertJump && (this.yPos > -this.config.maxJumpHeight) ||
            !this.config.invertJump && (this.yPos < this.config.maxJumpHeight) ||
            this.speedDrop) {
            this.endJump();
        }
        // Back down at ground level. Jump completed.
        if ((this.config.invertJump && (this.yPos < this.groundYPos)) ||
            (!this.config.invertJump && (this.yPos > this.groundYPos))) {
            this.reset();
            this.jumpCount++;
            if (this.resourceProvider.hasAudioCues) {
                const generatedSoundFx = this.resourceProvider.getGeneratedSoundFx();
                assert(generatedSoundFx);
                generatedSoundFx.loopFootSteps();
            }
        }
    }
    /**
     * Set the speed drop. Immediately cancels the current jump.
     */
    setSpeedDrop() {
        this.speedDrop = true;
        this.jumpVelocity = 1;
    }
    setDuck(isDucking) {
        if (isDucking && this.status !== Status.DUCKING) {
            this.update(0, Status.DUCKING);
            this.ducking = true;
        }
        else if (this.status === Status.DUCKING) {
            this.update(0, Status.RUNNING);
            this.ducking = false;
        }
    }
    /**
     * Reset the t-rex to running at start of game.
     */
    reset() {
        this.xPos = this.xInitialPos;
        this.yPos = this.groundYPos;
        this.jumpVelocity = 0;
        this.jumping = false;
        this.ducking = false;
        this.update(0, Status.RUNNING);
        this.speedDrop = false;
        this.jumpCount = 0;
    }
    getNextFireDelay() {
        return FIRE_INTERVAL_MIN +
            Math.floor(random() * (FIRE_INTERVAL_MAX - FIRE_INTERVAL_MIN));
    }
    getNextFireDuration() {
        return FIRE_DURATION_MIN +
            Math.floor(random() * (FIRE_DURATION_MAX - FIRE_DURATION_MIN));
    }
    updateFire(deltaTime) {
        if (this.status === Status.WAITING || this.status === Status.CRASHED) {
            this.fireActive = false;
            this.fireTimer = 0;
            this.fireCooldown = 0;
            this.fireDuration = 0;
            this.nextFireDelay = this.getNextFireDelay();
            return;
        }
        if (this.fireActive) {
            this.fireTimer += deltaTime;
            if (this.fireTimer >= this.fireDuration) {
                this.fireActive = false;
                this.fireTimer = 0;
                this.fireCooldown = 0;
                this.fireDuration = 0;
                this.nextFireDelay = this.getNextFireDelay();
            }
            return;
        }
        this.fireCooldown += deltaTime;
        if (this.fireCooldown >= this.nextFireDelay) {
            this.fireActive = true;
            this.fireTimer = 0;
            this.fireDuration = this.getNextFireDuration();
            this.fireCooldown = 0;
        }
    }
    drawFire(outputWidth, outputHeight) {
        if (!this.fireActive || this.status === Status.CRASHED) {
            return;
        }
        const frame = Math.floor(this.fireTimer / FIRE_FRAME_MS) % 3;
        const baseLength = [14, 18, 12][frame];
        const baseHeight = [6, 7, 5][frame];
        const pixel = Math.max(2, Math.round(outputHeight * 0.08));
        const mouthX = Math.round(this.xPos + outputWidth);
        const mouthY = Math.round(this.yPos + outputHeight * 0.26);
        this.canvasCtx.save();
        this.canvasCtx.globalAlpha = 0.9;
        for (let i = 0; i < baseLength; i += pixel) {
            const t = i / baseLength;
            const color = t < 0.35 ? '#ffb347' : t < 0.7 ? '#ff8c2a' : '#ff6b1a';
            const jitter = (frame === 1 ? -1 : 0) + (i % (pixel * 2) === 0 ? -1 : 0);
            const h = Math.max(2, baseHeight - Math.round(t * baseHeight * 0.6));
            this.canvasCtx.fillStyle = color;
            this.canvasCtx.fillRect(mouthX + i, mouthY + jitter, pixel, h);
        }
        this.canvasCtx.restore();
    }
    getCollisionBoxes() {
        return this.ducking ? collisionBoxes.ducking : collisionBoxes.running;
    }
}
