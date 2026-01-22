import React, { Component } from 'react';
import { Alert, Box, Button, Stack, Typography } from '@mui/material';
import { useNavigate, useParams } from 'react-router-dom';
import WarningIcon from '@mui/icons-material/Warning';

type Props = {
  children: React.ReactNode;
  fallbackPath?: string;
  resetKey?: string;
};

type State = { hasError: boolean; error?: Error };

class RouteErrorBoundaryClass extends Component<Props & { navigate: ReturnType<typeof useNavigate> }, State> {
  state: State = { hasError: false };

  static getDerivedStateFromError(error: Error): State {
    return { hasError: true, error };
  }

  componentDidCatch(error: Error, info: React.ErrorInfo) {
    console.error('[RouteErrorBoundary]', error, info);
  }

  componentDidUpdate(prevProps: Props & { navigate: ReturnType<typeof useNavigate> }) {
    // Reset bei Route-Param-Änderung (z.B. :id wechselt)
    if (prevProps.resetKey !== this.props.resetKey && this.state.hasError) {
      this.setState({ hasError: false, error: undefined });
    }
  }

  render() {
    if (this.state.hasError) {
      return (
        <Box sx={{ p: 3 }}>
          <Stack spacing={2}>
            <Stack direction="row" spacing={1} alignItems="center">
              <WarningIcon color="warning" />
              <Typography variant="h6">Fehler beim Laden</Typography>
            </Stack>
            <Alert severity="warning">
              {this.state.error?.message || 'Unbekannter Fehler'}
            </Alert>
            <Button
              variant="outlined"
              onClick={() => {
                this.setState({ hasError: false, error: undefined });
                this.props.navigate(this.props.fallbackPath || '/');
              }}
            >
              Zurück zur Übersicht
            </Button>
          </Stack>
        </Box>
      );
    }
    return this.props.children;
  }
}

// HOC mit Hooks
export function RouteErrorBoundary(props: Props) {
  const navigate = useNavigate();
  const params = useParams();

  // resetKey aus Route-Params generieren (:id-Änderung triggert Reset)
  const resetKey = Object.values(params).join('-');

  return <RouteErrorBoundaryClass {...props} navigate={navigate} resetKey={resetKey} />;
}
