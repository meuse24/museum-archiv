import { Alert, AlertTitle, Button, Collapse } from '@mui/material';

import { useNetworkStatus } from '../hooks/useNetworkStatus';

export function NetworkStatusBanner() {
  const { isOnline, isConnected, lastError, nextRetryIn, checkConnection, isChecking } = useNetworkStatus();
  const showBanner = !isOnline || !isConnected;

  return (
    <Collapse in={showBanner}>
      <Alert
        severity="error"
        sx={{
          borderRadius: 0,
          position: 'sticky',
          top: 0,
          zIndex: 1300,
        }}
        action={
          <Button color="inherit" size="small" onClick={checkConnection} disabled={isChecking}>
            {isChecking ? 'Verbinde...' : 'Jetzt verbinden'}
          </Button>
        }
      >
        <AlertTitle>Verbindung unterbrochen</AlertTitle>
        {!isOnline && 'Keine Internetverbindung. '}
        {isOnline && !isConnected && `Server nicht erreichbar${lastError ? ` (${lastError})` : ''}. `}
        {nextRetryIn > 0 && `N\u00e4chster Versuch in ${nextRetryIn}s...`}
      </Alert>
    </Collapse>
  );
}
