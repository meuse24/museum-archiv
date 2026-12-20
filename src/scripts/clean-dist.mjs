import { rmSync } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const dest = path.join(root, 'dist');

const targets = [
  path.join(dest, 'assets'),
  path.join(dest, 'dino'),
  path.join(dest, '.vite'),
  path.join(dest, 'index.html'),
  path.join(dest, 'manifest.json'),
  path.join(dest, 'release.sha256'),
];

for (const target of targets) {
  rmSync(target, { recursive: true, force: true });
}
