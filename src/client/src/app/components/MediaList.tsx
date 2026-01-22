import { Alert, Box, CircularProgress, IconButton, Menu, MenuItem, Skeleton, Stack, Typography } from '@mui/material';
import DragIndicatorIcon from '@mui/icons-material/DragIndicator';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import { useState } from 'react';
import type { DragEvent, MouseEvent } from 'react';

import { useMenu } from '../hooks/useMenu';

export type MediaItem = {
  id: number;
  dateiname: string;
  media_url?: string;
  titel: string | null;
  beschreibung: string | null;
  ist_titelbild: boolean;
  sortierung: number;
  mime_typ: string | null;
  dateigroesse: number | null;
  hochgeladen_am: string;
};

type Props = {
  items: MediaItem[];
  loading?: boolean;
  error?: string | null;
  onDelete?: (item: MediaItem) => void;
  onEdit?: (item: MediaItem) => void;
  onToggleTitle?: (item: MediaItem) => void;
  onReorder?: (items: MediaItem[]) => void;
  reorderDisabled?: boolean;
  deletingId?: number | null;
  editingId?: number | null;
  titleToggleId?: number | null;
};

function mediaUrl(relativePath: string, absoluteUrl?: string | null): string {
  if (absoluteUrl) return absoluteUrl;
  if (relativePath.startsWith('http://') || relativePath.startsWith('https://')) return relativePath;
  const cleaned = relativePath.replace(/^\/+/, '');
  const basePath = import.meta.env.BASE_URL.replace(/\/$/, '');
  const base = `${window.location.protocol}//${window.location.host}${basePath}`;
  return `${base}/${cleaned}`;
}

function fileLabel(path: string): string {
  const parts = path.replace(/\\/g, '/').split('/');
  return parts[parts.length - 1] || path;
}

type DropPosition = 'before' | 'after';

function moveMediaItem(items: MediaItem[], fromId: number, toId: number, position: DropPosition): MediaItem[] {
  const fromIndex = items.findIndex((item) => item.id === fromId);
  const toIndex = items.findIndex((item) => item.id === toId);
  if (fromIndex < 0 || toIndex < 0 || fromIndex === toIndex) return items;
  const next = [...items];
  const [moved] = next.splice(fromIndex, 1);
  let insertIndex = position === 'after' ? toIndex + 1 : toIndex;
  if (fromIndex < insertIndex) {
    insertIndex -= 1;
  }
  next.splice(insertIndex, 0, moved);
  return next;
}

export function MediaList({
  items,
  loading,
  error,
  onDelete,
  onEdit,
  onToggleTitle,
  onReorder,
  reorderDisabled,
  deletingId,
  editingId,
  titleToggleId,
}: Props) {
  const [draggingId, setDraggingId] = useState<number | null>(null);
  const [dragOver, setDragOver] = useState<{ id: number; position: DropPosition } | null>(null);
  const actionMenu = useMenu();
  const [actionItem, setActionItem] = useState<MediaItem | null>(null);

  const canManage = Boolean(onDelete || onEdit || onToggleTitle);
  const showReorder = Boolean(onReorder) && items.length > 1;
  const canReorder = showReorder && !reorderDisabled;

  if (loading) {
    return (
      <Stack direction="row" spacing={1} alignItems="center">
        <CircularProgress size={20} /> <Typography variant="body2">Lade Medien...</Typography>
      </Stack>
    );
  }

  if (error) {
    return <Alert severity="error">Medien: {error}</Alert>;
  }

  const handleDragStart = (event: DragEvent<HTMLButtonElement>, item: MediaItem) => {
    if (!canReorder || item.ist_titelbild) return;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', String(item.id));
    setDraggingId(item.id);
  };

  const handleDragEnd = () => {
    setDraggingId(null);
    setDragOver(null);
  };

  const handleDragOver = (event: DragEvent<HTMLDivElement>, item: MediaItem) => {
    if (!canReorder || draggingId === null || item.ist_titelbild || draggingId === item.id) return;
    event.preventDefault();
    const rect = event.currentTarget.getBoundingClientRect();
    const position: DropPosition = event.clientY - rect.top < rect.height / 2 ? 'before' : 'after';
    if (!dragOver || dragOver.id !== item.id || dragOver.position !== position) {
      setDragOver({ id: item.id, position });
    }
  };

  const handleDrop = (event: DragEvent<HTMLDivElement>, item: MediaItem) => {
    if (!canReorder || draggingId === null || item.ist_titelbild || draggingId === item.id) return;
    event.preventDefault();
    const position = dragOver && dragOver.id === item.id ? dragOver.position : 'before';
    const nextItems = moveMediaItem(items, draggingId, item.id, position);
    setDraggingId(null);
    setDragOver(null);
    if (nextItems !== items) {
      onReorder?.(nextItems);
    }
  };

  const handleActionOpen = (event: MouseEvent<HTMLElement>, item: MediaItem) => {
    actionMenu.handleOpen(event);
    setActionItem(item);
  };

  const handleActionClose = () => {
    actionMenu.handleClose();
    setActionItem(null);
  };

  return (
    <Stack spacing={1.5}>
      <Typography variant="subtitle2">Medien</Typography>
      {items.length === 0 && <Typography variant="body2">Keine Medien vorhanden.</Typography>}
      {items.length > 0 && (
        <Stack spacing={1}>
          {items.map((m) => (
            <Box
              key={m.id}
              onDragOver={(event) => handleDragOver(event, m)}
              onDrop={(event) => handleDrop(event, m)}
              onDragLeave={() => {
                if (dragOver?.id === m.id) setDragOver(null);
              }}
              sx={{
                p: 1.5,
                border: '1px solid rgba(255,255,255,0.08)',
                borderRadius: 1.5,
                bgcolor: 'rgba(255,255,255,0.03)',
                boxShadow:
                  dragOver?.id === m.id
                    ? dragOver.position === 'before'
                      ? 'inset 0 2px 0 0 rgba(144,202,249,0.8)'
                      : 'inset 0 -2px 0 0 rgba(144,202,249,0.8)'
                    : 'none',
              }}
            >
              <Stack
                direction={{ xs: 'column', sm: 'row' }}
                spacing={1.5}
                alignItems={{ xs: 'stretch', sm: 'center' }}
                justifyContent="space-between"
              >
                <Stack direction="row" spacing={1.5} alignItems="center" sx={{ flex: 1, minWidth: 0 }}>
                  {showReorder && (
                    <IconButton
                      size="small"
                      draggable={canReorder && !m.ist_titelbild}
                      onDragStart={(event) => handleDragStart(event, m)}
                      onDragEnd={handleDragEnd}
                      disabled={!canReorder || m.ist_titelbild}
                      aria-label="Reihenfolge ziehen"
                      sx={{ cursor: !canReorder || m.ist_titelbild ? 'not-allowed' : 'grab' }}
                    >
                      <DragIndicatorIcon fontSize="small" />
                    </IconButton>
                  )}
                  {m.dateiname ? (
                    <Box
                      component="a"
                      href={mediaUrl(m.dateiname, m.media_url)}
                      target="_blank"
                      rel="noreferrer"
                      aria-label="Medium öffnen"
                      sx={{ display: 'inline-flex', textDecoration: 'none' }}
                    >
                      <Thumbnail item={m} />
                    </Box>
                  ) : (
                    <Thumbnail item={m} />
                  )}
                  <Box sx={{ minWidth: 0 }}>
                    <Typography variant="subtitle2" noWrap>
                      {m.titel || fileLabel(m.dateiname)}
                    </Typography>
                    <Typography variant="body2" color="text.secondary">
                      {[m.mime_typ ?? '-', `${m.dateigroesse ?? 0} bytes`, m.ist_titelbild ? 'Titelbild' : null].filter(Boolean).join(' • ')}
                    </Typography>
                  </Box>
                </Stack>
                <Stack
                  direction="row"
                  spacing={1}
                  alignItems="center"
                  sx={{ flexWrap: 'wrap', justifyContent: 'flex-end', width: { xs: '100%', sm: 'auto' } }}
                >
                  {(m.dateiname || onEdit || onToggleTitle || onDelete) && (
                    <IconButton
                      size="small"
                      onClick={(event) => handleActionOpen(event, m)}
                      aria-label="Medienaktionen"
                      sx={{ ml: 'auto' }}
                    >
                      <MoreVertIcon fontSize="small" />
                    </IconButton>
                  )}
                </Stack>
              </Stack>
              {m.beschreibung && (
                <Typography variant="body2" color="text.secondary">
                  {m.beschreibung}
                </Typography>
              )}
              <Typography variant="caption" color="text.secondary">
                Hochgeladen am {m.hochgeladen_am}
              </Typography>
            </Box>
          ))}
        </Stack>
      )}
      <Menu
        anchorEl={actionMenu.anchorEl}
        open={actionMenu.open}
        onClose={handleActionClose}
        autoFocus
        disableRestoreFocus
      >
        {actionItem?.dateiname && (
          <MenuItem
            component="a"
            href={mediaUrl(actionItem.dateiname, actionItem.media_url)}
            target="_blank"
            rel="noreferrer"
            onClick={handleActionClose}
          >
            Öffnen
          </MenuItem>
        )}
        {actionItem && onEdit && (
          <MenuItem
            onClick={() => {
              handleActionClose();
              onEdit(actionItem);
            }}
            disabled={editingId === actionItem.id}
          >
            Bearbeiten
          </MenuItem>
        )}
        {actionItem && canManage && onToggleTitle && (
          <MenuItem
            onClick={() => {
              handleActionClose();
              onToggleTitle(actionItem);
            }}
            disabled={titleToggleId === actionItem.id}
          >
            {actionItem.ist_titelbild ? 'Titelbild entfernen' : 'Als Titelbild'}
          </MenuItem>
        )}
        {actionItem && canManage && onDelete && (
          <MenuItem
            onClick={() => {
              handleActionClose();
              onDelete(actionItem);
            }}
            disabled={deletingId === actionItem.id}
            sx={{ color: 'error.main' }}
          >
            Löschen
          </MenuItem>
        )}
      </Menu>
    </Stack>
  );
}

function Thumbnail({ item }: { item: MediaItem }) {
  const isImage = Boolean(item.dateiname && item.mime_typ?.startsWith('image/'));
  const url = isImage ? mediaUrl(item.dateiname, item.media_url) : '';
  const [loadedUrl, setLoadedUrl] = useState<string | null>(null);
  const loaded = url !== '' && loadedUrl === url;

  return (
    <Box
      sx={{
        width: 88,
        height: 66,
        borderRadius: 1,
        overflow: 'hidden',
        bgcolor: 'rgba(255,255,255,0.06)',
        border: '1px solid rgba(255,255,255,0.08)',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        position: 'relative',
        flexShrink: 0,
      }}
    >
      {isImage ? (
        <>
          <Skeleton
            variant="rectangular"
            animation="wave"
            sx={{
              position: 'absolute',
              inset: 0,
              borderRadius: 1,
              opacity: loaded ? 0 : 1,
              transition: 'opacity 180ms ease',
            }}
          />
          <Box
            component="img"
            src={url}
            alt=""
            loading="lazy"
            decoding="async"
            onLoad={() => setLoadedUrl(url)}
            onError={() => setLoadedUrl(url)}
            sx={{
              width: '100%',
              height: '100%',
              objectFit: 'cover',
              opacity: loaded ? 1 : 0,
              transition: 'opacity 180ms ease',
            }}
          />
        </>
      ) : (
        <Typography variant="caption" color="text.secondary">
          Kein Bild
        </Typography>
      )}
    </Box>
  );
}
