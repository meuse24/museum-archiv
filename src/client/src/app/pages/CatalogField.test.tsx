import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';

import { CatalogField } from './CatalogField';

it('bietet die Neuanlage nur Admins mit gewähltem Raum an und verwirft abgebrochene Eingaben', async () => {
  const user = userEvent.setup();
  const client = new QueryClient();
  const onChange = vi.fn();
  const room = { id: 16, code: 'st_frastanz__test', bezeichnung: 'Test', sortierung: 100 };
  const field = (admin: boolean, selected: boolean) => (
    <QueryClientProvider client={client}>
      <CatalogField label="Ablage" resource="ablagen" items={[]} value="" onChange={onChange}
        isAdmin={admin} parent={selected ? room : undefined} />
    </QueryClientProvider>
  );
  const { rerender } = render(field(false, true));
  expect(screen.queryByRole('button')).not.toBeInTheDocument();
  rerender(field(true, false));
  expect(screen.getByRole('button', { name: 'Ablage anlegen' })).toBeDisabled();
  rerender(field(true, true));
  await user.click(screen.getByRole('button', { name: 'Ablage anlegen' }));
  expect(screen.getByText('Raum · Test')).toBeVisible();
  expect(screen.getByRole('button', { name: 'Anlegen und übernehmen' })).toBeDisabled();
  await user.type(screen.getByRole('textbox'), 'Vitrine 1');
  await user.click(screen.getByRole('button', { name: 'Abbrechen' }));
  expect(onChange).not.toHaveBeenCalled();
  await user.click(screen.getByRole('button', { name: 'Ablage anlegen' }));
  expect(screen.getByRole('textbox')).toHaveValue('');
});
