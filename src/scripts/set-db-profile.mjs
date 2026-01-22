import { writeFileSync } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const profile = process.argv[2];
if (profile !== 'local' && profile !== 'remote') {
  console.error('Usage: node set-db-profile.mjs local|remote');
  process.exit(1);
}

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const target = path.join(root, 'config', 'db.profile.php');
const body = `<?php\ndeclare(strict_types=1);\n\nreturn '${profile}';\n`;
writeFileSync(target, body, { encoding: 'ascii' });
console.log(`DB-Profil gesetzt: ${profile}`);
