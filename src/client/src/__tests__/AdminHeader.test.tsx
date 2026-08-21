import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';

import { AdminHeader } from '../app/pages/admin/AdminHeader';
import { AdminBackLink } from '../app/pages/admin/AdminBackLink';
import { AdminSection } from '../app/pages/admin/AdminSection';

describe('Admin layout', () => {
  it('shows a clear page title and the reference-data action', () => {
    render(<MemoryRouter><AdminHeader /></MemoryRouter>);

    expect(screen.getByRole('heading', { name: 'Administration', level: 1 })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Referenzdaten/ })).toHaveAttribute('href', '/referenzdaten');
  });

  it('labels every functional area as a standalone section', () => {
    render(
      <AdminSection
        id="testbereich"
        title="Testbereich"
        description="Beschreibung des Bereichs"
        icon={<span>Icon</span>}
        action={<button type="button">Aktion</button>}
      >
        Inhalt
      </AdminSection>,
    );

    expect(screen.getByRole('region', { name: 'Testbereich' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Testbereich', level: 2 })).toBeInTheDocument();
    expect(screen.getByText('Beschreibung des Bereichs')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Aktion' })).toBeInTheDocument();
  });

  it('gibt eigenständigen Adminseiten einen Rückweg zur Übersicht', () => {
    render(
      <MemoryRouter>
        <AdminBackLink />
      </MemoryRouter>,
    );

    expect(screen.getByRole('link', { name: 'Admin-Übersicht' })).toHaveAttribute('href', '/admin');
  });

  it('verwendet auf eigenständigen Seiten genau eine Hauptüberschrift', () => {
    render(
      <AdminSection
        id="wartung"
        title="Wartung"
        description="System prüfen"
        icon={<span>Icon</span>}
        headingLevel="h1"
      >
        Inhalt
      </AdminSection>,
    );

    expect(screen.getByRole('heading', { name: 'Wartung', level: 1 })).toBeInTheDocument();
  });
});
