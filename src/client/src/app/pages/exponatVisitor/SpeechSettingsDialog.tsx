import { Alert, Box, Button, Dialog, DialogActions, DialogContent, DialogTitle, MenuItem, Slider, Stack, TextField, Typography } from '@mui/material';
import type { Dispatch, SetStateAction } from 'react';

import type { SpeechSettings } from './useSpeechSettings';

type SpeechSettingsDialogProps = {
  germanVoices: SpeechSynthesisVoice[];
  isSpeaking: boolean;
  onClose: () => void;
  onTest: () => void;
  open: boolean;
  setSettings: Dispatch<SetStateAction<SpeechSettings>>;
  settings: SpeechSettings;
  speechAvailable: boolean;
  ttsDisabled: boolean;
};

export function SpeechSettingsDialog({
  germanVoices,
  isSpeaking,
  onClose,
  onTest,
  open,
  setSettings,
  settings,
  speechAvailable,
  ttsDisabled,
}: SpeechSettingsDialogProps) {
  return (
    <Dialog open={open} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>Spracheinstellungen</DialogTitle>
      <DialogContent sx={{ display: 'grid', gap: 2, pt: 2 }}>
        <TextField
          label="Stimme"
          size="small"
          select
          value={settings.voiceName}
          onChange={(e) => setSettings((prev) => ({ ...prev, voiceName: e.target.value }))}
          helperText="Nur deutsche Stimmen verfügbar."
          autoFocus
        >
          <MenuItem value="">Systemstandard</MenuItem>
          {germanVoices.map((voice) => (
            <MenuItem key={voice.name} value={voice.name}>
              {voice.name} ({voice.lang})
            </MenuItem>
          ))}
        </TextField>

        <Box>
          <Stack direction="row" spacing={1} alignItems="center" justifyContent="space-between">
            <Typography variant="body2">Geschwindigkeit</Typography>
            <Typography variant="body2" color="text.secondary">
              {settings.rate.toFixed(1)}x
            </Typography>
          </Stack>
          <Slider
            value={settings.rate}
            min={0.5}
            max={2.0}
            step={0.1}
            onChange={(_, value) =>
              setSettings((prev) => ({ ...prev, rate: Array.isArray(value) ? value[0] : value }))
            }
          />
        </Box>

        <Box>
          <Stack direction="row" spacing={1} alignItems="center" justifyContent="space-between">
            <Typography variant="body2">Tonhöhe</Typography>
            <Typography variant="body2" color="text.secondary">
              {settings.pitch.toFixed(1)}
            </Typography>
          </Stack>
          <Slider
            value={settings.pitch}
            min={0.5}
            max={2.0}
            step={0.1}
            onChange={(_, value) =>
              setSettings((prev) => ({ ...prev, pitch: Array.isArray(value) ? value[0] : value }))
            }
          />
        </Box>

        <Box>
          <Stack direction="row" spacing={1} alignItems="center" justifyContent="space-between">
            <Typography variant="body2">Lautstärke</Typography>
            <Typography variant="body2" color="text.secondary">
              {Math.round(settings.volume * 100)}%
            </Typography>
          </Stack>
          <Slider
            value={settings.volume}
            min={0}
            max={1}
            step={0.1}
            onChange={(_, value) =>
              setSettings((prev) => ({ ...prev, volume: Array.isArray(value) ? value[0] : value }))
            }
          />
        </Box>

        <Button variant="outlined" size="small" disabled={ttsDisabled || isSpeaking} onClick={onTest}>
          Test mit Hallo, dies ist ein Test
        </Button>

        {!speechAvailable && (
          <Alert severity="warning">
            Vorlese-Funktion ist in diesem Browser nicht verfügbar.
          </Alert>
        )}
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose}>Schließen</Button>
      </DialogActions>
    </Dialog>
  );
}
