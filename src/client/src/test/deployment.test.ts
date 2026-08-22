import { readFileSync } from 'fs';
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
