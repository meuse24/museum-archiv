import { Runner } from './core/runner.js';
import { configureTestEnvironment, installTestApi } from './testing/test_api.js';
import { DinoHostBridge } from './integration/host_bridge.js';

const hostBridge = new DinoHostBridge();
if (window.parent !== window) document.documentElement.classList.add('embedded');

function renderError(error) {
    hostBridge.setError(error);
    Runner.destroyInstance();
    const errorContainer = document.getElementById('dino-error');
    const message = document.getElementById('dino-error-message');
    if (message) message.textContent = `${error.name}: ${error.message}`;
    errorContainer?.classList.remove('hidden');
    errorContainer?.focus();
}

async function initializeGame() {
    document.getElementById('reload-game')?.addEventListener('click', () => window.location.reload());
    try {
        const testEnvironment = configureTestEnvironment(window.location.search);
        const runner = await Runner.initializeInstance(
            '#main-content',
            undefined,
            { testMode: testEnvironment.testMode },
        );
        installTestApi(runner, testEnvironment);
        hostBridge.setReady(runner);
        document.getElementById('reset-high-score')?.addEventListener('click', () => {
            if (window.confirm('Highscore wirklich löschen?')) runner.resetHighScore();
        });
        const soundButton = document.getElementById('toggle-sound');
        const updateSoundButton = () => {
            if (soundButton) {
                soundButton.textContent = runner.getStateSnapshot().muted ? 'Sound an' : 'Sound aus';
            }
        };
        soundButton?.addEventListener('click', () => {
            runner.setMuted(!runner.getStateSnapshot().muted);
            updateSoundButton();
        });
        updateSoundButton();
    }
    catch (error) {
        renderError(error instanceof Error ? error : new Error('Unbekannter Initialisierungsfehler'));
    }
}

window.addEventListener('DOMContentLoaded', initializeGame, { once: true });
window.addEventListener('pagehide', () => {
    hostBridge.destroy();
    Runner.destroyInstance();
}, { once: true });
