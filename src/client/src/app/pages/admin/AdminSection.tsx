import { Box, Divider, Paper, Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';

type AdminSectionProps = {
  id: string;
  title: string;
  description: string;
  icon: ReactNode;
  action?: ReactNode;
  children: ReactNode;
  headingLevel?: 'h1' | 'h2';
};

export function AdminSection({ id, title, description, icon, action, children, headingLevel = 'h2' }: AdminSectionProps) {
  const titleId = `${id}-title`;

  return (
    <Paper
      component="section"
      id={id}
      aria-labelledby={titleId}
      variant="outlined"
      sx={{ overflow: 'hidden', borderRadius: 2.5 }}
    >
      <Stack
        direction={{ xs: 'column', sm: 'row' }}
        alignItems={{ xs: 'stretch', sm: 'center' }}
        justifyContent="space-between"
        gap={1.5}
        sx={{ p: { xs: 2, sm: 2.5 } }}
      >
        <Stack direction="row" spacing={1.5} alignItems="center" sx={{ minWidth: 0 }}>
          <Box
            aria-hidden="true"
            sx={{
              width: 42,
              height: 42,
              borderRadius: 2,
              display: 'grid',
              placeItems: 'center',
              flexShrink: 0,
              color: 'primary.contrastText',
              bgcolor: 'primary.main',
            }}
          >
            {icon}
          </Box>
          <Box sx={{ minWidth: 0 }}>
            <Typography id={titleId} variant={headingLevel === 'h1' ? 'h4' : 'h6'} component={headingLevel}>{title}</Typography>
            <Typography variant="body2" color="text.secondary">{description}</Typography>
          </Box>
        </Stack>
        {action && (
          <Box
            sx={{
              flexShrink: 0,
              '& > .MuiButton-root': { width: { xs: '100%', sm: 'auto' } },
            }}
          >
            {action}
          </Box>
        )}
      </Stack>
      <Divider />
      <Box sx={{ p: { xs: 2, sm: 2.5 } }}>{children}</Box>
    </Paper>
  );
}
