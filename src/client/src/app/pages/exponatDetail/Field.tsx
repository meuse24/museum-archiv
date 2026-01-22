import { Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';

type FieldProps = {
  label: string;
  value: ReactNode;
};

export function Field({ label, value }: FieldProps) {
  return (
    <Stack spacing={0.2}>
      <Typography variant="caption" color="text.secondary">
        {label}
      </Typography>
      <Typography variant="body2">{value}</Typography>
    </Stack>
  );
}
