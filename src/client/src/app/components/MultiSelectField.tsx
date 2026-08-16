import CheckIcon from '@mui/icons-material/Check';
import { Divider, MenuItem, TextField, type TextFieldProps } from '@mui/material';
import { useState, type ReactNode } from 'react';

const CLOSE_ACTION = '__multi_select_close__';

type MultiSelectFieldProps = Omit<TextFieldProps, 'select' | 'value' | 'onChange' | 'SelectProps'> & {
  value: Array<string | number>;
  onChange: (value: Array<string | number>) => void;
  children: ReactNode;
};

/**
 * Mehrfachauswahl-Dropdown mit einem eigenen "Auswahl beenden"-Eintrag als
 * letztem Listenpunkt. MUI schließt eine Mehrfachauswahl sonst nur über Esc,
 * Tab oder Klick außerhalb — für Ungeübte nicht erkennbar. Der Eintrag wirkt
 * wie ein Aktionsknopf: Er wird nie Teil des ausgewählten Werts, sondern
 * schließt nur das Dropdown.
 */
export function MultiSelectField({ value, onChange, children, ...props }: MultiSelectFieldProps) {
  const [open, setOpen] = useState(false);

  return (
    <TextField
      {...props}
      select
      value={value}
      SelectProps={{
        multiple: true,
        open,
        onOpen: () => setOpen(true),
        onClose: () => setOpen(false),
      }}
      onChange={(event) => {
        const raw = event.target.value;
        const selected = Array.isArray(raw) ? raw : [raw];
        if (selected.includes(CLOSE_ACTION)) {
          setOpen(false);
          onChange(selected.filter((item) => item !== CLOSE_ACTION));
          return;
        }
        onChange(selected);
      }}
    >
      {children}
      <Divider />
      <MenuItem value={CLOSE_ACTION} sx={{ color: 'primary.main', fontWeight: 600, justifyContent: 'center' }}>
        <CheckIcon fontSize="small" sx={{ mr: 1 }} />
        Auswahl beenden
      </MenuItem>
    </TextField>
  );
}
