export const HIDDEN_CLASS = 'hidden';

const germanStrings = Object.freeze({
    dinoGameA11yAriaLabel: 'Dino-Pausengame',
    dinoGameA11yDescription: 'Leertaste oder Pfeil nach oben zum Springen, Pfeil nach unten zum Ducken',
    dinoGameA11yGameOver: 'Spiel beendet. Punktestand $1.',
    dinoGameA11yHighScore: 'Highscore $1.',
    dinoGameA11yJump: 'Springen',
    dinoGameA11yStartGame: 'Spiel gestartet',
    dinoGameA11ySpeedToggle: 'Reduzierte Geschwindigkeit',
    dinoGameA11yPaused: 'Spiel pausiert',
    dinoGameA11yResumed: 'Spiel fortgesetzt',
    dinoGameA11yHighScoreReset: 'Highscore gelöscht',
});

export function getA11yString(name) {
    return germanStrings[name] || '';
}
