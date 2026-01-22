import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';

import type { MediaItem } from '../../components/MediaList';
import { useMedia } from '../../api/hooks';
import { deleteMedia, reorderMedia, updateMedia, uploadMedia } from '../../api/media';
import { useToast } from '../../hooks/useToast';

type UseExponatMediaManagerArgs = {
  exponatId?: number;
  mediaId?: number | string;
};

export function useExponatMediaManager({ exponatId, mediaId }: UseExponatMediaManagerArgs) {
  const qc = useQueryClient();
  const toast = useToast();
  const mediaQuery = useMedia(mediaId);
  const mediaQueryKey = mediaId ? ['media', mediaId] : ['media', 'none'];

  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const [uploadTitle, setUploadTitle] = useState('');
  const [uploadDescription, setUploadDescription] = useState('');
  const [uploadIsTitle, setUploadIsTitle] = useState(false);
  const [uploadError, setUploadError] = useState<string | null>(null);
  const [uploadDialogOpen, setUploadDialogOpen] = useState(false);
  const [mediaError, setMediaError] = useState<string | null>(null);
  const [deletingId, setDeletingId] = useState<number | null>(null);
  const [titleToggleId, setTitleToggleId] = useState<number | null>(null);
  const [editingItem, setEditingItem] = useState<MediaItem | null>(null);
  const [mediaItems, setMediaItems] = useState<MediaItem[]>([]);
  const [editTitle, setEditTitle] = useState('');
  const [editDescription, setEditDescription] = useState('');
  const [editIsTitle, setEditIsTitle] = useState(false);
  const [editError, setEditError] = useState<string | null>(null);
  const [deleteMediaDialogOpen, setDeleteMediaDialogOpen] = useState(false);
  const [mediaToDelete, setMediaToDelete] = useState<MediaItem | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);

  useEffect(() => {
    setMediaItems(mediaQuery.data ?? []);
  }, [mediaQuery.data]);

  const resetUploadForm = () => {
    setUploadFile(null);
    setUploadTitle('');
    setUploadDescription('');
    setUploadIsTitle(false);
    setUploadError(null);
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  };

  const uploadMut = useMutation({
    mutationFn: ({ formData }: { formData: FormData }) => {
      if (!exponatId) throw new Error('Kein Exponat ausgew\u00e4hlt.');
      return uploadMedia(exponatId, formData);
    },
    onSuccess: () => {
      toast.success('Medium hochgeladen');
      resetUploadForm();
      setUploadDialogOpen(false);
      qc.invalidateQueries({ queryKey: mediaQueryKey });
    },
    onError: () => {
      toast.error('Fehler beim Hochladen');
    },
  });

  const updateMut = useMutation({
    mutationFn: ({ mediaId, ist_titelbild }: { mediaId: number; ist_titelbild: boolean }) => {
      if (!exponatId) throw new Error('Kein Exponat ausgew\u00e4hlt.');
      return updateMedia(exponatId, mediaId, { ist_titelbild });
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: mediaQueryKey });
    },
  });

  const editMut = useMutation({
    mutationFn: ({
      mediaId,
      payload,
    }: {
      mediaId: number;
      payload: Partial<{ titel: string; beschreibung: string; ist_titelbild: boolean; sortierung: number }>;
    }) => {
      if (!exponatId) throw new Error('Kein Exponat ausgew\u00e4hlt.');
      return updateMedia(exponatId, mediaId, payload);
    },
    onSuccess: () => {
      toast.success('Medium aktualisiert');
      qc.invalidateQueries({ queryKey: mediaQueryKey });
      setEditingItem(null);
    },
    onError: () => {
      toast.error('Fehler beim Aktualisieren');
    },
  });

  const reorderMut = useMutation({
    mutationFn: ({ order }: { order: number[] }) => {
      if (!exponatId) throw new Error('Kein Exponat ausgew\u00e4hlt.');
      return reorderMedia(exponatId, order);
    },
    onSuccess: (nextItems) => {
      qc.setQueryData(mediaQueryKey, nextItems);
      setMediaError(null);
    },
  });

  const deleteMut = useMutation({
    mutationFn: ({ mediaId }: { mediaId: number }) => {
      if (!exponatId) throw new Error('Kein Exponat ausgew\u00e4hlt.');
      return deleteMedia(exponatId, mediaId);
    },
    onSuccess: () => {
      toast.success('Medium gel\u00f6scht');
      qc.invalidateQueries({ queryKey: mediaQueryKey });
    },
    onError: () => {
      toast.error('Fehler beim L\u00f6schen');
    },
  });

  const uploadDirty =
    Boolean(uploadFile) ||
    uploadTitle.trim() !== '' ||
    uploadDescription.trim() !== '' ||
    uploadIsTitle;
  const editDirty =
    Boolean(editingItem) &&
    (editTitle.trim() !== (editingItem?.titel ?? '') ||
      editDescription.trim() !== (editingItem?.beschreibung ?? '') ||
      editIsTitle !== Boolean(editingItem?.ist_titelbild));
  const hasUnsavedChanges = uploadDirty || editDirty;

  const mediaListError = mediaQuery.isError ? (mediaQuery.error instanceof Error ? mediaQuery.error.message : 'Fehler') : null;
  const reorderDisabled = reorderMut.isPending || uploadMut.isPending || editMut.isPending || deleteMut.isPending || updateMut.isPending;
  const editingId = editMut.isPending && editingItem ? editingItem.id : null;

  const handleUpload = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!exponatId) return;
    if (!uploadFile) {
      setUploadError('Bitte eine Datei w\u00e4hlen.');
      return;
    }
    setUploadError(null);
    const formData = new FormData();
    formData.append('file', uploadFile);
    if (uploadTitle.trim()) formData.append('titel', uploadTitle.trim());
    if (uploadDescription.trim()) formData.append('beschreibung', uploadDescription.trim());
    if (uploadIsTitle) formData.append('ist_titelbild', '1');
    try {
      await uploadMut.mutateAsync({ formData });
    } catch (err) {
      setUploadError(err instanceof Error ? err.message : 'Upload fehlgeschlagen.');
    }
  };

  const handleUploadClose = () => {
    if (uploadMut.isPending) return;
    setUploadDialogOpen(false);
    resetUploadForm();
  };

  const handleDelete = (item: MediaItem) => {
    if (!exponatId) return;
    setMediaToDelete(item);
    setDeleteMediaDialogOpen(true);
  };

  const confirmDeleteMedia = async () => {
    if (!exponatId || !mediaToDelete) return;
    setDeleteMediaDialogOpen(false);
    setMediaError(null);
    setDeletingId(mediaToDelete.id);
    try {
      await deleteMut.mutateAsync({ mediaId: mediaToDelete.id });
    } catch (err) {
      setMediaError(err instanceof Error ? err.message : 'L\u00f6schen fehlgeschlagen.');
    } finally {
      setDeletingId(null);
      setMediaToDelete(null);
    }
  };

  const handleToggleTitle = async (item: MediaItem) => {
    if (!exponatId) return;
    setMediaError(null);
    setTitleToggleId(item.id);
    try {
      await updateMut.mutateAsync({ mediaId: item.id, ist_titelbild: !item.ist_titelbild });
    } catch (err) {
      setMediaError(err instanceof Error ? err.message : 'Titelbild konnte nicht gesetzt werden.');
    } finally {
      setTitleToggleId(null);
    }
  };

  const handleReorderMedia = (nextItems: MediaItem[]) => {
    if (!exponatId || reorderMut.isPending) return;
    const prevItems = mediaItems;
    const nextItemsWithSort = nextItems.map((item, index) => ({ ...item, sortierung: index }));
    setMediaItems(nextItemsWithSort);
    setMediaError(null);
    reorderMut.mutate(
      { order: nextItemsWithSort.map((item) => item.id) },
      {
        onError: (err) => {
          setMediaError(err instanceof Error ? err.message : 'Sortierung konnte nicht gespeichert werden.');
          setMediaItems(prevItems);
        },
      }
    );
  };

  const handleEdit = (item: MediaItem) => {
    setEditError(null);
    setEditingItem(item);
    setEditTitle(item.titel ?? '');
    setEditDescription(item.beschreibung ?? '');
    setEditIsTitle(Boolean(item.ist_titelbild));
  };

  const handleEditClose = () => {
    if (editMut.isPending) return;
    setEditingItem(null);
    setEditError(null);
  };

  const handleEditSave = async () => {
    if (!exponatId || !editingItem) return;
    setEditError(null);
    try {
      await editMut.mutateAsync({
        mediaId: editingItem.id,
        payload: {
          titel: editTitle.trim(),
          beschreibung: editDescription.trim(),
          ist_titelbild: editIsTitle,
        },
      });
    } catch (err) {
      setEditError(err instanceof Error ? err.message : 'Bearbeiten fehlgeschlagen.');
    }
  };

  const closeDeleteDialog = () => {
    setDeleteMediaDialogOpen(false);
    setMediaToDelete(null);
  };

  return {
    mediaItems,
    mediaQuery,
    mediaListError,
    mediaError,
    deletingId,
    titleToggleId,
    reorderDisabled,
    editingId,
    hasUnsavedChanges,
    upload: {
      dialogOpen: uploadDialogOpen,
      error: uploadError,
      file: uploadFile,
      fileInputRef,
      isTitle: uploadIsTitle,
      pending: uploadMut.isPending,
      title: uploadTitle,
      description: uploadDescription,
      onClose: handleUploadClose,
      onReset: resetUploadForm,
      onSubmit: handleUpload,
      openDialog: () => setUploadDialogOpen(true),
      setDescription: setUploadDescription,
      setFile: setUploadFile,
      setIsTitle: setUploadIsTitle,
      setTitle: setUploadTitle,
    },
    edit: {
      item: editingItem,
      description: editDescription,
      error: editError,
      isTitle: editIsTitle,
      pending: editMut.isPending,
      title: editTitle,
      onClose: handleEditClose,
      onOpen: handleEdit,
      onSave: handleEditSave,
      setDescription: setEditDescription,
      setIsTitle: setEditIsTitle,
      setTitle: setEditTitle,
    },
    deleteDialog: {
      open: deleteMediaDialogOpen,
      pending: deleteMut.isPending,
      onClose: closeDeleteDialog,
      onConfirm: confirmDeleteMedia,
    },
    actions: {
      onDelete: handleDelete,
      onEdit: handleEdit,
      onToggleTitle: handleToggleTitle,
      onReorder: handleReorderMedia,
    },
    pending: {
      upload: uploadMut.isPending,
      edit: editMut.isPending,
      delete: deleteMut.isPending,
    },
  };
}
