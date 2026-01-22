import { Box } from '@mui/material';
import { useEffect, useRef } from 'react';

export function PausengamePage() {
  const iframeRef = useRef<HTMLIFrameElement | null>(null);
  const gameUrl = `${import.meta.env.BASE_URL}dino/index.html`;

  useEffect(() => {
    const frame = iframeRef.current;
    if (!frame) return;
    const focusTimer = window.setTimeout(() => {
      frame.focus();
      frame.contentWindow?.focus();
    }, 80);
    return () => window.clearTimeout(focusTimer);
  }, []);

  return (
    <Box
      sx={{
        width: '100%',
        px: { xs: 1, sm: 2, md: 3 },
        '& iframe': {
          width: '100%',
          height: 'calc(100vh - 220px)',
          minHeight: 360,
          border: 0,
          display: 'block',
          backgroundColor: '#c5ebff',
        },
      }}
    >
      <iframe ref={iframeRef} src={gameUrl} title="Dino Runner" loading="lazy" />
      <Box sx={{ mt: 1, fontSize: '0.75rem', color: 'rgba(226,232,240,0.5)' }}>Inspired by Chromium Dino</Box>
    </Box>
  );
}
