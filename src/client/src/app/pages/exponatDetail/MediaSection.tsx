import { Alert } from '@mui/material';

import { MediaList } from '../../components/MediaList';
import type { MediaItem } from '../../components/MediaList';

type MediaSectionProps = {
  alertError: string | null;
  deletingId: number | null;
  editingId: number | null;
  items: MediaItem[];
  listError: string | null;
  loading: boolean;
  reorderDisabled: boolean;
  titleToggleId: number | null;
  onDelete?: (item: MediaItem) => void;
  onEdit?: (item: MediaItem) => void;
  onReorder?: (items: MediaItem[]) => void;
  onToggleTitle?: (item: MediaItem) => void;
};

export function MediaSection({
  alertError,
  deletingId,
  editingId,
  items,
  listError,
  loading,
  reorderDisabled,
  titleToggleId,
  onDelete,
  onEdit,
  onReorder,
  onToggleTitle,
}: MediaSectionProps) {
  return (
    <>
      <MediaList
        items={items}
        loading={loading}
        error={listError}
        onDelete={onDelete}
        onEdit={onEdit}
        onToggleTitle={onToggleTitle}
        onReorder={onReorder}
        reorderDisabled={reorderDisabled}
        deletingId={deletingId}
        editingId={editingId}
        titleToggleId={titleToggleId}
      />
      {alertError && <Alert severity="error">Medien: {alertError}</Alert>}
    </>
  );
}
