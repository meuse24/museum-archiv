import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MenuItem } from '@mui/material';
import { useState } from 'react';
import { describe, expect, it } from 'vitest';

import { MultiSelectField } from './MultiSelectField';

function Harness() {
  const [value, setValue] = useState<Array<string | number>>([]);
  return (
    <MultiSelectField label="Farben" value={value} onChange={setValue}>
      <MenuItem value={1}>Rot</MenuItem>
      <MenuItem value={2}>Grün</MenuItem>
    </MultiSelectField>
  );
}

describe('MultiSelectField', () => {
  it('schließt das Dropdown über "Auswahl beenden", ohne den Eintrag als Wert zu übernehmen', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByLabelText('Farben'));
    const listbox = await screen.findByRole('listbox');
    await user.click(within(listbox).getByText('Rot'));

    // Liste bleibt nach einer normalen Auswahl offen.
    expect(screen.getByRole('listbox')).toBeInTheDocument();

    await user.click(within(screen.getByRole('listbox')).getByText('Auswahl beenden'));

    expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
    expect(screen.getByLabelText('Farben')).toHaveTextContent('Rot');
    expect(screen.getByLabelText('Farben')).not.toHaveTextContent('Auswahl beenden');
  });
});
