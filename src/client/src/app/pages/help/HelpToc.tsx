import { Box, Link, Typography } from '@mui/material';

import type { HelpTocItem } from './helpContent';

type HelpTocProps = {
  items: HelpTocItem[];
};

export function HelpToc({ items }: HelpTocProps) {
  return (
    <Box id="toc" sx={{ border: '1px solid rgba(255,255,255,0.08)', borderRadius: 2, p: 2, bgcolor: 'background.paper' }}>
      <Typography variant="subtitle1">Inhaltsverzeichnis</Typography>
      <Box
        sx={{
          mt: 1,
          display: 'grid',
          gridTemplateColumns: { xs: '1fr', md: 'repeat(2, minmax(0, 1fr))' },
          columnGap: 3,
          rowGap: 0.75,
        }}
      >
        {items.map((item) => (
          <Link key={item.id} href={`#${item.id}`} underline="hover" color="inherit">
            {item.label}
          </Link>
        ))}
      </Box>
    </Box>
  );
}
