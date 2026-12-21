import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';

import { DataOrganizationHelpPage } from '../app/pages/DataOrganizationHelpPage';
import { HelpPage } from '../app/pages/HelpPage';

describe('Hintergrundwissen zur Organisation der Daten', () => {
  it('ist in der normalen Hilfe nur als eigenes Spezialkapitel verlinkt', () => {
    render(
      <MemoryRouter>
        <HelpPage />
      </MemoryRouter>,
    );

    expect(screen.getByRole('link', { name: 'Hintergrundwissen zur Organisation der Daten' }))
      .toHaveAttribute('href', '/hilfe/datenorganisation');
    expect(screen.getByText('Vorhandenen übernehmen')).toBeInTheDocument();
    expect(screen.getByText(/beim Abbrechen des Formulars/)).toBeInTheDocument();
    expect(screen.queryByText('Die Dienstmütze in einem vollständigen Ablauf')).not.toBeInTheDocument();
  });

  it('erklaert Hierarchie, Datenarten, Mehrfachauswahl und Bezeichnung am Beispiel', () => {
    render(
      <MemoryRouter>
        <DataOrganizationHelpPage />
      </MemoryRouter>,
    );

    expect(screen.getByRole('heading', { name: 'Hintergrundwissen zur Organisation der Daten' })).toBeInTheDocument();
    expect(screen.getByText('Uniformierung', { selector: 'p' })).toBeInTheDocument();
    expect(screen.getByText('Kopfbedeckung', { selector: 'p' })).toBeInTheDocument();
    expect(screen.getByText('Mütze', { selector: 'p' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: /Grunddaten und Detaildaten/ })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: /Das Katalogsystem/ })).toBeInTheDocument();
    expect(screen.getByText(/beim Anlegen automatisch/)).toBeInTheDocument();
    expect(screen.getByText('Anlegen und übernehmen')).toBeInTheDocument();
    expect(screen.getByText(/Vor dem Zusammenführen fachlich prüfen/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: /Mehrfachauswahl/ })).toBeInTheDocument();
    expect(screen.getAllByText(/Vorschlag übernehmen/).length).toBeGreaterThan(0);
    expect(screen.getByText(/Mütze, Inspektor\/Revierinspektor, 1945–2005/)).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: /normalen Hilfe/ })[0]).toHaveAttribute('href', '/hilfe');
  });
});
