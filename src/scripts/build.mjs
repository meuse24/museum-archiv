import { mkdirSync, rmSync, cpSync, existsSync, copyFileSync } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const dest = path.join(root, 'dist');

mkdirSync(dest, { recursive: true });

const syncDir = (srcDir, destDir, filter) => {
  rmSync(destDir, { recursive: true, force: true });
  cpSync(srcDir, destDir, { recursive: true, force: true, filter });
};

syncDir(
  path.join(root, 'src', 'config'),
  path.join(dest, 'config'),
  (src) => path.basename(src) !== 'db.local.php'
);

syncDir(path.join(root, 'src', 'api'), path.join(dest, 'api'));
syncDir(path.join(root, 'src', 'lib'), path.join(dest, 'lib'));

const htaccessSrc = path.join(root, 'src', 'client', 'public', '.htaccess');
const htaccessDest = path.join(dest, '.htaccess');
if (existsSync(htaccessSrc)) {
  copyFileSync(htaccessSrc, htaccessDest);
}

console.log('? Build complete: dist/ is FTP-ready');
