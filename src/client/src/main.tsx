import { StrictMode, Suspense, lazy } from 'react';
import { createRoot } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { CssBaseline, ThemeProvider } from '@mui/material';
import { BrowserRouter } from 'react-router-dom';

import './index.css';
import { theme } from './theme';
import { AppRoutes } from './app/routes';
import { AuthProvider } from './app/auth/AuthContext';
import { ErrorBoundary } from './app/components/ErrorBoundary';
import { ToastProvider } from './app/components/ToastProvider';
import { NetworkStatusProvider } from './app/components/NetworkStatusProvider';
import { NetworkStatusBanner } from './app/components/NetworkStatusBanner';

// Lazy load DevTools only in development
const ReactQueryDevtools = import.meta.env.DEV
  ? lazy(() =>
      import('@tanstack/react-query-devtools').then((mod) => ({
        default: mod.ReactQueryDevtools,
      }))
    )
  : null;

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30 * 1000,           // 30 Sekunden (statt 0)
      gcTime: 5 * 60 * 1000,          // 5 Minuten (default)
      retry: 3,                        // 3 Retries (bereits default)
      // refetchOnWindowFocus bleibt true (default) - für frische Daten
    },
    mutations: {
      retry: false, // Bei Antwortverlust kann der Server bereits gespeichert haben.
    },
  },
});

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter basename={import.meta.env.BASE_URL}>
        <ThemeProvider theme={theme}>
          <CssBaseline />
          <NetworkStatusProvider>
            <ToastProvider>
              <AuthProvider>
                <ErrorBoundary>
                  <NetworkStatusBanner />
                  <AppRoutes />
                </ErrorBoundary>
              </AuthProvider>
            </ToastProvider>
          </NetworkStatusProvider>
          {ReactQueryDevtools && (
            <Suspense fallback={null}>
              <ReactQueryDevtools buttonPosition="bottom-left" initialIsOpen={false} />
            </Suspense>
          )}
        </ThemeProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </StrictMode>,
);
