import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const projectRoot = fileURLToPath(new URL('../../../', import.meta.url));

export function runFixture(action: 'prepare' | 'cleanup'): string {
  return execFileSync(
    'docker',
    [
      'compose',
      'exec',
      '-T',
      '-u',
      'www-data',
      '-e',
      'MUSEUM_DB_NAME=museum_v2',
      'backend',
      'php',
      '/var/www/html/src/api/tests/e2e/fixture.php',
      action,
    ],
    { cwd: projectRoot, encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] },
  ).trim();
}
