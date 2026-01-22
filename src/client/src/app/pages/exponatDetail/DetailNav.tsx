import { Alert, IconButton, Stack, Tooltip, Typography } from '@mui/material';
import ArrowUpwardIcon from '@mui/icons-material/ArrowUpward';
import FastForwardIcon from '@mui/icons-material/FastForward';
import FastRewindIcon from '@mui/icons-material/FastRewind';
import { Link } from 'react-router-dom';

type DetailNavProps = {
  active: boolean;
  backToResultsUrl: string | null;
  canNext: boolean;
  canPrev: boolean;
  disabled: boolean;
  navError: string | null;
  navPosition: number;
  navTotalItems: number;
  onNavigate: (direction: 'prev' | 'next') => void;
};

export function DetailNav({
  active,
  backToResultsUrl,
  canNext,
  canPrev,
  disabled,
  navError,
  navPosition,
  navTotalItems,
  onNavigate,
}: DetailNavProps) {
  return (
    <>
      {active && (
        <Stack direction="row" spacing={1} alignItems="center">
          {backToResultsUrl && (
            <Tooltip title="Zurück zum Suchergebnis">
              <span>
                <IconButton size="small" component={Link} to={backToResultsUrl} aria-label="Zurück zum Suchergebnis">
                  <ArrowUpwardIcon fontSize="small" />
                </IconButton>
              </span>
            </Tooltip>
          )}
          <Tooltip title="Vorheriger Treffer">
            <span>
              <IconButton size="small" onClick={() => onNavigate('prev')} disabled={!canPrev || disabled} aria-label="Vorheriger Treffer">
                <FastRewindIcon fontSize="small" />
              </IconButton>
            </span>
          </Tooltip>
          <Typography variant="caption" color="text.secondary">
            Treffer {navPosition} von {navTotalItems}
          </Typography>
          <Tooltip title={'N\u00e4chster Treffer'}>
            <span>
              <IconButton size="small" onClick={() => onNavigate('next')} disabled={!canNext || disabled} aria-label={'N\u00e4chster Treffer'}>
                <FastForwardIcon fontSize="small" />
              </IconButton>
            </span>
          </Tooltip>
        </Stack>
      )}
      {navError && <Alert severity="warning">{navError}</Alert>}
    </>
  );
}
