import { type ReactNode, useCallback, useEffect, useRef, useState } from 'react';

import { NetworkStatusContext, type NetworkStatus } from '../hooks/useNetworkStatus';
import { apiFetch, ApiError } from '../../lib/api';

type Props = {
  children: ReactNode;
};

export function NetworkStatusProvider({ children }: Props) {
  const [state, setState] = useState<Omit<NetworkStatus, 'checkConnection' | 'reset'>>({
    isOnline: navigator.onLine,
    isConnected: true,
    isChecking: false,
    lastError: null,
    retryCount: 0,
    nextRetryIn: 0,
  });

  const retryTimeoutRef = useRef<number | null>(null);
  const isCheckingRef = useRef(false);

  const clearRetryTimer = useCallback(() => {
    if (retryTimeoutRef.current !== null) {
      clearTimeout(retryTimeoutRef.current);
      retryTimeoutRef.current = null;
    }
  }, []);

  const scheduleRetry = useCallback(
    (retryDelay: number, retryFn: () => void) => {
      clearRetryTimer();

      if (!navigator.onLine) {
        return;
      }

      if (retryDelay > 0) {
        retryTimeoutRef.current = window.setTimeout(() => {
          retryFn();
        }, retryDelay * 1000);
      }
    },
    [clearRetryTimer],
  );

  const checkConnection = useCallback(async function runCheck() {
    // Early return if already checking
    if (isCheckingRef.current) {
      return;
    }

    isCheckingRef.current = true;
    setState((prev) => ({ ...prev, isChecking: true }));

    try {
      // Lightweight check: GET /auth/me (bereits vorhanden)
      await apiFetch('/auth/me', {
        timeoutMs: 10000, // 10s Timeout fuer schnelles Feedback
      });

      // Erfolg: Reset alles
      isCheckingRef.current = false;
      clearRetryTimer();

      setState({
        isOnline: navigator.onLine,
        isConnected: true,
        isChecking: false,
        lastError: null,
        retryCount: 0,
        nextRetryIn: 0,
      });
    } catch (err) {
      isCheckingRef.current = false;

      // Nur echte Netzwerkfehler, NICHT 401/403
      if (err instanceof ApiError && [401, 403].includes(err.status)) {
        // Auth-Error, aber Server ist erreichbar
        setState((prev) => ({
          ...prev,
          isConnected: true,
          isChecking: false,
        }));
        return;
      }

      // Echter Netzwerkfehler - use functional update to avoid stale closure
      const errorMessage = err instanceof Error ? err.message : 'Verbindung fehlgeschlagen';

      let retryDelay = 0;

      setState((prev) => {
        const newRetryCount = prev.retryCount + 1;
        const online = navigator.onLine;
        retryDelay = online ? Math.min(5 * Math.pow(2, newRetryCount - 1), 60) : 0; // 5s, 10s, 20s, 40s, 60s max

        return {
          isOnline: online,
          isConnected: false,
          isChecking: false,
          lastError: errorMessage,
          retryCount: newRetryCount,
          nextRetryIn: retryDelay,
        };
      });

      scheduleRetry(retryDelay, runCheck);
    }
  }, [clearRetryTimer, scheduleRetry]);

  const reset = useCallback(() => {
    isCheckingRef.current = false;
    clearRetryTimer();

    setState({
      isOnline: navigator.onLine,
      isConnected: true,
      isChecking: false,
      lastError: null,
      retryCount: 0,
      nextRetryIn: 0,
    });
  }, [clearRetryTimer]);

  // Initial connectivity check on mount
  useEffect(() => {
    // Small delay to avoid blocking initial render
    const timer = setTimeout(() => {
      checkConnection();
    }, 100);

    return () => clearTimeout(timer);
  }, [checkConnection]); // Only run on mount

  // Browser Event Listeners
  useEffect(() => {
    const handleOnline = () => {
      setState((prev) => ({ ...prev, isOnline: true }));
      checkConnection();
    };

    const handleOffline = () => {
      // Clear any pending retry timer
      clearRetryTimer();

      setState((prev) => ({
        ...prev,
        isOnline: false,
        isConnected: false,
        lastError: 'Keine Internetverbindung',
        nextRetryIn: 0,
      }));
    };

    const handleFocus = () => {
      if (!state.isConnected && navigator.onLine) {
        checkConnection();
      }
    };

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    window.addEventListener('focus', handleFocus);

    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
      window.removeEventListener('focus', handleFocus);
    };
  }, [checkConnection, clearRetryTimer, state.isConnected]);

  // Cleanup on unmount
  useEffect(() => {
    return () => {
      clearRetryTimer();
    };
  }, [clearRetryTimer]);

  // Countdown Timer
  useEffect(() => {
    if (state.nextRetryIn > 0) {
      const timer = setInterval(() => {
        setState((prev) => ({
          ...prev,
          nextRetryIn: Math.max(0, prev.nextRetryIn - 1),
        }));
      }, 1000);

      return () => clearInterval(timer);
    }
  }, [state.nextRetryIn]);

  const value: NetworkStatus = {
    ...state,
    checkConnection,
    reset,
  };

  return <NetworkStatusContext.Provider value={value}>{children}</NetworkStatusContext.Provider>;
}
