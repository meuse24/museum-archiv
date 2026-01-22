import { Box, Link, Stack, Typography } from '@mui/material';

import type { HelpTocItem } from './helpContent';

type HelpTocProps = {
  items: HelpTocItem[];
};

export function HelpToc({ items }: HelpTocProps) {
  return (
    <Box id="toc" sx={{ border: '1px solid rgba(255,255,255,0.08)', borderRadius: 2, p: 2, bgcolor: 'background.paper' }}>
      <Typography variant="subtitle1">Inhaltsverzeichnis</Typography>
      <Stack spacing={0.5} sx={{ mt: 1 }}>
        {items.map((item) => (
          <Link key={item.id} href={`#${item.id}`} underline="hover" color="inherit">
            {item.label}
          </Link>
        ))}
      </Stack>
    </Box>
  );
}
