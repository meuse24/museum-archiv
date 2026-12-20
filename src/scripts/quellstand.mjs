// Fingerabdruck aller Dateien, aus denen dist/ entsteht. Der Build legt ihn in
// dist/quellstand.txt ab, das Deployment erkennt damit ein veraltetes Paket.
// Bewusst kein Git-Commit: Nicht committete Aenderungen muessen ebenfalls auffallen.
//
//   node quellstand.mjs [Projektordner]   Exitcode 1, wenn dist/ nicht zum Quellstand passt
import { createHash } from 'crypto';
import { existsSync, readFileSync, readdirSync, statSync } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const client = [
  'src', 'dino', 'public', 'index.html', 'package.json', 'package-lock.json', 'vite.config.ts',
  'tsconfig.json', 'tsconfig.app.json', 'tsconfig.node.json',
  '.env', '.env.local', '.env.production', '.env.production.local',
].map((name) => `src/client/${name}`);
const inputs = [
  ...client, 'src/api', 'src/database/v2', 'src/config',
  'src/scripts/build.mjs', 'src/scripts/clean-dist.mjs', 'src/scripts/quellstand.mjs',
];
// Nicht im Paket enthalten. Aus config/ liefert der Build nur die Vorlagen aus.
const ignored = /^src\/api\/(?:tests|backups)\/|^src\/config\/(?!.*\.example\.php$)/;

export function quellstand(root) {
  const files = inputs.filter((name) => existsSync(path.join(root, name))).flatMap((name) => {
    const full = path.join(root, name);
    if (!statSync(full).isDirectory()) return [name];
    return readdirSync(full, { recursive: true, withFileTypes: true })
      .filter((entry) => entry.isFile())
      .map((entry) => path.relative(root, path.join(entry.parentPath, entry.name)).replaceAll('\\', '/'));
  });
  const hash = createHash('sha256');
  for (const name of files.filter((file) => !ignored.test(file)).sort()) {
    hash.update(`${name}\0${createHash('sha256').update(readFileSync(path.join(root, name))).digest('hex')}\n`);
  }
  return hash.digest('hex');
}

const self = fileURLToPath(import.meta.url);
if (process.argv[1] && path.resolve(process.argv[1]) === self) {
  const root = path.resolve(process.argv[2] ?? path.join(path.dirname(self), '..', '..'));
  const saved = path.join(root, 'dist', 'quellstand.txt');
  if (!existsSync(saved) || readFileSync(saved, 'utf8').trim() !== quellstand(root)) {
    console.error('dist/ passt nicht zum aktuellen Quellstand.');
    process.exit(1);
  }
}
