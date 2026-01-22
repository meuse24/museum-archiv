import { Alert, Box, Divider, Stack, Typography } from '@mui/material';

import { HelpToc } from './help/HelpToc';
import { helpSections, tocItems } from './help/helpContent';

export function HelpPage() {
  return (
    <Stack spacing={2}>
      <Typography variant="h5">Hilfe</Typography>
      <Typography variant="body2" color="text.secondary">
        {'Diese Hilfe erkl\u00e4rt die wichtigsten Funktionen f\u00fcr die Arbeit mit Exponaten, Medien und der Besucherseite.'}
      </Typography>
      <Alert severity="info">
        {'Hinweis: Im ausgeloggten Zustand ist nur der Login verf\u00fcgbar. Alle Funktionen sind nach dem Login sichtbar.'}
      </Alert>

      <HelpToc items={tocItems} />

      <Divider />

      {helpSections.map((section) => (
        <Box key={section.id} id={section.id}>
          <Typography variant="h6">{section.title}</Typography>
          {section.body}
        </Box>
      ))}
    </Stack>
  );
}
