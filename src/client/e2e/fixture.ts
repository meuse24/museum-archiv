import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const projectRoot = fileURLToPath(new URL('../../../', import.meta.url));

/** Root-Passwort aus .env; die Fixture baut damit die eigene Datenbank museum_e2e neu auf. */
function rootPassword(): string {
  const line = readFileSync(new URL('../../../.env', import.meta.url), 'utf8')
    .split(/\r?\n/)
    .find((entry) => entry.startsWith('MUSEUM_DB_ROOT_PASSWORD='));
  if (!line) throw new Error('MUSEUM_DB_ROOT_PASSWORD fehlt in .env');
  return line.slice('MUSEUM_DB_ROOT_PASSWORD='.length);
}

/**
 * Datenbank und Ablage kommen aus der Container-Umgebung. Das Backend muss
 * dafür mit docker-compose.e2e.yml laufen, sonst verweigert die Fixture.
 */
export function runFixture(action: 'prepare' | 'cleanup'): string {
  const args = ['compose', 'exec', '-T', '-u', 'www-data'];
  const env = { ...process.env };
  if (action === 'prepare') {
    // Nur der Variablenname steht in der Kommandozeile, der Wert kommt aus der Umgebung.
    env.MUSEUM_TEST_DB_ROOT_PASS = rootPassword();
    args.push('-e', 'MUSEUM_TEST_DB_ROOT_PASS');
  }
  args.push('backend', 'php', '/var/www/html/src/api/tests/e2e/fixture.php', action);
  return execFileSync('docker', args, {
    cwd: projectRoot,
    encoding: 'utf8',
    env,
    stdio: ['ignore', 'pipe', 'inherit'],
  }).trim();
}
