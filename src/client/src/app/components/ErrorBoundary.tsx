import React from 'react';
import { Alert, Box, Button, Stack, Typography } from '@mui/material';
import ErrorOutlineIcon from '@mui/icons-material/ErrorOutline';
import HomeIcon from '@mui/icons-material/Home';

type Props = { children: React.ReactNode };
type State = { hasError: boolean; error?: Error };

export class ErrorBoundary extends React.Component<Props, State> {
  state: State = { hasError: false };

  static getDerivedStateFromError(error: Error): State {
    return { hasError: true, error };
  }

  componentDidCatch(error: Error, info: React.ErrorInfo) {
    console.error('[ErrorBoundary] Unerwarteter Fehler', error, info);
  }

  render() {
    if (this.state.hasError) {
      return (
        <Box sx={{ p: 3, maxWidth: 600, mx: 'auto', mt: 8 }}>
          <Stack spacing={3} alignItems="center">
            <ErrorOutlineIcon sx={{ fontSize: 64, color: 'error.main' }} />
            <Typography variant="h5">Unerwarteter Fehler</Typography>
            <Alert severity="error" sx={{ width: '100%' }}>
              {this.state.error?.message || 'Unbekannter Fehler'}
            </Alert>

            {import.meta.env.DEV && this.state.error?.stack && (
              <Box sx={{ width: '100%', p: 2, bgcolor: 'grey.100', borderRadius: 1, overflow: 'auto', maxHeight: 200 }}>
                <Typography variant="caption" component="pre" sx={{ fontSize: '0.75rem' }}>
                  {this.state.error.stack}
                </Typography>
              </Box>
            )}

            <Stack direction="row" spacing={2}>
              <Button
                variant="outlined"
                startIcon={<HomeIcon />}
                onClick={() => {
                  this.setState({ hasError: false, error: undefined });
                  window.location.pathname = import.meta.env.BASE_URL || '/';
                }}
              >
                Zur Startseite
              </Button>
              <Button variant="contained" onClick={() => window.location.reload()}>
                Neu laden
              </Button>
            </Stack>
          </Stack>
        </Box>
      );
    }

    return this.props.children;
  }
}
