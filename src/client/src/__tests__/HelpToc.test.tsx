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
});
