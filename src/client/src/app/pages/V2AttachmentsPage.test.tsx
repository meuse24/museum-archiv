import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { ApiError } from '../../lib/api';
import { attachmentFehlerText, V2AttachmentsPage } from './V2AttachmentsPage';

const mocks = vi.hoisted(() => ({
  list: vi.fn(), upload: vi.fn(), update: vi.fn(), reorder: vi.fn(), remove: vi.fn(), error: vi.fn(), success: vi.fn(),
}));

vi.mock('../hooks/useToast', () => ({ useToast: () => ({ error: mocks.error, success: mocks.success, info: vi.fn() }) }));
vi.mock('../api/attachments', () => ({
  listAttachments: mocks.list,
  uploadAttachment: mocks.upload,
  updateAttachment: mocks.update,
  reorderAttachments: mocks.reorder,
  deleteAttachment: mocks.remove,
}));

const attachment = (id: number, title = false) => ({
  id, exponat_id: 42, originalname: `Foto-${id}.jpg`, mime_typ: 'image/jpeg', dateigroesse: 123,
  beschriftung: `Ansicht ${id}`, urheber: null, aufnahmedatum: null, sortierung: id * 10,
  ist_titelbild: title, datei_fehlt: false, created_at: '2026-08-12 10:00:00',
  download_url: `/download/${id}`, preview_url: `/preview/${id}`,
});

describe('V2AttachmentsPage', () => {
  beforeEach(() => {
    Object.values(mocks).forEach((mock) => mock.mockReset());
    mocks.list.mockResolvedValue([attachment(1, true), attachment(2)]);
    mocks.upload.mockResolvedValue(attachment(3));
    mocks.update.mockResolvedValue(attachment(2));
    mocks.reorder.mockResolvedValue([attachment(2), attachment(1, true)]);
    mocks.remove.mockResolvedValue({ deleted: true });
  });

  it('lädt per Dropzone hoch und verdrahtet Sortierung, Titelbild, Metadaten und Löschen', async () => {
    const user = userEvent.setup();
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const detailKey = ['exponat', 'ansicht', 42];
    queryClient.setQueryData(detailKey, { beilagen: [] });
    const { container } = render(
      <MemoryRouter initialEntries={['/exponate/42/beilagen']}>
        <QueryClientProvider client={queryClient}>
          <Routes><Route path="/exponate/:id/beilagen" element={<V2AttachmentsPage />} /></Routes>
        </QueryClientProvider>
      </MemoryRouter>,
    );
    expect(await screen.findByText('Foto-1.jpg')).toBeInTheDocument();

    const file = new File(['photo'], 'neu.jpg', { type: 'image/jpeg' });
    fireEvent.drop(screen.getByRole('button', { name: 'Beilagen hier ablegen' }), { dataTransfer: { files: [file] } });
    await waitFor(() => expect(mocks.upload).toHaveBeenCalledWith(42, file));
    await waitFor(() => expect(queryClient.getQueryState(detailKey)?.isInvalidated).toBe(true));

    await user.click(screen.getAllByRole('button', { name: 'Nach unten' })[0]);
    expect(mocks.reorder).toHaveBeenCalledWith(42, [2, 1]);

    await user.click(screen.getAllByRole('checkbox', { name: 'Titelbild' })[1]);
    expect(mocks.update).toHaveBeenCalledWith(42, 2, { ist_titelbild: true });

    const captions = screen.getAllByRole('textbox', { name: 'Beschriftung' });
    await user.clear(captions[1]); await user.type(captions[1], 'Rückseite');
    await user.click(screen.getAllByRole('button', { name: 'Metadaten speichern' })[1]);
    expect(mocks.update).toHaveBeenCalledWith(42, 2, expect.objectContaining({ beschriftung: 'Rückseite' }));

    await user.click(screen.getByRole('button', { name: 'Foto-2.jpg löschen' }));
    expect(mocks.remove).toHaveBeenCalledWith(42, 2);
    expect(container.querySelector('input[type="file"]')).toHaveAttribute('accept', expect.stringContaining('application/pdf'));
  });

  it('zeigt bereits gespeicherte Dateien auch dann, wenn eine spaetere scheitert', async () => {
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    // Erste Datei geht durch, zweite scheitert am Server.
    mocks.upload
      .mockResolvedValueOnce(attachment(3))
      .mockRejectedValueOnce(new Error('duplicate_attachment'));
    render(
      <MemoryRouter initialEntries={['/exponate/42/beilagen']}>
        <QueryClientProvider client={queryClient}>
          <Routes><Route path="/exponate/:id/beilagen" element={<V2AttachmentsPage />} /></Routes>
        </QueryClientProvider>
      </MemoryRouter>,
    );
    await screen.findByText('Foto-1.jpg');
    mocks.list.mockClear();

    const eins = new File(['a'], 'eins.jpg', { type: 'image/jpeg' });
    const zwei = new File(['b'], 'zwei.jpg', { type: 'image/jpeg' });
    fireEvent.drop(screen.getByRole('button', { name: 'Beilagen hier ablegen' }), { dataTransfer: { files: [eins, zwei] } });

    // Die Fehlermeldung nennt, wie weit es gekommen ist ...
    await waitFor(() => expect(mocks.error).toHaveBeenCalledWith(expect.stringContaining('1 von 2 hochgeladen')));
    // ... und die Liste wird trotzdem neu geladen, damit die erste Datei erscheint.
    await waitFor(() => expect(mocks.list).toHaveBeenCalled());
  });

  it('kann dieselbe lokale Datei direkt erneut zur Duplikatpruefung auswaehlen', async () => {
    const user = userEvent.setup();
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const { container } = render(
      <MemoryRouter initialEntries={['/exponate/42/beilagen']}>
        <QueryClientProvider client={queryClient}>
          <Routes><Route path="/exponate/:id/beilagen" element={<V2AttachmentsPage />} /></Routes>
        </QueryClientProvider>
      </MemoryRouter>,
    );
    await screen.findByText('Foto-1.jpg');
    const input = container.querySelector('input[type="file"]') as HTMLInputElement;
    const file = new File(['same-photo'], 'gleich.jpg', { type: 'image/jpeg' });

    await user.upload(input, file);
    await waitFor(() => expect(mocks.upload).toHaveBeenCalledTimes(1));
    expect(input.value).toBe('');

    await user.upload(input, file);
    await waitFor(() => expect(mocks.upload).toHaveBeenCalledTimes(2));
  });

  it('weist unerlaubte Dateitypen ab, bevor die erste Datei hochgeht', async () => {
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <MemoryRouter initialEntries={['/exponate/42/beilagen']}>
        <QueryClientProvider client={queryClient}>
          <Routes><Route path="/exponate/:id/beilagen" element={<V2AttachmentsPage />} /></Routes>
        </QueryClientProvider>
      </MemoryRouter>,
    );
    await screen.findByText('Foto-1.jpg');
    mocks.upload.mockClear();

    const gut = new File(['a'], 'gut.jpg', { type: 'image/jpeg' });
    const schlecht = new File(['b'], 'notiz.txt', { type: 'text/plain' });
    fireEvent.drop(screen.getByRole('button', { name: 'Beilagen hier ablegen' }), { dataTransfer: { files: [gut, schlecht] } });

    await waitFor(() => expect(mocks.error).toHaveBeenCalledWith(expect.stringContaining('notiz.txt')));
    expect(mocks.upload).not.toHaveBeenCalled();
  });
});

describe('attachmentFehlerText', () => {
  it('uebersetzt Fehler der serverseitigen Bildverarbeitung', () => {
    expect(attachmentFehlerText(new ApiError('image_memory_limit', 413, null))).toContain('Arbeitsspeicher');
    expect(attachmentFehlerText(new ApiError('request_too_large', 413, null))).toContain('zu gross');
    expect(attachmentFehlerText(new ApiError('image_decode_failed', 422, null))).toContain('beschaedigt');
    expect(attachmentFehlerText(new ApiError('image_processing_unavailable', 503, null))).toContain('nicht vollstaendig');
    expect(attachmentFehlerText(new ApiError('upload_incomplete', 400, null))).toContain('unvollstaendig');
    expect(attachmentFehlerText(new ApiError('upload_temp_unavailable', 503, null))).toContain('Zwischendatei');
  });
});
