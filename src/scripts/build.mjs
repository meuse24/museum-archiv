import { mkdirSync, rmSync, cpSync, existsSync, copyFileSync, writeFileSync } from 'fs';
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

// Die Integrationstests gehoeren nicht ins Deployment: Sie legen Testdaten an
// und wieder weg, und auf dem Webspace waeren sie per URL aufrufbar.
syncDir(
  path.join(root, 'src', 'api'),
  path.join(dest, 'api'),
  (src) => !/[\\/]api[\\/]tests([\\/]|$)/.test(src),
);

const htaccessSrc = path.join(root, 'src', 'client', 'public', '.htaccess');
const htaccessDest = path.join(dest, '.htaccess');
if (existsSync(htaccessSrc)) {
  copyFileSync(htaccessSrc, htaccessDest);
}

// dist/ ist ausschliesslich das Deployment-Paket. Waehrend src/config/
// db.profile.php fuer die Entwicklung auf 'local' steht, muss das Paket
// zwingend 'remote' mitbringen - sonst sucht der Server die lokale
// Konfiguration, die hier bewusst gar nicht mitkopiert wird.
writeFileSync(
  path.join(dest, 'config', 'db.profile.php'),
  "<?php\ndeclare(strict_types=1);\n\n// Vom Build gesetzt: dist/ laeuft immer gegen die Remote-Konfiguration\n// in config/db.remote.php.\nreturn 'remote';\n",
);

// Das Deployment-Paket bleibt beim lokalen Dateispeicher, bis WebDAV nach
// Sicherung und Durchstich bewusst aktiviert wird. Datenbank und Medienablage
// lassen sich damit unabhaengig umschalten.
writeFileSync(
  path.join(dest, 'config', 'storage.profile.php'),
  "<?php\ndeclare(strict_types=1);\n\n// Vom Build gesetzt: WebDAV erst nach erfolgreicher Abnahme bewusst aktivieren.\nreturn 'local';\n",
);

// Die Beilagen liegen im Webverzeichnis. Ausgeliefert werden sie
// ausschliesslich ueber die API, die Rechte und Downloadnamen setzt - der
// direkte Zugriff auf die Dateien wird deshalb gesperrt.
const uploads = path.join(dest, 'uploads');
mkdirSync(uploads, { recursive: true });
writeFileSync(
  path.join(uploads, '.htaccess'),
  '# Kein direkter Zugriff: Beilagen werden ueber die API ausgeliefert.\n'
  + '<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n'
  + '<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n',
);

console.log('? Build complete: dist/ is FTP-ready');
