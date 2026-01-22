import { createContext, useContext } from 'react';

export type NetworkStatus = {
  isOnline: boolean; // Browser navigator.onLine
  isConnected: boolean; // Backend erreichbar
  isChecking: boolean; // Pruefung laeuft gerade
  lastError: string | null; // Letzter Verbindungsfehler
  retryCount: number; // Anzahl Retry-Versuche
  nextRetryIn: number; // Sekunden bis naechster Retry
  checkConnection: () => Promise<void>;
  reset: () => void;
};

const NetworkStatusContext = createContext<NetworkStatus | null>(null);

export function useNetworkStatus(): NetworkStatus {
  const context = useContext(NetworkStatusContext);
  if (!context) {
    throw new Error('useNetworkStatus must be used within NetworkStatusProvider');
  }
  return context;
}

export { NetworkStatusContext };
