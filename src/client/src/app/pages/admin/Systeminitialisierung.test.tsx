import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, expect, it, vi } from 'vitest';

import { Systeminitialisierung } from './Systeminitialisierung';

const request = vi.hoisted(() => vi.fn());
vi.mock('../../../lib/api', () => ({ apiFetch: request, TIMEOUT_UPLOAD: 120000 }));

beforeEach(() => { request.mockReset(); });

it('zeigt den Bestand vorab und verlangt für jede Variante eine neue Bestätigung', async () => {
  const user = userEvent.setup();
  const client = new QueryClient();
  const nachReset = vi.fn();
  const lokal = { speicher: 'local', umgebung: 'development', aktiv: true, demo: true, sperrgrund: null };
  request.mockResolvedValue(lokal).mockResolvedValueOnce(lokal).mockResolvedValueOnce({
    aktiv: true, token: 'probe', sperrgrund: null, demo: true, speicher: 'local', umgebung: 'development',
    bestand: { exponate: 6, geloescht: 1, beilagen: 2, bewertungen: 3, historie: 4, konten: 2, tokens: 1, kataloge: 198 },
    sicherungen: { anzahl: 2, bytes: 3 * 1024 * 1024 },
  }).mockResolvedValueOnce({ backup: 'test.zip', exponate: 0, offen: 0 });
  render(<QueryClientProvider client={client}><Systeminitialisierung gesperrt={false} nachReset={nachReset} /></QueryClientProvider>);
  await user.click(await screen.findByText('Initialisierung prüfen'));
  expect(await screen.findByText(/entfernt werden 6 Exponate/)).toBeInTheDocument();
  expect(screen.getByText(/bereits 2 Sicherungen \(3\.0 MiB\)/)).toBeInTheDocument();
  const submit = screen.getByRole('button', { name: 'Archiv neu initialisieren' });
  const input = screen.getByRole('textbox', { name: /Bestätigung/ });
  await user.type(input, 'reset');
  expect(submit).toBeDisabled();
  await user.clear(input);
  await user.type(input, 'RESET');
  expect(submit).toBeEnabled();
  await user.click(screen.getByRole('combobox'));
  await user.click(screen.getByRole('option', { name: 'Demo-Archiv' }));
  expect(screen.getByText(/198 Katalog- und Referenzeinträge werden durch die Grunddaten ersetzt\. Benutzerkonten bleiben/)).toBeInTheDocument();
  await user.click(screen.getByRole('combobox'));
  await user.click(screen.getByRole('option', { name: 'Werkseinstellungen' }));
  expect(submit).toBeDisabled();
  expect(screen.getByText(/2 weitere Konten/)).toBeInTheDocument();
  expect(request).toHaveBeenCalledTimes(2);
  await user.type(input, 'RESET');
  await user.click(submit);
  expect(await screen.findByText(/test.zip/)).toBeInTheDocument();
  expect(nachReset).toHaveBeenCalledOnce();
  expect(JSON.parse(request.mock.calls[2][1].body)).toEqual({ modus: 'werk', token: 'probe', bestaetigung: 'RESET' });
});

it('sperrt den Echtbetrieb auch bei widersprüchlicher Freigabe', async () => {
  request.mockResolvedValue({ speicher: 'local', umgebung: 'production', aktiv: true, demo: true, sperrgrund: null });
  render(<QueryClientProvider client={new QueryClient()}><Systeminitialisierung gesperrt={false} nachReset={vi.fn()} /></QueryClientProvider>);
  expect(await screen.findByText(/Im Echtbetrieb sind Reset/)).toBeVisible();
  expect(screen.queryByRole('button', { name: 'Initialisierung prüfen' })).toBeNull();
  expect(request).toHaveBeenCalledTimes(1);
});

it('zeigt die Serverwarnung und blendet nicht freigegebene Varianten im Live-Testbetrieb aus', async () => {
  const user = userEvent.setup();
  const profil = { speicher: 'remote', umgebung: 'staging', aktiv: true, demo: false, sperrgrund: null };
  request.mockResolvedValueOnce(profil).mockResolvedValueOnce({
    ...profil, token: 'test',
    bestand: { exponate: 0, geloescht: 0, beilagen: 0, bewertungen: 0, historie: 0, konten: 0, tokens: 0, kataloge: 10 },
    sicherungen: { anzahl: 0, bytes: 0 },
  });
  render(<QueryClientProvider client={new QueryClient()}><Systeminitialisierung gesperrt={false} nachReset={vi.fn()} /></QueryClientProvider>);
  await user.click(await screen.findByText('Initialisierung prüfen'));
  expect(await screen.findByText(/Datenbestand auf dem Server/)).toBeVisible();
  expect(screen.getByText(/Beilagen aus WebDAV/)).toBeVisible();
  await user.click(screen.getByRole('combobox'));
  expect(screen.getAllByRole('option')).toHaveLength(2);
  expect(screen.queryByText(/bereits .* Sicherung/)).toBeNull();
  expect(screen.queryByRole('option', { name: /Demo|JSON/ })).toBeNull();
});

it('erklärt den gesperrten Live-Testbetrieb bei fehlendem Sicherungsordner', async () => {
  request.mockResolvedValue({ speicher: 'local', umgebung: 'staging', aktiv: false, demo: false, sperrgrund: 'sicherungsordner' });
  render(<QueryClientProvider client={new QueryClient()}><Systeminitialisierung gesperrt={false} nachReset={vi.fn()} /></QueryClientProvider>);
  expect(await screen.findByText(/Für die Vollsicherung fehlt/)).toBeVisible();
  expect(screen.queryByRole('button', { name: 'Initialisierung prüfen' })).toBeNull();
});
