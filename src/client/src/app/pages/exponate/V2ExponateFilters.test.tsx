import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { describe, expect, it } from 'vitest';

import type { WizardCatalogItem } from '../../api/wizard';
import { V2ExponateFilters, type V2ListFilterState } from './V2ExponateFilters';

const item = (id: number, name: string): WizardCatalogItem => ({ id, code: `code_${id}`, bezeichnung: name, sortierung: id });

const initial: V2ListFilterState = {
  q: '', exponat_id: '', zuordnung_id: '1', detailtyp_id: '2', standort_id: '10', raum_id: '11', ablage_id: '12',
  epoche_id: '', zustand_id: '', erfassungs_status: '', pageSize: '20', page: '4', sort_by: 'id', sort_dir: 'asc',
};

const empty: V2ListFilterState = { ...initial, zuordnung_id: '', detailtyp_id: '', standort_id: '', raum_id: '', ablage_id: '' };

function Harness({ start = initial }: { start?: V2ListFilterState }) {
  const [filters, setFilters] = useState(start);
  return (
    <>
      <V2ExponateFilters
        filters={filters}
        setFilters={setFilters}
        onReset={() => setFilters(start)}
        zuordnungen={[item(1, 'Sammlung'), item(3, 'Archiv')]}
        detailtypen={[item(2, 'Uniform')]}
        standorte={[item(10, 'Depot'), item(20, 'Schauraum')]}
        raeume={[item(11, 'Raum 1')]}
        ablagen={[item(12, 'Regal 1')]}
        epochen={[{ ...item(30, '1945–2005'), label: '1945–2005' }]}
        zustaende={[item(40, 'Gut')]}
      />
      <output data-testid="state">{JSON.stringify(filters)}</output>
    </>
  );
}

describe('V2ExponateFilters', () => {
  it('setzt abhängige Filter und die Seitennummer beim Parentwechsel zurück', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole('combobox', { name: 'Standort' }));
    await user.click(screen.getByRole('option', { name: 'Schauraum' }));
    expect(JSON.parse(screen.getByTestId('state').textContent ?? '{}')).toEqual(expect.objectContaining({
      standort_id: '20', raum_id: '', ablage_id: '', page: '1',
    }));

    await user.click(screen.getByRole('combobox', { name: 'Zuordnung' }));
    await user.click(screen.getByRole('option', { name: 'Archiv' }));
    expect(JSON.parse(screen.getByTestId('state').textContent ?? '{}')).toEqual(expect.objectContaining({
      zuordnung_id: '3', detailtyp_id: '', page: '1',
    }));
  });

  it('übernimmt den Suchtext in den Filterzustand und springt auf Seite eins', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.type(screen.getByRole('textbox', { name: 'Volltextsuche' }), 'Mantel');
    expect(JSON.parse(screen.getByTestId('state').textContent ?? '{}')).toEqual(expect.objectContaining({
      q: 'Mantel', page: '1',
    }));
  });

  it('startet ohne aktive Filter eingeklappt und öffnet den Bereich auf Klick', async () => {
    const user = userEvent.setup();
    render(<Harness start={empty} />);

    const toggle = screen.getByRole('button', { name: /Filter$/ });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByRole('combobox', { name: 'Standort' })).not.toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Volltextsuche' })).toBeInTheDocument();

    await user.click(toggle);
    expect(toggle).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByRole('combobox', { name: 'Standort' })).toBeInTheDocument();
  });

  it('zeigt aktive Filter eingeklappt als Chips und löscht abhängige Filter mit', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole('button', { name: /Filter$/ }));
    expect(screen.getByText('Standort: Depot')).toBeInTheDocument();
    expect(screen.getByText('Raum: Raum 1')).toBeInTheDocument();

    await user.click(screen.getByLabelText('Filter Standort entfernen'));
    expect(JSON.parse(screen.getByTestId('state').textContent ?? '{}')).toEqual(expect.objectContaining({
      standort_id: '', raum_id: '', ablage_id: '', page: '1',
    }));
  });
});
