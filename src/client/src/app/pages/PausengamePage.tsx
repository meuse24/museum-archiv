import {
  Alert,
  Box,
  Button,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  Stack,
  Typography,
} from '@mui/material';
import { useCallback, useEffect, useRef, useState } from 'react';

import {
  DINO_PROTOCOL_SOURCE,
  DINO_PROTOCOL_VERSION,
  isDinoChildMessage,
  type DinoParentMessage,
  type GameStateSnapshot,
} from '../../shared/dinoProtocol';

type DinoFrameState = 'loading' | 'ready' | 'active' | 'paused' | 'error';

const READY_TIMEOUT_MS = 7_000;

export function PausengamePage() {
  const iframeRef = useRef<HTMLIFrameElement | null>(null);
  const stageRef = useRef<HTMLDivElement | null>(null);
  const readyTimerRef = useRef<number | null>(null);
  const [frameState, setFrameState] = useState<DinoFrameState>('loading');
  const [snapshot, setSnapshot] = useState<GameStateSnapshot | null>(null);
  const [readyState, setReadyState] = useState({ muted: false, highScore: 0 });
  const [errorMessage, setErrorMessage] = useState('');
  const [resetDialogOpen, setResetDialogOpen] = useState(false);
  const gameUrl = `${import.meta.env.BASE_URL}dino/index.html`;

  const clearReadyTimer = useCallback(() => {
    if (readyTimerRef.current !== null) window.clearTimeout(readyTimerRef.current);
    readyTimerRef.current = null;
  }, []);

  const postToGame = useCallback((message: DinoParentMessage) => {
    iframeRef.current?.contentWindow?.postMessage(message, window.location.origin);
  }, []);

  const command = useCallback((type: Exclude<DinoParentMessage['type'], 'DINO_SET_MUTED'>) => {
    postToGame({ source: DINO_PROTOCOL_SOURCE, version: DINO_PROTOCOL_VERSION, type });
  }, [postToGame]);

  useEffect(() => {
    const onMessage = (event: MessageEvent<unknown>) => {
      const frameWindow = iframeRef.current?.contentWindow;
      if (event.origin !== window.location.origin || !frameWindow || event.source !== frameWindow) return;
      if (!isDinoChildMessage(event.data)) return;
      const message = event.data;
      if (message.type === 'DINO_ERROR') {
        clearReadyTimer();
        setErrorMessage(message.payload.message);
        setFrameState('error');
        return;
      }
      if (message.type === 'DINO_READY') {
        clearReadyTimer();
        setReadyState(message.payload);
        setFrameState((current) => current === 'active' || current === 'paused' ? current : 'ready');
        return;
      }
      setSnapshot(message.payload);
      setReadyState({
        muted: message.payload.muted,
        highScore: message.payload.highScore,
      });
      setFrameState((current) => {
        if (message.payload.mode === 'running') return 'active';
        if (message.payload.mode === 'paused') return 'paused';
        return current === 'loading' ? current : 'ready';
      });
    };
    window.addEventListener('message', onMessage);
    return () => {
      window.removeEventListener('message', onMessage);
      clearReadyTimer();
    };
  }, [clearReadyTimer]);

  const handleFrameLoad = () => {
    clearReadyTimer();
    setErrorMessage('');
    setFrameState('loading');
    command('DINO_REQUEST_READY');
    readyTimerRef.current = window.setTimeout(() => {
      setErrorMessage('Das Dino-Spiel antwortet nicht. Bitte laden Sie es neu.');
      setFrameState('error');
    }, READY_TIMEOUT_MS);
  };

  const startGame = () => {
    command('DINO_FOCUS');
    iframeRef.current?.focus();
    setFrameState('active');
  };

  const togglePause = () => {
    if (frameState === 'paused') command('DINO_RESUME');
    else command('DINO_PAUSE');
  };

  const toggleMuted = () => {
    postToGame({
      source: DINO_PROTOCOL_SOURCE,
      version: DINO_PROTOCOL_VERSION,
      type: 'DINO_SET_MUTED',
      payload: { muted: !readyState.muted },
    });
  };

  const reloadGame = () => {
    clearReadyTimer();
    setFrameState('loading');
    setErrorMessage('');
    iframeRef.current?.contentWindow?.location.reload();
  };

  const requestFullscreen = () => {
    void stageRef.current?.requestFullscreen().catch(() => {
      setErrorMessage('Der Vollbildmodus konnte nicht geöffnet werden.');
    });
  };

  const controlsDisabled = frameState === 'loading' || frameState === 'error';

  return (
    <Box sx={{ width: '100%', px: { xs: 1, sm: 2, md: 3 }, py: 1 }}>
      <Stack spacing={1.5}>
        <Box
          ref={stageRef}
          data-testid="dino-stage"
          data-frame-state={frameState}
          sx={{
            position: 'relative',
            width: '100%',
            height: 'clamp(220px, calc(100dvh - 220px), 320px)',
            overflow: 'hidden',
            border: '1px solid',
            borderColor: 'divider',
            borderRadius: 1,
            backgroundColor: '#c5ebff',
            '&:fullscreen': { width: '100vw', height: '100vh', border: 0, borderRadius: 0 },
            '& iframe': { width: '100%', height: '100%', border: 0, display: 'block' },
          }}
        >
          <iframe
            ref={iframeRef}
            src={gameUrl}
            title="Dino-Pausengame"
            allow="fullscreen"
            allowFullScreen
            onLoad={handleFrameLoad}
            onFocus={() => setFrameState((current) => current === 'ready' ? 'active' : current)}
          />
          {frameState === 'loading' && (
            <Stack
              role="status"
              alignItems="center"
              justifyContent="center"
              spacing={1}
              sx={{ position: 'absolute', inset: 0, backgroundColor: '#c5ebff' }}
            >
              <CircularProgress size={28} />
              <Typography>Spiel wird geladen …</Typography>
            </Stack>
          )}
          {frameState === 'error' && (
            <Stack justifyContent="center" spacing={1.5} sx={{ position: 'absolute', inset: 0, p: 2, backgroundColor: '#c5ebff' }}>
              <Alert severity="error">{errorMessage}</Alert>
              <Button variant="contained" onClick={reloadGame}>Neu laden</Button>
            </Stack>
          )}
        </Box>

        <Typography variant="body2" textAlign="center" color="text.secondary">
          Leertaste/↑: Springen · ↓: Ducken · Enter: Neustart
        </Typography>

        <Stack direction="row" flexWrap="wrap" justifyContent="center" gap={1}>
          <Button variant="contained" disabled={controlsDisabled} onClick={startGame}>Spiel starten</Button>
          <Button disabled={controlsDisabled} onClick={togglePause}>
            {frameState === 'paused' ? 'Fortsetzen' : 'Pause'}
          </Button>
          <Button disabled={controlsDisabled} onClick={() => command('DINO_RESTART')}>Neustart</Button>
          <Button disabled={controlsDisabled} onClick={toggleMuted}>{readyState.muted ? 'Sound an' : 'Sound aus'}</Button>
          <Button disabled={controlsDisabled} onClick={() => setResetDialogOpen(true)}>Highscore löschen</Button>
          <Button onClick={requestFullscreen}>Vollbild</Button>
        </Stack>

        <Typography variant="caption" textAlign="center" color="text.secondary">
          Highscore: {snapshot?.highScore ?? readyState.highScore} · Inspiriert vom Chromium-Dino-Spiel.
        </Typography>
      </Stack>

      <Dialog open={resetDialogOpen} onClose={() => setResetDialogOpen(false)}>
        <DialogTitle>Highscore löschen?</DialogTitle>
        <DialogContent>
          <DialogContentText>Der lokal in diesem Browser gespeicherte Highscore wird auf 0 gesetzt.</DialogContentText>
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setResetDialogOpen(false)}>Abbrechen</Button>
          <Button
            variant="contained"
            color="error"
            onClick={() => {
              command('DINO_RESET_HIGH_SCORE');
              setResetDialogOpen(false);
            }}
          >
            Löschen
          </Button>
        </DialogActions>
      </Dialog>
    </Box>
  );
}
