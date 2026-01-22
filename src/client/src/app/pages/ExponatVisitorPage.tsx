import { Alert, Box, Container } from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';

import type { Exponat } from '../api/types';
import { getExponat, getExponatByCode } from '../api/exponate';
import { useMedia } from '../api/hooks';
import { ApiError } from '../../lib/api';
import { encodeExponatCode } from '../../lib/exponatCode';
import { QrDialog } from './exponatVisitor/QrDialog';
import { SpeechSettingsDialog } from './exponatVisitor/SpeechSettingsDialog';
import { useSpeechSettings } from './exponatVisitor/useSpeechSettings';
import { useSpeechSynthesis } from './exponatVisitor/useSpeechSynthesis';
import { VisitorContent } from './exponatVisitor/VisitorContent';
import { VisitorHeader } from './exponatVisitor/VisitorHeader';

function mediaUrl(relativePath: string, absoluteUrl?: string | null): string {
  if (absoluteUrl) return absoluteUrl;
  if (relativePath.startsWith('http://') || relativePath.startsWith('https://')) return relativePath;
  const cleaned = relativePath.replace(/^\/+/, '');
  const basePath = import.meta.env.BASE_URL.replace(/\/$/, '');
  return `${window.location.protocol}//${window.location.host}${basePath}/${cleaned}`;
}

export function ExponatVisitorPage() {
  const [searchParams] = useSearchParams();
  const codeParam = searchParams.get('code')?.trim() || null;
  const idParam = searchParams.get('id')?.trim() || null;
  const exponatId = idParam && /^\d+$/.test(idParam) ? Number(idParam) : null;
  const hasValidParam = Boolean(codeParam || exponatId);

  const { settings, setSettings } = useSpeechSettings();
  const [speechSettingsDialogOpen, setSpeechSettingsDialogOpen] = useState(false);
  const [qrDialogOpen, setQrDialogOpen] = useState(false);

  const query = useQuery({
    queryKey: ['exponat', 'public', codeParam ?? exponatId ?? 'missing'],
    queryFn: async () => {
      if (codeParam) return getExponatByCode(codeParam);
      if (exponatId) return getExponat(exponatId);
      throw new Error('missing_param');
    },
    enabled: hasValidParam,
  });

  const data: Exponat | undefined = query.data;
  const mediaQuery = useMedia(data?.id);
  const publicCode = codeParam || (data?.id ? encodeExponatCode(data.id) : null);

  const publicUrl = useMemo(() => {
    if (!publicCode || typeof window === 'undefined') return '';
    const url = new URL(`${window.location.origin}${window.location.pathname}`);
    url.searchParams.set('code', publicCode);
    return url.toString();
  }, [publicCode]);

  const logoUrl = `${import.meta.env.BASE_URL}logo.png`;

  const titleImageUrl = useMemo(() => {
    const items = mediaQuery.data ?? [];
    const titleImage =
      items.find((item) => item.ist_titelbild && item.mime_typ?.startsWith('image/') && item.dateiname) || null;
    return titleImage ? mediaUrl(titleImage.dateiname, titleImage.media_url) : null;
  }, [mediaQuery.data]);

  const {
    germanVoices,
    isPaused,
    isSpeaking,
    noVoices,
    speechAvailable,
    speechStatus,
    speechStatusColor,
    ttsDisabled,
    resumeSpeaking,
    restartSpeaking,
    speak,
    stopSpeaking,
  } = useSpeechSynthesis(settings, data?.beschreibung);

  const errorMessage = useMemo(() => {
    if (!hasValidParam) {
      return 'Ung\u00fcltige oder fehlende Exponat-ID/Code in URL. Bitte nutzen Sie ?code=xyz oder ?id=123.';
    }
    if (!query.isError) return '';
    if (query.error instanceof ApiError && query.error.status === 404) {
      return 'Exponat nicht gefunden.';
    }
    if (query.error instanceof Error) return query.error.message;
    return 'Unbekannter Fehler beim Laden.';
  }, [hasValidParam, query.error, query.isError]);

  if (!hasValidParam) {
    return (
      <Box sx={{ minHeight: '100vh', background: '#0c0f18', py: 6 }}>
        <Container maxWidth="md">
          <Alert severity="error">{errorMessage}</Alert>
        </Container>
      </Box>
    );
  }

  return (
    <Box
      sx={{
        minHeight: '100vh',
        py: { xs: 3, md: 6 },
        background:
          'radial-gradient(1200px 800px at 10% 10%, rgba(110, 231, 255, 0.15), transparent 50%), radial-gradient(900px 700px at 90% 20%, rgba(99, 245, 178, 0.12), transparent 50%), #0c0f18',
      }}
    >
      <Container maxWidth="md">
        <VisitorHeader
          logoUrl={logoUrl}
          onOpenSpeechSettings={() => setSpeechSettingsDialogOpen(true)}
          onOpenQr={() => setQrDialogOpen(true)}
        />

        <VisitorContent
          data={data}
          errorMessage={errorMessage}
          isLoading={query.isLoading}
          isPaused={isPaused}
          isSpeaking={isSpeaking}
          noVoices={noVoices}
          speechStatus={speechStatus}
          speechStatusColor={speechStatusColor}
          titleImageAlt={data?.titel || 'Titelbild'}
          titleImageUrl={titleImageUrl}
          ttsDisabled={ttsDisabled}
          onSpeak={() => speak()}
          onResume={resumeSpeaking}
          onRestart={restartSpeaking}
          onStop={stopSpeaking}
        />

        <SpeechSettingsDialog
          germanVoices={germanVoices}
          isSpeaking={isSpeaking}
          onClose={() => setSpeechSettingsDialogOpen(false)}
          onTest={() => speak('Hallo, dies ist ein Test der Sprachausgabe.')}
          open={speechSettingsDialogOpen}
          setSettings={setSettings}
          settings={settings}
          speechAvailable={speechAvailable}
          ttsDisabled={ttsDisabled}
        />

        <QrDialog
          exponatId={data?.id}
          exponatTitle={data?.titel}
          onClose={() => setQrDialogOpen(false)}
          open={qrDialogOpen}
          publicUrl={publicUrl}
        />
      </Container>
    </Box>
  );
}
