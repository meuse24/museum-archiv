import { mkdirSync, rmSync, writeFileSync } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
import { quellstand } from './quellstand.mjs';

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

// Vor dem Build erfasst: Aendert sich waehrenddessen eine Quelle, gilt das Paket als veraltet.
mkdirSync(dest, { recursive: true });
writeFileSync(path.join(dest, 'quellstand.txt'), `${quellstand(root)}\n`);
