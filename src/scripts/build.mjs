import { createHash } from 'crypto';
import { mkdirSync, rmSync, cpSync, existsSync, copyFileSync, readFileSync, readdirSync, statSync, writeFileSync } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const dest = path.join(root, 'dist');

mkdirSync(dest, { recursive: true });

const composerAutoload = path.join(root, 'src', 'api', 'vendor', 'autoload.php');
if (!existsSync(composerAutoload)) {
  throw new Error('Backend-Abhaengigkeiten fehlen: cd src/api && composer install --no-dev --optimize-autoloader');
}

const syncDir = (srcDir, destDir, filter) => {
  rmSync(destDir, { recursive: true, force: true });
  cpSync(srcDir, destDir, { recursive: true, force: true, filter });
};

// Nur explizit freigegebene Vorlagen und statische Vorgaben ausliefern.
const configDest = path.join(dest, 'config');
rmSync(configDest, { recursive: true, force: true });
mkdirSync(configDest, { recursive: true });
for (const name of [
  'db.remote.example.php', 'mail.remote.example.php', 'webdav.remote.example.php',
  'log.remote.example.php', 'storage.profile.example.php', 'system.profile.example.php',
]) {
  copyFileSync(path.join(root, 'src', 'config', name), path.join(configDest, name));
}
writeFileSync(path.join(configDest, 'debug.php'), "<?php\ndeclare(strict_types=1);\nreturn false;\n");

// Die Integrationstests gehoeren nicht ins Deployment: Sie legen Testdaten an
// und wieder weg, und auf dem Webspace waeren sie per URL aufrufbar.
// Ebenso lokale Sicherungen: ein Dump im Paket waere ein Datenleck.
syncDir(
  path.join(root, 'src', 'api'),
  path.join(dest, 'api'),
  (src) => !/[\\/]api[\\/](tests|backups)([\\/]|$)/.test(src),
);

// Schema, Verifikation und Vorwaertsmigrationen gehoeren zum Release. So ist
// der Migrationsrunner im Paket nicht von separat hochgeladenen SQL-Dateien
// abhaengig und eine Neuinstallation verwendet exakt den Stand des Codes.
syncDir(
  path.join(root, 'src', 'database', 'v2'),
  path.join(dest, 'database', 'v2'),
);

const requiredDatabaseFiles = [
  '01_ddl.sql',
  '02_seed.sql',
  '03_verify.sql',
  'demo-uebergabe.pdf',
  'migrations/20260815_01_email_auth_expand.sql',
  'migrations/20260815_02_email_auth_enforce.sql',
];
for (const name of requiredDatabaseFiles) {
  if (!existsSync(path.join(dest, 'database', 'v2', name))) {
    throw new Error(`Datenbankdatei fehlt im Deployment-Paket: ${name}`);
  }
}
const packagedDdl = readFileSync(path.join(dest, 'database', 'v2', '01_ddl.sql'), 'utf8').replace(/\s+/g, ' ');
for (const marker of ['email VARCHAR(254) NOT NULL', 'email_verified_at DATETIME NULL', 'CREATE TABLE benutzer_token', 'uq_benutzer_email']) {
  if (!packagedDdl.includes(marker)) {
    throw new Error(`Aktuelles E-Mail-Schema fehlt im Deployment-DDL: ${marker}`);
  }
}

const htaccessSrc = path.join(root, 'src', 'client', 'public', '.htaccess');
const htaccessDest = path.join(dest, '.htaccess');
if (existsSync(htaccessSrc)) {
  copyFileSync(htaccessSrc, htaccessDest);
}

const dinoSource = path.join(root, 'src', 'client', 'dino');
const dinoDest = path.join(dest, 'dino');
for (const name of ['README.md', 'LICENSE.chromium']) {
  const source = path.join(dinoSource, name);
  if (!existsSync(source)) throw new Error(`Dino-Dokument fehlt: ${name}`);
  copyFileSync(source, path.join(dinoDest, name));
}

const builtFiles = readdirSync(dest, { recursive: true }).map(String);
for (const marker of ['dino/index.html', 'sprite-1x-', 'sprite-2x-', 'dino-']) {
  if (!builtFiles.some((name) => name.replaceAll('\\', '/').includes(marker))) {
    throw new Error(`Dino-Buildartefakt fehlt: ${marker}`);
  }
}
if (builtFiles.some((name) => name.startsWith('dino') && name.endsWith('.map'))) {
  throw new Error('Dino-Source-Map darf nicht ausgeliefert werden');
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

// Alle Dateien in assets/ tragen einen Inhalts-Hash im Namen. Sie duerfen
// deshalb dauerhaft gecacht werden; eine Aenderung erzeugt immer einen neuen
// Dateinamen. Die Einstiegsdokumente bleiben davon unberuehrt und
// revalidieren gemaess der .htaccess im Wurzelverzeichnis bei jedem Aufruf.
writeFileSync(
  path.join(dest, 'assets', '.htaccess'),
  [
    '# Gehashte Build-Artefakte: unveraenderlich unter ihrem Dateinamen.',
    '<IfModule mod_headers.c>',
    '  Header set Cache-Control "public, max-age=31536000, immutable"',
    '</IfModule>',
    '',
  ].join('\n'),
);

// Pruefsummen aller uebertragbaren Dateien. Das Deployment erkennt damit ein
// veraendertes dist/ und auf dem Server unvollstaendige Uploads. config/ und
// uploads/ gehen nur bei der Erstinstallation mit. Aus uploads/ ist allein die
// Sperre erlaubt: Andere Dateien dort sind lokale Beilagen und stoppen das Deployment.
const releaseParts = ['index.html', '.htaccess', 'favicon.png', 'logo.png', 'assets', 'api', 'database', 'dino', 'config', 'uploads/.htaccess'];
const releaseFiles = releaseParts.flatMap((part) => {
  const full = path.join(dest, part);
  if (!statSync(full).isDirectory()) return [part];
  return readdirSync(full, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile())
    .map((entry) => path.relative(dest, path.join(entry.parentPath, entry.name)).replaceAll('\\', '/'));
});
writeFileSync(
  path.join(dest, 'release.sha256'),
  releaseFiles.sort()
    .map((name) => `${createHash('sha256').update(readFileSync(path.join(dest, name))).digest('hex')}  ${name}\n`)
    .join(''),
);

console.log('? Build complete: dist/ is FTP-ready');
