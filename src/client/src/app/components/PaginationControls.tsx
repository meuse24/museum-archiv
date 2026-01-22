import { IconButton, Stack, Tooltip, Typography } from '@mui/material';
import FastForwardIcon from '@mui/icons-material/FastForward';
import FastRewindIcon from '@mui/icons-material/FastRewind';

type Props = {
  currentPage: number;
  totalPages: number;
  totalItems?: number;
  onChange: (page: number) => void;
};

export function PaginationControls({ currentPage, totalPages, totalItems, onChange }: Props) {
  const prevDisabled = currentPage <= 1;
  const nextDisabled = totalPages > 0 ? currentPage >= totalPages : false;

  const totalLabel = totalPages > 0 ? totalPages : '?';
  const countLabel = typeof totalItems === 'number' ? `${totalItems} Exp.` : '';

  return (
    <Stack direction="row" spacing={1} alignItems="center">
      <Tooltip title="Vorherige Seite">
        <span>
          <IconButton size="small" onClick={() => onChange(currentPage - 1)} disabled={prevDisabled} aria-label="Vorherige Seite">
            <FastRewindIcon fontSize="small" />
          </IconButton>
        </span>
      </Tooltip>
      <Typography
        variant="caption"
        color="text.secondary"
        sx={{ textAlign: 'center', minWidth: 110, whiteSpace: 'pre-line' }}
      >
        {`Seite ${currentPage} von ${totalLabel}\n${countLabel}`}
      </Typography>
      <Tooltip title="Nächste Seite">
        <span>
          <IconButton size="small" onClick={() => onChange(currentPage + 1)} disabled={nextDisabled} aria-label="Nächste Seite">
            <FastForwardIcon fontSize="small" />
          </IconButton>
        </span>
      </Tooltip>
    </Stack>
  );
}
