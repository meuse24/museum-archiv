/**
 * Farbentscheidungen des Museum-Archivs fuer das Pausengame.
 *
 * Die Chromium-Sprites sind einfarbig grau. Eingefaerbt werden sie beim
 * Zeichnen ueber `CanvasRenderingContext2D.filter`; die Ketten stehen deshalb
 * hier zusammen und nicht verstreut in den Entitaeten. Wer eine Farbe aendern
 * will, aendert sie an genau einer Stelle.
 *
 * Der Himmel gehoert zum Spielfeld und wird vom Canvas selbst gemalt - er ist
 * nicht transparent. Die goldene Flaeche um das Spielfeld herum ist davon
 * unabhaengig und steht in styles/dino.css als `--dino-card`.
 */

export const SKY_COLOR = '#c5ebff';
export const GRASS_COLOR = '#ecf8e6';
export const SUN_COLOR = '#fff3b0';
export const SUN_GLOW_COLOR = '#fff7d6';

/**
 * Der Dino greift das Gold der Karte auf, faellt aber satter aus: Der Sprite
 * wird damit zu rgb(206,159,47), einem klassischen Goldton. Das blasse
 * Kartengold selbst waere gegen den hellen Himmel kaum zu lesen.
 */
export const TREX_FILTER = 'sepia(100%) saturate(300%) brightness(160%) hue-rotate(5deg)';

export const CLOUD_FILTER = 'sepia(100%) saturate(500%) brightness(70%) hue-rotate(180deg)';
export const GROUND_FILTER = 'sepia(100%) saturate(500%) brightness(80%) hue-rotate(60deg)';
export const CACTUS_FILTER = 'sepia(100%) saturate(900%) brightness(135%) hue-rotate(90deg)';
export const SCORE_FILTER = 'sepia(100%) saturate(900%) brightness(130%) hue-rotate(350deg)';
