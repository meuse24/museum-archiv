import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';

import { createCatalogItem } from '../api/catalogs';
import { CatalogAdminPage } from './CatalogAdminPage';

vi.mock('../auth/AuthContext', () => ({ useAuth: () => ({ user: { role: 'admin' } }) }));
vi.mock('../hooks/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn() }) }));
vi.mock('../api/catalogs', () => ({
  listCatalogAdmin: async (key: string) => key === 'standorte'
    ? [{ id: 1, code: 'st_frastanz', bezeichnung: 'Frastanz', active: true, sortierung: 5 }] : [],
  createCatalogItem: vi.fn().mockResolvedValue({ id: 10 }),
  invalidateCatalogQueries: vi.fn(),
}));

it('legt einen Raum ohne manuelle Codeeingabe am gewählten Standort an', async () => {
  const user = userEvent.setup();
  render(<QueryClientProvider client={new QueryClient()}><CatalogAdminPage /></QueryClientProvider>);
  await user.click(screen.getByRole('combobox', { name: 'Katalog' }));
  await user.click(await screen.findByRole('option', { name: 'Räume' }));
  await user.click(screen.getByRole('button', { name: 'Neuer Eintrag' }));
  await user.click(await screen.findByRole('combobox', { name: /^Standort/ }));
  await user.click(await screen.findByRole('option', { name: /Frastanz/ }));
  await user.type(screen.getByRole('textbox', { name: /^Bezeichnung/ }), 'Ausstellungsraum');
  expect(screen.queryByRole('textbox', { name: /^Code/ })).not.toBeInTheDocument();
  const submit = screen.getByRole('button', { name: 'Anlegen' });
  await user.click(submit);
  await waitFor(() => expect(createCatalogItem).toHaveBeenCalledWith('raeume', {
    bezeichnung: 'Ausstellungsraum', sortierung: 100, parent_id: 1,
  }));
});
