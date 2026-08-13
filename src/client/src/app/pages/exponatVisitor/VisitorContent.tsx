import { Alert, Box, Button, Divider, Paper, Stack, Typography } from '@mui/material';

import type { ExponatBesucher } from '../../api/types';

type VisitorContentProps = {
  data?: ExponatBesucher;
  errorMessage: string;
  isLoading: boolean;
  isPaused: boolean;
  isSpeaking: boolean;
  noVoices: boolean;
  speechStatus: string;
  speechStatusColor: 'text.secondary' | 'error.main';
  titleImageAlt: string;
  titleImageUrl: string | null;
  ttsDisabled: boolean;
  onSpeak: () => void;
  onResume: () => void;
  onRestart: () => void;
  onStop: () => void;
};

export function VisitorContent({
  data,
  errorMessage,
  isLoading,
  isPaused,
  isSpeaking,
  noVoices,
  speechStatus,
  speechStatusColor,
  titleImageAlt,
  titleImageUrl,
  ttsDisabled,
  onSpeak,
  onResume,
  onRestart,
  onStop,
}: VisitorContentProps) {
  return (
    <Paper
      sx={{
        p: { xs: 2.5, md: 4 },
        borderRadius: 3,
        border: '1px solid rgba(255,255,255,0.08)',
        backgroundColor: 'rgba(15, 18, 28, 0.92)',
        boxShadow: '0 18px 60px rgba(0, 0, 0, 0.45)',
      }}
    >
      {isLoading && <Typography variant="body2">Lade Exponat...</Typography>}

      {errorMessage && !isLoading && <Alert severity="error">{errorMessage}</Alert>}

      {!isLoading && data && (
        <Stack spacing={3}>
          <Typography variant="h4">{data.titel || 'Ohne Titel'}</Typography>

          <Divider />

          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} alignItems="center">
            <Stack direction="row" spacing={1} alignItems="center">
              {!isPaused && !isSpeaking && (
                <Button variant="contained" disabled={ttsDisabled || !data.besonderheit} onClick={onSpeak}>
                  Beschreibung vorlesen
                </Button>
              )}
              {isPaused && (
                <>
                  <Button variant="contained" color="primary" onClick={onResume}>
                    Fortsetzen
                  </Button>
                  <Button variant="outlined" color="primary" onClick={onRestart}>
                    Neu beginnen
                  </Button>
                </>
              )}
              {isSpeaking && (
                <Button variant="outlined" color="error" onClick={onStop}>
                  Stopp
                </Button>
              )}
            </Stack>
            <Typography variant="body2" sx={{ color: speechStatusColor }}>
              {speechStatus}
            </Typography>
          </Stack>
          {noVoices && (
            <Alert severity="warning">
              {'Keine Sprachstimmen gefunden. In Firefox unter WSL ist Text-to-Speech h\u00e4ufig nicht verf\u00fcgbar. Auf iPhone/iPad den Lautlos-Schalter deaktivieren und erneut versuchen.'}
            </Alert>
          )}

          <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap', color: 'text.secondary' }}>
            {data.besonderheit || 'Keine Beschreibung vorhanden.'}
          </Typography>

          {titleImageUrl && (
            <Box sx={{ display: 'flex', justifyContent: 'center' }}>
              <Box
                sx={{
                  borderRadius: 2,
                  border: '1px solid rgba(255,255,255,0.08)',
                  overflow: 'hidden',
                  maxWidth: { xs: '100%', md: '50%' },
                  width: '100%',
                }}
              >
                <Box component="img" src={titleImageUrl} alt={titleImageAlt} sx={{ width: '100%', display: 'block' }} />
              </Box>
            </Box>
          )}
        </Stack>
      )}
    </Paper>
  );
}
