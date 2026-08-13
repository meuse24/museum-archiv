import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { ExponateResults } from './ExponateResults';

describe('ExponateResults', () => {
  it('zeigt bei null Treffern eine abgeschlossene leere Seite', () => {
    render(
      <ExponateResults
        error={null}
        filtersPageSize="20"
        isError={false}
        isLoading={false}
        items={[]}
        meta="0 Treffer"
        navContext={null}
        onPageChange={vi.fn()}
        pagedData={{ currentPage: 1, totalPages: 0 }}
        totalItems={0}
      />,
    );

    expect(screen.getByText(/Seite 1 von 1/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Vorherige Seite' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Nächste Seite' })).toBeDisabled();
    expect(screen.getByText('Keine Treffer.')).toBeInTheDocument();
  });
});
