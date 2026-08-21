import { render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';

import { AdminPage } from '../app/pages/AdminPage';

vi.mock('../app/auth/AuthContext', () => ({
  useAuth: () => ({ user: { id: 1, username: 'admin', role: 'admin' } }),
}));

describe('AdminPage', () => {
  it('verlinkt die vier Aufgaben als eigenständige Seiten', () => {
    render(<MemoryRouter><AdminPage /></MemoryRouter>);

    expect(screen.getByRole('navigation', { name: 'Administrationsbereiche' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Benutzerverwaltung/ })).toHaveAttribute('href', '/admin/benutzer');
    expect(screen.getByRole('link', { name: /Datensicherung/ })).toHaveAttribute('href', '/admin/datensicherung');
    expect(screen.getByRole('link', { name: /Wartung/ })).toHaveAttribute('href', '/admin/wartung');
    expect(screen.getByRole('link', { name: /Betriebsprotokoll/ })).toHaveAttribute('href', '/admin/betriebsprotokoll');
  });

  it('leitet alte Abschnittslinks auf die neue Seite weiter', () => {
    render(
      <MemoryRouter initialEntries={['/admin#wartung']}>
        <Routes>
          <Route path="/admin" element={<AdminPage />} />
          <Route path="/admin/wartung" element={<div>Neue Wartungsseite</div>} />
        </Routes>
      </MemoryRouter>,
    );

    expect(screen.getByText('Neue Wartungsseite')).toBeInTheDocument();
  });
});
