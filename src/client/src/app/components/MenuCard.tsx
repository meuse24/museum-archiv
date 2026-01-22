import { Box } from '@mui/material';
import type { SxProps, Theme } from '@mui/material/styles';
import type { ReactNode } from 'react';

type MenuCardProps = {
  children: ReactNode;
  sx?: SxProps<Theme>;
};

export function MenuCard({ children, sx }: MenuCardProps) {
  return (
    <Box
      sx={[
        {
          border: '1px solid rgba(255,255,255,0.12)',
          borderRadius: 2,
          bgcolor: 'rgba(255,255,255,0.04)',
          px: 1.5,
          py: 1,
        },
        ...(Array.isArray(sx) ? sx : [sx]),
      ]}
    >
      {children}
    </Box>
  );
}
