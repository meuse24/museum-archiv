import { Alert, Button, Divider, Stack } from '@mui/material';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';

import { useExponat } from '../api/hooks';
import { useAuth } from '../auth/AuthContext';
import { deleteExponat } from '../api/exponate';
import { encodeExponatCode } from '../../lib/exponatCode';
import { createQrLabelCanvas, downloadCanvasPng } from '../../lib/qrLabel';
import { useToast } from '../hooks/useToast';
import { ExponatDetailSkeleton } from '../components/ExponatDetailSkeleton';
import { DETAIL_FIELDS_DISPLAY } from '../constants/exponat';
import { DeleteExponatDialog } from './exponatDetail/DeleteExponatDialog';
import { DeleteMediaDialog } from './exponatDetail/DeleteMediaDialog';
import { DetailFields } from './exponatDetail/DetailFields';
import { DetailHeader } from './exponatDetail/DetailHeader';
import { DetailMeta } from './exponatDetail/DetailMeta';
import { DetailNav } from './exponatDetail/DetailNav';
import { EditMediaDialog } from './exponatDetail/EditMediaDialog';
import { MediaSection } from './exponatDetail/MediaSection';
import { UploadMediaDialog } from './exponatDetail/UploadMediaDialog';
import { useExponatMediaManager } from './exponatDetail/useExponatMediaManager';
import { useExponatNavigation, type ExponatNavState } from './exponatDetail/useExponatNavigation';

function formatValue(value: unknown): string {
  if (value === null || value === undefined || value === '') return '-';
  if (typeof value === 'boolean') return value ? 'ja' : 'nein';
  return String(value);
}

export function ExponatDetailPage() {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const location = useLocation();
  const { user } = useAuth();
  const qc = useQueryClient();
  const toast = useToast();
  const navState = (location.state as { nav?: ExponatNavState } | null)?.nav ?? null;
  const { data, isLoading, isError, error } = useExponat(id);
  const [deleteError, setDeleteError] = useState<string | null>(null);
  const [qrError, setQrError] = useState<string | null>(null);
  const [qrNotice, setQrNotice] = useState<string | null>(null);
  const [qrBusy, setQrBusy] = useState(false);
  const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
  const mediaManager = useExponatMediaManager({ exponatId: data?.id, mediaId: id });
  const nav = useExponatNavigation({
    navState,
    disabled: mediaManager.pending.upload || mediaManager.pending.edit || mediaManager.pending.delete,
    hasUnsavedChanges: mediaManager.hasUnsavedChanges,
    navigate,
  });

  const deleteExponatMut = useMutation({
    mutationFn: (exponatId: number) => deleteExponat(exponatId),
    onSuccess: () => {
      toast.success('Exponat gelöscht');
      qc.invalidateQueries({ queryKey: ['exponate'] });
      navigate('/exponate');
    },
    onError: () => {
      toast.error('Fehler beim Löschen des Exponats');
    },
  });
  const reorderDisabled = mediaManager.reorderDisabled;

  if (isLoading) {
    return <ExponatDetailSkeleton />;
  }

  if (isError) {
    return <Alert severity="error">Fehler: {error instanceof Error ? error.message : 'Unbekannt'}</Alert>;
  }

  if (!data) {
    return <Alert severity="info">Kein Exponat gefunden.</Alert>;
  }

  const detailData =
    data.detail && typeof data.detail === 'object'
      ? (data.detail as Record<string, unknown>)
      : {};
  const detailFields = DETAIL_FIELDS_DISPLAY[data.objekt_typ] || [];
  const detailEntries =
    detailFields.length > 0
      ? detailFields.map((field) => ({
          label: field.label,
          value: formatValue(detailData[field.key]),
        }))
      : Object.entries(detailData).map(([key, value]) => ({
          label: key,
          value: formatValue(value),
        }));
  const baseFields = [
    { label: 'Inventarnummer', value: formatValue(data.inventarnummer) },
    { label: 'Aktenzahl', value: formatValue(data.aktenzahl) },
    { label: 'Kategorie', value: formatValue(data.kategorie_name) },
    { label: 'Epoche', value: formatValue(data.epoche) },
    { label: 'Standort', value: formatValue(data.standort) },
    { label: 'Raum', value: formatValue(data.raum) },
    { label: 'Raum-Detail', value: formatValue(data.raum_detail) },
    { label: 'Herkunft', value: formatValue(data.herkunft) },
    { label: 'Herkunft-Jahr', value: formatValue(data.herkunft_jahr) },
    { label: 'Herkunft-Notiz', value: formatValue(data.herkunft_notiz) },
    { label: 'Zustand', value: formatValue(data.zustand) },
    { label: 'Zustand-Notiz', value: formatValue(data.zustand_notiz) },
    { label: 'Wert', value: formatValue(data.wert) },
    { label: 'Wert-Jahr', value: formatValue(data.wert_jahr) },
    { label: 'Wert-Schätzer', value: formatValue(data.wert_schaetzer) },
    { label: 'Wert-Notiz', value: formatValue(data.wert_notiz) },
    { label: 'Wert-Versicherung', value: formatValue(data.wert_versicherung) },
    { label: 'Erstellt am', value: formatValue(data.erstellt_am) },
    { label: 'Aktualisiert am', value: formatValue(data.aktualisiert_am) },
  ];
  const media = mediaManager.mediaItems;
  const visitorUrl = `/exponat?code=${encodeExponatCode(data.id)}`;
  const mediaListError = mediaManager.mediaListError;

  const handleDeleteExponat = () => {
    if (!data) return;
    setDeleteDialogOpen(true);
  };

  const confirmDeleteExponat = async () => {
    if (!data) return;
    setDeleteDialogOpen(false);
    setDeleteError(null);
    try {
      await deleteExponatMut.mutateAsync(data.id);
    } catch (err) {
      setDeleteError(err instanceof Error ? err.message : 'Löschen fehlgeschlagen.');
    }
  };

  const handleDownloadQr = async () => {
    setQrError(null);
    setQrNotice(null);
    if (!data) return;
    setQrBusy(true);
    try {
      const baseUrl = import.meta.env.BASE_URL.endsWith('/') ? import.meta.env.BASE_URL : `${import.meta.env.BASE_URL}/`;
      const publicUrl = `${window.location.origin}${baseUrl}exponat?code=${encodeExponatCode(data.id)}`;
      const canvas = await createQrLabelCanvas({ url: publicUrl, title: data.titel, id: data.id });
      const result = await downloadCanvasPng(canvas, `exponat-${data.id}-qr.png`);
      if (result === 'shared') {
        setQrNotice('QR-Code wurde zum Teilen geöffnet.');
      } else if (result === 'opened') {
        setQrNotice('QR-Code wurde in einem neuen Tab geöffnet. Auf iPhone/iPad: Bild lange drücken zum Speichern.');
      }
    } catch {
      setQrError('QR-Code konnte nicht erzeugt werden.');
    } finally {
      setQrBusy(false);
    }
  };

  return (
    <Stack spacing={2}>
      <DetailNav
        active={nav.navActive}
        backToResultsUrl={nav.backToResultsUrl}
        canNext={nav.canNext}
        canPrev={nav.canPrev}
        disabled={nav.navDisabled}
        navError={nav.navError}
        navPosition={nav.navPosition}
        navTotalItems={nav.navTotalItems}
        onNavigate={nav.handleNavigate}
      />
      <DetailHeader
        deletePending={deleteExponatMut.isPending}
        exponatId={data.id}
        onDelete={handleDeleteExponat}
        onDownloadQr={handleDownloadQr}
        qrBusy={qrBusy}
        showEditorActions={Boolean(user)}
        title={data.titel}
        visitorUrl={visitorUrl}
      />
      <DetailMeta
        exponatId={data.id}
        objektTyp={data.objekt_typ}
        kategorieName={data.kategorie_name ?? '-'}
        qrError={qrError}
        qrNotice={qrNotice}
      />
      <DetailFields
        baseFields={baseFields}
        description={data.beschreibung ?? 'Keine Beschreibung'}
        detailEntries={detailEntries}
        objektTyp={data.objekt_typ}
      />
      <Divider />
      <MediaSection
        alertError={mediaManager.mediaError}
        deletingId={mediaManager.deletingId}
        editingId={mediaManager.editingId}
        items={media}
        listError={mediaListError}
        loading={mediaManager.mediaQuery.isLoading}
        onDelete={user ? mediaManager.actions.onDelete : undefined}
        onEdit={user ? mediaManager.actions.onEdit : undefined}
        onToggleTitle={user ? mediaManager.actions.onToggleTitle : undefined}
        onReorder={user ? mediaManager.actions.onReorder : undefined}
        reorderDisabled={reorderDisabled}
        titleToggleId={mediaManager.titleToggleId}
      />
      {mediaManager.edit.item && (
        <EditMediaDialog
          description={mediaManager.edit.description}
          error={mediaManager.edit.error}
          isTitle={mediaManager.edit.isTitle}
          onClose={mediaManager.edit.onClose}
          onSave={mediaManager.edit.onSave}
          open
          pending={mediaManager.edit.pending}
          setDescription={mediaManager.edit.setDescription}
          setIsTitle={mediaManager.edit.setIsTitle}
          setTitle={mediaManager.edit.setTitle}
          title={mediaManager.edit.title}
        />
      )}
      {deleteError && <Alert severity="error">Exponat: {deleteError}</Alert>}
      {user && (
        <Stack spacing={1.5}>
          <Divider />
          <Button variant="outlined" size="small" onClick={mediaManager.upload.openDialog} disabled={mediaManager.upload.pending}>
            Medium hinzufügen
          </Button>
        </Stack>
      )}
      {user && (
        <UploadMediaDialog
          description={mediaManager.upload.description}
          error={mediaManager.upload.error}
          file={mediaManager.upload.file}
          fileInputRef={mediaManager.upload.fileInputRef}
          isTitle={mediaManager.upload.isTitle}
          onClose={mediaManager.upload.onClose}
          onReset={mediaManager.upload.onReset}
          onSubmit={mediaManager.upload.onSubmit}
          open={mediaManager.upload.dialogOpen}
          pending={mediaManager.upload.pending}
          setDescription={mediaManager.upload.setDescription}
          setFile={mediaManager.upload.setFile}
          setIsTitle={mediaManager.upload.setIsTitle}
          setTitle={mediaManager.upload.setTitle}
          title={mediaManager.upload.title}
        />
      )}

      <DeleteExponatDialog
        onClose={() => setDeleteDialogOpen(false)}
        onConfirm={confirmDeleteExponat}
        open={deleteDialogOpen}
        pending={deleteExponatMut.isPending}
      />

      <DeleteMediaDialog
        onClose={mediaManager.deleteDialog.onClose}
        onConfirm={mediaManager.deleteDialog.onConfirm}
        open={mediaManager.deleteDialog.open}
        pending={mediaManager.deleteDialog.pending}
      />
    </Stack>
  );
}
