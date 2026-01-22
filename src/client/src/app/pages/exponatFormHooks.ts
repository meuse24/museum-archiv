import { useEffect, useRef, useState } from 'react';

type PendingObjektTypChange = { value: string; onChange: (value: string) => void };

export function useDirtyFormGuard(isDirty: boolean) {
  useEffect(() => {
    const handleBeforeUnload = (event: BeforeUnloadEvent) => {
      if (!isDirty) return;
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handleBeforeUnload);
    return () => window.removeEventListener('beforeunload', handleBeforeUnload);
  }, [isDirty]);
}

export function useObjektTypChangeGuard(
  objektTyp: string,
  detailHasValues: () => boolean,
  resetDetail: () => void,
) {
  const [dialogOpen, setDialogOpen] = useState(false);
  const [pending, setPending] = useState<PendingObjektTypChange | null>(null);
  const prevObjektTyp = useRef<string | null>(null);

  const setInitialObjektTyp = (value: string | null) => {
    prevObjektTyp.current = value;
  };

  const handleObjektTypChange = (next: string, onChange: (value: string) => void) => {
    const prev = prevObjektTyp.current || objektTyp;
    if (prev && next !== prev && detailHasValues()) {
      setPending({ value: next, onChange });
      setDialogOpen(true);
      return;
    }
    prevObjektTyp.current = next;
    onChange(next);
  };

  const confirmChange = () => {
    if (!pending) return;
    resetDetail();
    prevObjektTyp.current = pending.value;
    pending.onChange(pending.value);
    setDialogOpen(false);
    setPending(null);
  };

  const cancelChange = () => {
    setDialogOpen(false);
    setPending(null);
  };

  return {
    cancelChange,
    confirmChange,
    dialogOpen,
    handleObjektTypChange,
    setInitialObjektTyp,
  };
}
