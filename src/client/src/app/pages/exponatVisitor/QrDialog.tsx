import { Alert, Box, Button, Dialog, DialogActions, DialogContent, DialogTitle, Stack, TextField, Typography } from '@mui/material';
import QRCode from 'qrcode';
import { useCallback, useEffect, useRef, useState } from 'react';

import { createQrLabelCanvas, downloadCanvasPng } from '../../../lib/qrLabel';

type QrDialogProps = {
  exponatId?: number | null;
  /** Objektnummer - steht auf dem Etikett und im Dateinamen. */
  exponatReference?: string | null;
  exponatTitle?: string | null;
  onClose: () => void;
  open: boolean;
  publicUrl: string;
};

export function QrDialog({ exponatId, exponatReference, exponatTitle, onClose, open, publicUrl }: QrDialogProps) {
  // Fuer Etikett und Dateiname zaehlt die Objektnummer; die interne ID dient
  // nur als Rueckfallebene, falls sie noch nicht geladen ist.
  const kennung = (exponatReference ?? '').trim() || (exponatId ? `exponat-${exponatId}` : '');
  const [qrError, setQrError] = useState<string | null>(null);
  const [qrNotice, setQrNotice] = useState<string | null>(null);
  const [qrCopied, setQrCopied] = useState(false);
  const [urlCopied, setUrlCopied] = useState(false);
  const [copyError, setCopyError] = useState<string | null>(null);
  const qrCanvasRef = useRef<HTMLCanvasElement | null>(null);

  useEffect(() => {
    if (!publicUrl || !open) return;

    // Delay to ensure canvas is mounted in DOM
    const timer = window.setTimeout(() => {
      if (!qrCanvasRef.current) return;
      QRCode.toCanvas(qrCanvasRef.current, publicUrl, {
        width: 200,
        margin: 1,
        errorCorrectionLevel: 'M',
        color: { dark: '#000000', light: '#ffffff' },
      })
        .then(() => setQrError(null))
        .catch(() => {
          setQrError('QR-Code konnte nicht generiert werden.');
        });
    }, 100);

    return () => window.clearTimeout(timer);
  }, [open, publicUrl]);

  const handleDownloadQr = useCallback(async () => {
    setQrError(null);
    setQrNotice(null);
    if (!publicUrl || !exponatId) {
      setQrError('QR-Code wurde noch nicht generiert.');
      return;
    }
    try {
      const canvas = await createQrLabelCanvas({
        url: publicUrl,
        title: exponatTitle || '',
        reference: kennung,
      });
      const result = await downloadCanvasPng(canvas, `${kennung}-qr.png`);
      if (result === 'shared') {
        setQrNotice('QR-Code wurde zum Teilen geöffnet.');
      } else if (result === 'opened') {
        setQrNotice('QR-Code wurde in einem neuen Tab geöffnet. Auf iPhone/iPad: Bild lange drücken zum Speichern.');
      }
    } catch {
      setQrError('QR-Code konnte nicht generiert werden.');
    }
  }, [exponatId, exponatTitle, kennung, publicUrl]);

  const handleCopyQr = useCallback(() => {
    setCopyError(null);
    const canvas = qrCanvasRef.current;
    if (!canvas) {
      setQrError('QR-Code wurde noch nicht generiert.');
      return;
    }
    canvas.toBlob(async (blob) => {
      if (!blob) return;
      if (!navigator.clipboard || !('ClipboardItem' in window)) {
        setCopyError('Zwischenablage wird von diesem Browser nicht unterstützt.');
        return;
      }
      try {
        const item = new ClipboardItem({ 'image/png': blob });
        await navigator.clipboard.write([item]);
        setQrCopied(true);
        window.setTimeout(() => setQrCopied(false), 2000);
      } catch {
        setCopyError('Kopieren fehlgeschlagen. Bitte Download nutzen.');
      }
    });
  }, []);

  const handleCopyUrl = useCallback(async () => {
    if (!publicUrl) return;
    setCopyError(null);
    try {
      await navigator.clipboard.writeText(publicUrl);
      setUrlCopied(true);
      window.setTimeout(() => setUrlCopied(false), 2000);
    } catch {
      setCopyError('URL konnte nicht kopiert werden.');
    }
  }, [publicUrl]);

  const handleShareQr = useCallback(async () => {
    setQrError(null);
    setQrNotice(null);
    if (!publicUrl || !exponatId) {
      setQrError('QR-Code wurde noch nicht generiert.');
      return;
    }

    const nav =
      typeof navigator === 'undefined'
        ? null
        : (navigator as Navigator & {
            share?: (shareData: { files?: File[]; title?: string; text?: string; url?: string }) => Promise<void>;
            canShare?: (shareData: { files?: File[]; title?: string; text?: string; url?: string }) => boolean;
          });

    if (!nav?.share) {
      setQrError('Teilen wird von diesem Browser nicht unterstützt.');
      return;
    }

    try {
      const canvas = await createQrLabelCanvas({
        url: publicUrl,
        title: exponatTitle || '',
        reference: kennung,
      });
      const blob = await new Promise<Blob | null>((resolve) => {
        canvas.toBlob((blob) => resolve(blob));
      });

      if (!blob) {
        setQrError('QR-Code konnte nicht vorbereitet werden.');
        return;
      }

      const file = new File([blob], `exponat-${exponatId}-qr.png`, { type: 'image/png' });
      const shareData = {
        title: `QR-Code: ${exponatTitle || ''}`,
        text: `Exponat #${exponatId}`,
        files: [file],
      };

      if (nav.canShare && !nav.canShare(shareData)) {
        setQrError('Teilen von Bildern wird nicht unterstützt.');
        return;
      }

      await nav.share(shareData);
      setQrNotice('QR-Code wurde geteilt.');
    } catch (err) {
      if ((err as Error).name === 'AbortError') {
        // User cancelled share, not an error
        return;
      }
      setQrError('Teilen fehlgeschlagen.');
    }
  }, [exponatId, exponatTitle, kennung, publicUrl]);

  const handleShareUrl = useCallback(async () => {
    setQrError(null);
    setQrNotice(null);
    if (!publicUrl) {
      setQrError('URL ist nicht verfügbar.');
      return;
    }

    const nav =
      typeof navigator === 'undefined'
        ? null
        : (navigator as Navigator & {
            share?: (shareData: { title?: string; text?: string; url?: string }) => Promise<void>;
          });

    if (!nav?.share) {
      setQrError('Teilen wird von diesem Browser nicht unterstützt.');
      return;
    }

    try {
      const shareData = {
        title: exponatTitle || 'Exponat',
        text: `Besuchen Sie die Seite zu: ${exponatTitle || 'Exponat'}`,
        url: publicUrl,
      };

      await nav.share(shareData);
      setQrNotice('Link wurde geteilt.');
    } catch (err) {
      if ((err as Error).name === 'AbortError') {
        // User cancelled share, not an error
        return;
      }
      setQrError('Teilen fehlgeschlagen.');
    }
  }, [exponatTitle, publicUrl]);

  return (
    <Dialog open={open} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>QR-Code & Direktlink</DialogTitle>
      <DialogContent sx={{ display: 'grid', gap: 2, pt: 2 }}>
        <Box
          sx={{
            p: 2,
            borderRadius: 2,
            border: '1px solid rgba(255,255,255,0.08)',
            backgroundColor: 'rgba(255,255,255,0.04)',
            display: 'grid',
            placeItems: 'center',
          }}
        >
          <canvas ref={qrCanvasRef} width={200} height={200} />
        </Box>

        <Typography variant="body2" color="text.secondary">
          Scannen Sie den Code, um die Besucherseite direkt zu öffnen.
        </Typography>

        <Stack direction="row" spacing={1} sx={{ '& > button': { flex: 1 } }}>
          <Button variant="outlined" size="small" onClick={handleDownloadQr}>
            Als PNG herunterladen
          </Button>
          <Button variant="outlined" size="small" onClick={handleCopyQr} color={qrCopied ? 'success' : 'primary'}>
            {qrCopied ? 'Kopiert' : 'In Zwischenablage'}
          </Button>
          <Button variant="outlined" size="small" onClick={handleShareQr}>
            Teilen
          </Button>
        </Stack>

        <TextField label="Direktlink" size="small" value={publicUrl} InputProps={{ readOnly: true }} fullWidth />

        <Stack direction="row" spacing={1} sx={{ '& > button': { flex: 1 } }}>
          <Button variant="outlined" size="small" onClick={handleCopyUrl} color={urlCopied ? 'success' : 'primary'}>
            {urlCopied ? 'URL kopiert' : 'URL kopieren'}
          </Button>
          <Button variant="outlined" size="small" onClick={handleShareUrl}>
            Teilen
          </Button>
        </Stack>

        {qrError && <Alert severity="warning">{qrError}</Alert>}
        {qrNotice && <Alert severity="info">{qrNotice}</Alert>}
        {copyError && <Alert severity="warning">{copyError}</Alert>}
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose}>Schließen</Button>
      </DialogActions>
    </Dialog>
  );
}
