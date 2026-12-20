import { spawnSync } from 'child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'fs';
import { tmpdir } from 'os';
import path from 'path';

import { describe, expect, it } from 'vitest';

// Die Auslieferungsregeln sind Teil des Produktverhaltens: Ein veraltetes
// Einstiegsdokument oder ein SPA-Fallback auf einen Skriptpfad hat das
// Dino-Pausengame in Produktion stillschweigend unbrauchbar gemacht.
const htaccess = readFileSync(
  path.resolve(__dirname, '..', '..', 'public', '.htaccess'),
  'utf8',
);

describe('Apache-Auslieferungsregeln', () => {
  it('laesst HTML-Einstiegsdokumente bei jedem Aufruf revalidieren', () => {
    expect(htaccess).toContain('<FilesMatch "\\.html$">');
    expect(htaccess).toContain('Header set Cache-Control "no-cache"');
  });

  it('beantwortet fehlende statische Dateien mit 404 statt mit dem SPA-Dokument', () => {
    const notFoundRule = htaccess.indexOf('[R=404,L]');
    const spaFallback = htaccess.indexOf('RewriteRule ^ index.html [L]');
    expect(notFoundRule).toBeGreaterThan(-1);
    expect(spaFallback).toBeGreaterThan(-1);
    expect(notFoundRule).toBeLessThan(spaFallback);
    for (const extension of ['js', 'mjs', 'css', 'png', 'json']) {
      expect(htaccess).toContain(extension);
    }
  });
});

describe('Quellstand des Deployment-Pakets', () => {
  it('erkennt ein veraltetes Paket auch ohne Commit', () => {
    const scripts = path.resolve(__dirname, '..', '..', '..', 'scripts');
    const root = mkdtempSync(path.join(tmpdir(), 'museum-quellstand-'));
    const put = (name: string, content: string) => {
      mkdirSync(path.dirname(path.join(root, name)), { recursive: true });
      writeFileSync(path.join(root, name), content);
    };
    const status = () => spawnSync(process.execPath, [path.join(scripts, 'quellstand.mjs'), root]).status;
    try {
      put('src/api/v1/index.php', 'alt');
      put('src/scripts/quellstand.mjs', readFileSync(path.join(scripts, 'quellstand.mjs'), 'utf8'));
      put('src/scripts/clean-dist.mjs', readFileSync(path.join(scripts, 'clean-dist.mjs'), 'utf8'));
      expect(status()).toBe(1);
      expect(spawnSync(process.execPath, [path.join(root, 'src/scripts/clean-dist.mjs')]).status).toBe(0);
      expect(status()).toBe(0);
      // Tests und echte Zugangsdaten landen nicht im Paket.
      put('src/api/tests/run.php', 'neu');
      put('src/config/db.remote.php', 'geheim');
      expect(status()).toBe(0);
      put('src/api/v1/index.php', 'neu');
      expect(status()).toBe(1);
    } finally {
      rmSync(root, { recursive: true, force: true });
    }
  });
});
