export const DINO_PROTOCOL_SOURCE = 'museum-archiv-dino' as const;
export const DINO_PROTOCOL_VERSION = 1 as const;

export const DINO_PARENT_MESSAGE_TYPES = [
  'DINO_REQUEST_READY',
  'DINO_FOCUS',
  'DINO_PAUSE',
  'DINO_RESUME',
  'DINO_RESTART',
  'DINO_RESET_HIGH_SCORE',
  'DINO_SET_MUTED',
] as const;

export const DINO_CHILD_MESSAGE_TYPES = [
  'DINO_READY',
  'DINO_STATE_CHANGED',
  'DINO_ERROR',
] as const;

export const DINO_ERROR_CODES = [
  'INIT_FAILED',
  'SPRITE_1X_UNAVAILABLE',
  'ASSET_TIMEOUT',
  'INVALID_TEST_SEED',
] as const;

export type DinoMode = 'idle' | 'running' | 'paused' | 'crashed';
export type DinoErrorCode = (typeof DINO_ERROR_CODES)[number];

export type GameStateSnapshot = {
  coordinateSystem: 'logical canvas pixels; origin top-left; x right; y down';
  mode: DinoMode;
  viewport: { width: number; height: number };
  player: { x: number; y: number; jumping: boolean; ducking: boolean };
  obstacles: Array<{
    type: string;
    x: number;
    y: number;
    width: number;
    height: number;
  }>;
  score: number;
  highScore: number;
  /** Bestwert dieser Installation; 0, solange der Server nicht geantwortet hat. */
  sharedHighScore: number;
  /** ISO-Zeitpunkt des gemeinsamen Bestwerts, null ohne Serverantwort. */
  sharedHighScoreAt: string | null;
  speed: number;
  slowdown: boolean;
  muted: boolean;
};

type Envelope<TType extends string, TPayload = never> = {
  source: typeof DINO_PROTOCOL_SOURCE;
  version: typeof DINO_PROTOCOL_VERSION;
  type: TType;
} & ([TPayload] extends [never] ? object : { payload: TPayload });

export type DinoParentMessage =
  | Envelope<'DINO_REQUEST_READY'>
  | Envelope<'DINO_FOCUS'>
  | Envelope<'DINO_PAUSE'>
  | Envelope<'DINO_RESUME'>
  | Envelope<'DINO_RESTART'>
  | Envelope<'DINO_RESET_HIGH_SCORE'>
  | Envelope<'DINO_SET_MUTED', { muted: boolean }>;

export type DinoChildMessage =
  | Envelope<'DINO_READY', { muted: boolean; highScore: number }>
  | Envelope<'DINO_STATE_CHANGED', GameStateSnapshot>
  | Envelope<'DINO_ERROR', { code: DinoErrorCode; message: string }>;

export type DinoMessage = DinoParentMessage | DinoChildMessage;

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function hasExactKeys(value: Record<string, unknown>, keys: readonly string[]): boolean {
  const actual = Object.keys(value);
  return actual.length === keys.length && actual.every((key) => keys.includes(key));
}

function isFiniteNumber(value: unknown): value is number {
  return typeof value === 'number' && Number.isFinite(value);
}

function isNonNegativeInteger(value: unknown): value is number {
  return Number.isInteger(value) && isFiniteNumber(value) && value >= 0;
}

function hasEnvelope(value: unknown): value is Record<string, unknown> & {
  source: typeof DINO_PROTOCOL_SOURCE;
  version: typeof DINO_PROTOCOL_VERSION;
  type: string;
} {
  return isRecord(value)
    && value.source === DINO_PROTOCOL_SOURCE
    && value.version === DINO_PROTOCOL_VERSION
    && typeof value.type === 'string';
}

function isNoPayloadMessage(value: Record<string, unknown>): boolean {
  return hasExactKeys(value, ['source', 'version', 'type']);
}

function isMutedPayload(value: unknown): value is { muted: boolean } {
  return isRecord(value)
    && hasExactKeys(value, ['muted'])
    && typeof value.muted === 'boolean';
}

function isReadyPayload(value: unknown): value is { muted: boolean; highScore: number } {
  return isRecord(value)
    && hasExactKeys(value, ['muted', 'highScore'])
    && typeof value.muted === 'boolean'
    && isNonNegativeInteger(value.highScore);
}

function isViewport(value: unknown): value is GameStateSnapshot['viewport'] {
  return isRecord(value)
    && hasExactKeys(value, ['width', 'height'])
    && isFiniteNumber(value.width)
    && isFiniteNumber(value.height)
    && value.width > 0
    && value.height > 0;
}

function isPlayer(value: unknown): value is GameStateSnapshot['player'] {
  return isRecord(value)
    && hasExactKeys(value, ['x', 'y', 'jumping', 'ducking'])
    && isFiniteNumber(value.x)
    && isFiniteNumber(value.y)
    && typeof value.jumping === 'boolean'
    && typeof value.ducking === 'boolean';
}

/**
 * Der Zeitstempel kommt aus einer Datei auf dem Server und wird hier nur als
 * Anzeigewert weitergereicht. Geprueft wird deshalb die Laenge und dass sich
 * daraus ein Datum lesen laesst - nicht das genaue Format.
 */
function isSharedHighScoreTimestamp(value: unknown): value is string | null {
  if (value === null) return true;
  return typeof value === 'string'
    && value.length > 0
    && value.length <= 40
    && !Number.isNaN(Date.parse(value));
}

function isObstacle(value: unknown): value is GameStateSnapshot['obstacles'][number] {
  return isRecord(value)
    && hasExactKeys(value, ['type', 'x', 'y', 'width', 'height'])
    && typeof value.type === 'string'
    && value.type.length > 0
    && isFiniteNumber(value.x)
    && isFiniteNumber(value.y)
    && isFiniteNumber(value.width)
    && isFiniteNumber(value.height)
    && value.width > 0
    && value.height > 0;
}

export function isGameStateSnapshot(value: unknown): value is GameStateSnapshot {
  if (!isRecord(value) || !hasExactKeys(value, [
    'coordinateSystem', 'mode', 'viewport', 'player', 'obstacles',
    'score', 'highScore', 'sharedHighScore', 'sharedHighScoreAt',
    'speed', 'slowdown', 'muted',
  ])) return false;
  return value.coordinateSystem === 'logical canvas pixels; origin top-left; x right; y down'
    && ['idle', 'running', 'paused', 'crashed'].includes(String(value.mode))
    && isViewport(value.viewport)
    && isPlayer(value.player)
    && Array.isArray(value.obstacles)
    && value.obstacles.every(isObstacle)
    && isNonNegativeInteger(value.score)
    && isNonNegativeInteger(value.highScore)
    && isNonNegativeInteger(value.sharedHighScore)
    && isSharedHighScoreTimestamp(value.sharedHighScoreAt)
    && isFiniteNumber(value.speed)
    && value.speed >= 0
    && typeof value.slowdown === 'boolean'
    && typeof value.muted === 'boolean';
}

function isErrorPayload(value: unknown): value is { code: DinoErrorCode; message: string } {
  return isRecord(value)
    && hasExactKeys(value, ['code', 'message'])
    && DINO_ERROR_CODES.includes(value.code as DinoErrorCode)
    && typeof value.message === 'string'
    && value.message.length > 0
    && value.message.length <= 200;
}

export function isDinoParentMessage(value: unknown): value is DinoParentMessage {
  if (!hasEnvelope(value) || !DINO_PARENT_MESSAGE_TYPES.includes(value.type as never)) return false;
  if (value.type === 'DINO_SET_MUTED') {
    return hasExactKeys(value, ['source', 'version', 'type', 'payload'])
      && isMutedPayload(value.payload);
  }
  return isNoPayloadMessage(value);
}

export function isDinoChildMessage(value: unknown): value is DinoChildMessage {
  if (!hasEnvelope(value)
    || !DINO_CHILD_MESSAGE_TYPES.includes(value.type as never)
    || !hasExactKeys(value, ['source', 'version', 'type', 'payload'])) return false;
  if (value.type === 'DINO_READY') return isReadyPayload(value.payload);
  if (value.type === 'DINO_STATE_CHANGED') return isGameStateSnapshot(value.payload);
  return value.type === 'DINO_ERROR' && isErrorPayload(value.payload);
}
