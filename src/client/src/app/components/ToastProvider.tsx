import { createContext, useState, useCallback, type ReactNode } from 'react';
import { Snackbar, Alert, type AlertColor } from '@mui/material';

type Toast = {
  id: string;
  message: string;
  severity: AlertColor;
  autoHideDuration?: number;
};

export type ToastContextType = {
  showToast: (message: string, severity?: AlertColor, duration?: number) => void;
  success: (message: string, duration?: number) => void;
  error: (message: string, duration?: number) => void;
  warning: (message: string, duration?: number) => void;
  info: (message: string, duration?: number) => void;
};

// eslint-disable-next-line react-refresh/only-export-components
export const ToastContext = createContext<ToastContextType | null>(null);

const MAX_TOASTS = 3;  // Mobile-Limit

export function ToastProvider({ children }: { children: ReactNode }) {
  const [toasts, setToasts] = useState<Toast[]>([]);

  const showToast = useCallback((message: string, severity: AlertColor = 'info', autoHideDuration = 5000) => {
    const id = `toast-${Date.now()}-${Math.random()}`;
    setToasts((prev) => {
      const newToasts = [...prev, { id, message, severity, autoHideDuration }];
      // Nur MAX_TOASTS gleichzeitig (Mobile)
      return newToasts.slice(-MAX_TOASTS);
    });
  }, []);

  const success = useCallback((message: string, duration?: number) => showToast(message, 'success', duration || 3000), [showToast]);
  const error = useCallback((message: string, duration?: number) => showToast(message, 'error', duration || 7000), [showToast]);
  const warning = useCallback((message: string, duration?: number) => showToast(message, 'warning', duration || 5000), [showToast]);
  const info = useCallback((message: string, duration?: number) => showToast(message, 'info', duration || 4000), [showToast]);

  const handleClose = useCallback((id: string) => {
    setToasts((prev) => prev.filter((toast) => toast.id !== id));
  }, []);

  return (
    <ToastContext.Provider value={{ showToast, success, error, warning, info }}>
      {children}
      {toasts.map((toast, index) => (
        <Snackbar
          key={toast.id}
          open
          autoHideDuration={toast.autoHideDuration}
          onClose={() => handleClose(toast.id)}
          anchorOrigin={{ vertical: 'top', horizontal: 'right' }}
          sx={{
            // calc-basiert statt fixer mt (verhindert offscreen auf Mobile)
            top: { xs: `calc(16px + ${index * 72}px)`, sm: `calc(16px + ${index * 64}px)` },
            maxWidth: { xs: 'calc(100vw - 32px)', sm: 400 },
          }}
        >
          <Alert
            severity={toast.severity}
            variant="filled"
            onClose={() => handleClose(toast.id)}
            sx={{ width: '100%' }}
            // ARIA für Screenreader
            role="alert"
            aria-live={toast.severity === 'error' ? 'assertive' : 'polite'}
          >
            {toast.message}
          </Alert>
        </Snackbar>
      ))}
    </ToastContext.Provider>
  );
}
