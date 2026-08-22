import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { HelpToc } from '../app/pages/help/HelpToc';
import { helpSections } from '../app/pages/help/helpContent';

describe('HelpToc', () => {
  it('renders toc links', () => {
    render(<HelpToc items={[{ id: 'start', label: 'Start' }, { id: 'login', label: 'Login' }]} />);

    expect(screen.getByText('Inhaltsverzeichnis')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Start' })).toHaveAttribute('href', '#start');
    expect(screen.getByRole('link', { name: 'Login' })).toHaveAttribute('href', '#login');
  });

  it('erklaert den Inhalt der Vollsicherung fuer lokale und WebDAV-Ablage', () => {
    const sicherung = helpSections.find((section) => section.id === 'sicherung');
    expect(sicherung).toBeDefined();

    render(<>{sicherung?.body}</>);

    expect(screen.getByText(/Bei lokaler Ablage enthält sie zusätzlich die Beilagen/)).toBeInTheDocument();
    expect(screen.getByText(/Bei WebDAV-Ablage sind die Beilagen nicht im ZIP/)).toBeInTheDocument();
    expect(screen.getByText(/versionierter Speicher-Snapshot/)).toBeInTheDocument();
  });

  it('erklaert Datensicherung und Wartung als getrennte Adminseiten', () => {
    const sicherung = helpSections.find((section) => section.id === 'sicherung');
    const wartung = helpSections.find((section) => section.id === 'wartung');

    expect(sicherung?.title).toBe('15. Datensicherung (Admin)');
    expect(wartung?.title).toBe('16. Wartung (Admin)');
  });

  it('erklaert das Betriebsprotokoll als eigenen Adminbereich', () => {
    const protokoll = helpSections.find((section) => section.id === 'betriebsprotokoll');
    expect(protokoll?.title).toBe('17. Betriebsprotokoll (Admin)');

    render(<>{protokoll?.body}</>);

    expect(screen.getByText(/höchstens die letzten 100 bereinigten Ereignisse/)).toBeInTheDocument();
    expect(screen.getByText(/IP-Adressen, Querystrings, Passwörter, Tokens/)).toBeInTheDocument();
    expect(screen.getByText(/Stacktraces erscheinen nie im Browser/)).toBeInTheDocument();
    expect(screen.getAllByText('Details').length).toBeGreaterThan(0);
    expect(screen.getByText(/eine bereinigte Beschreibung mit Handlungsempfehlung/)).toBeInTheDocument();
    expect(screen.getByText(/Request-ID zusammen mit Zeitpunkt und ausgeführter Aktion/)).toBeInTheDocument();
  });

  it('erklaert Recovery und sichere Benutzerverwaltung', () => {
    const login = helpSections.find((section) => section.id === 'login');
    const benutzer = helpSections.find((section) => section.id === 'benutzer');
    expect(login).toBeDefined();
    expect(benutzer).toBeDefined();

    const { unmount } = render(<>{login?.body}</>);
    expect(screen.getByText(/Einladungslinks gelten 7 Tage/)).toBeInTheDocument();
    expect(screen.getByText(/Passwort vergessen\?/)).toBeInTheDocument();
    unmount();

    render(<>{benutzer?.body}</>);
    expect(screen.getByText(/Einladung offen:/)).toBeInTheDocument();
    expect(screen.getByText(/Reset-Links werden dem Admin niemals angezeigt/)).toBeInTheDocument();
    expect(screen.getByText(/Die Mail und der Dialog nennen den Benutzernamen/)).toBeInTheDocument();
  });

  it('verwendet für den öffentlichen Text die Bezeichnung der Eingabemaske', () => {
    const exponat = helpSections.find((section) => section.id === 'exponat');
    const besuch = helpSections.find((section) => section.id === 'besuch');

    const { unmount } = render(<>{exponat?.body}</>);
    expect(screen.getByText(/Beschreibung \(Text Besucherseite\):/)).toBeInTheDocument();
    unmount();

    render(<>{besuch?.body}</>);
    expect(screen.getByText(/Vorgelesen wird die/)).toHaveTextContent('Beschreibung (Text Besucherseite)');
  });

  it('enthaelt aktuelle Info und Danksagung', () => {
    const info = helpSections.find((section) => section.id === 'info');
    const danksagung = helpSections.find((section) => section.id === 'danksagung');
    expect(info).toBeDefined();
    expect(danksagung).toBeDefined();

    const { unmount } = render(<>{info?.body}</>);
    expect(screen.getByText(/speziell für das Polizeimuseum Vorarlberg entwickelte Webanwendung/)).toBeInTheDocument();
    expect(screen.getByText(/Stand der Hilfe: 21. August 2026/)).toBeInTheDocument();
    unmount();

    render(<>{danksagung?.body}</>);
    expect(screen.getByText(/Mitarbeiterinnen und Mitarbeitern des Polizeimuseums Vorarlberg/)).toBeInTheDocument();
    expect(screen.getByText(/OpenAI Codex/)).toBeInTheDocument();
    expect(screen.getByText(/PHPMailer/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'www.meuse24.info' })).toHaveAttribute('href', 'https://www.meuse24.info');
  });
});
