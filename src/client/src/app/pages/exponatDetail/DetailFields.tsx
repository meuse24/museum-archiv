import { Box, Divider, Stack, Typography } from '@mui/material';

import { Field } from './Field';

type DetailEntry = { label: string; value: string };
type BaseField = { label: string; value: string };

type DetailFieldsProps = {
  baseFields: BaseField[];
  description: string;
  detailEntries: DetailEntry[];
  objektTyp: string;
};

export function DetailFields({ baseFields, description, detailEntries, objektTyp }: DetailFieldsProps) {
  return (
    <>
      <Divider />
      <Typography variant="body1">{description}</Typography>
      <Divider />
      <Stack spacing={2}>
        <Typography variant="subtitle2">Stammdaten</Typography>
        <Box
          sx={{
            display: 'grid',
            gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)', md: 'repeat(3, 1fr)' },
            gap: 2,
          }}
        >
          {baseFields.map((field) => (
            <Field key={field.label} label={field.label} value={field.value} />
          ))}
        </Box>
      </Stack>
      <Divider />
      <Stack spacing={1}>
        <Typography variant="subtitle2">Detail ({objektTyp})</Typography>
        {detailEntries.length === 0 && <Typography variant="body2">Keine Detaildaten.</Typography>}
        {detailEntries.length > 0 && (
          <Box
            sx={{
              display: 'grid',
              gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)', md: 'repeat(3, 1fr)' },
              gap: 1,
            }}
          >
            {detailEntries.map((entry) => (
              <Field key={entry.label} label={entry.label} value={entry.value} />
            ))}
          </Box>
        )}
      </Stack>
    </>
  );
}
