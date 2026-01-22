import { useState, useCallback } from 'react';
import type { MouseEvent } from 'react';

export interface UseMenuReturn {
  anchorEl: HTMLElement | null;
  open: boolean;
  handleOpen: (event: MouseEvent<HTMLElement>) => void;
  handleClose: () => void;
}

/**
 * Custom Hook für Menü-State-Management
 * Reduziert Boilerplate für MUI Menu-Komponenten
 */
export function useMenu(): UseMenuReturn {
  const [anchorEl, setAnchorEl] = useState<HTMLElement | null>(null);
  const open = Boolean(anchorEl);

  const handleOpen = useCallback((event: MouseEvent<HTMLElement>) => {
    setAnchorEl(event.currentTarget);
  }, []);

  const handleClose = useCallback(() => {
    setAnchorEl(null);
  }, []);

  return {
    anchorEl,
    open,
    handleOpen,
    handleClose,
  };
}
