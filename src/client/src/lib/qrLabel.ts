import QRCode from 'qrcode';

type QrLabelOptions = {
  url: string;
  title?: string | null;
  /**
   * Zeile unter dem QR-Code. Gehoert die Objektnummer hinein, nicht die
   * interne Datenbank-ID: Das Etikett klebt am Objekt und muss dieselbe
   * Nummer tragen wie dieses.
   */
  reference?: number | string | null;
  maxTitleChars?: number;
};

export type QrDownloadResult = 'downloaded' | 'shared' | 'opened';

function isIosDevice(): boolean {
  if (typeof navigator === 'undefined') return false;
  const ua = navigator.userAgent || '';
  const iOS = /iPad|iPhone|iPod/.test(ua);
  const iPadOS = navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
  return iOS || iPadOS;
}

export async function createQrLabelCanvas({
  url,
  title,
  reference,
  maxTitleChars = 25,
}: QrLabelOptions): Promise<HTMLCanvasElement> {
  const qrCanvas = document.createElement('canvas');
  await QRCode.toCanvas(qrCanvas, url, {
    width: 220,
    margin: 1,
    errorCorrectionLevel: 'M',
    color: { dark: '#000000', light: '#ffffff' },
  });

  const cleanTitle = (title ?? '').trim();
  const titleLine = cleanTitle ? (cleanTitle.length > maxTitleChars ? `${cleanTitle.slice(0, maxTitleChars)}...` : cleanTitle) : '';
  const fontSize = 12;
  const headerHeight = titleLine ? fontSize + 6 : 0;
  const footerLine = reference === null || reference === undefined ? '' : String(reference).trim();
  const footerHeight = footerLine ? fontSize + 6 : 0;
  const padding = 18;
  const qrSize = qrCanvas.width;

  const canvas = document.createElement('canvas');
  canvas.width = qrSize + padding * 2;
  canvas.height = qrSize + padding * 2 + headerHeight + footerHeight;

  const ctx = canvas.getContext('2d');
  if (!ctx) {
    throw new Error('qr_canvas_unavailable');
  }
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  let y = padding;
  if (titleLine) {
    ctx.fillStyle = '#000000';
    ctx.font = `${fontSize}px sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillText(titleLine, canvas.width / 2, y);
    y += headerHeight;
  }

  ctx.drawImage(qrCanvas, padding, y, qrSize, qrSize);
  y += qrSize + 4;

  if (footerLine) {
    ctx.fillStyle = '#000000';
    ctx.font = `${fontSize}px sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillText(footerLine, canvas.width / 2, y);
  }

  return canvas;
}

export async function downloadCanvasPng(canvas: HTMLCanvasElement, filename: string): Promise<QrDownloadResult> {
  const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));
  if (!blob) {
    throw new Error('qr_blob_unavailable');
  }
  const file = new File([blob], filename, { type: 'image/png' });
  const nav =
    typeof navigator === 'undefined'
      ? null
      : (navigator as Navigator & {
          share?: (data: { files?: File[]; title?: string; text?: string; url?: string }) => Promise<void>;
          canShare?: (data: { files?: File[]; title?: string; text?: string; url?: string }) => boolean;
        });
  if (nav && isIosDevice() && nav.share && nav.canShare && nav.canShare({ files: [file] })) {
    try {
      await nav.share({ files: [file], title: filename });
      return 'shared';
    } catch {
      // fall back to open in new tab
    }
  }

  const supportsDownload = 'download' in HTMLAnchorElement.prototype;
  const url = URL.createObjectURL(blob);
  if (supportsDownload && !isIosDevice()) {
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
    return 'downloaded';
  }

  if (typeof window !== 'undefined') {
    window.open(url, '_blank', 'noopener,noreferrer');
    window.setTimeout(() => URL.revokeObjectURL(url), 5000);
  } else {
    URL.revokeObjectURL(url);
  }
  return 'opened';
}
