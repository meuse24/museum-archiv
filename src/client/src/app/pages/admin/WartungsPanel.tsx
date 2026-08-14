import { Alert, Box, Button, Chip, CircularProgress, Divider, Paper, Stack, Typography } from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';

import { ladeWartungsbericht } from '../../api/wartung';
import { checkLabel } from '../reportUtils';
import { befundText, bewerteWartung } from './wartungUtils';

/**
 * Zeigt denselben Befund wie der naechtliche Wartungslauf - aber nur als
 * Bericht. Geaendert oder geloescht wird hier nichts.
 */
export function WartungsPanel() {
  const { data, isLoading, isError, error, refetch, isFetching } = useQuery({
    queryKey: ['wartung'],
    queryFn: ladeWartungsbericht,
    staleTime: 60_000,
  });

  return (
    <Paper variant="outlined" sx={{ p: 2 }}>
      <Stack direction="row" alignItems="center" justifyContent="space-between" sx={{ mb: 1 }}>
        <Typography variant="h6">Wartung</Typography>
        <Button size="small" onClick={() => void refetch()} disabled={isFetching}>
          Neu pruefen
        </Button>
      </Stack>

      {isLoading && (
        <Stack direction="row" spacing={1} alignItems="center">
          <CircularProgress size={18} />
          <Typography variant="body2">Pruefe...</Typography>
        </Stack>
      )}

      {isError && (
        <Alert severity="error">
          {error instanceof Error ? error.message : 'Der Wartungsbericht konnte nicht geladen werden'}
        </Alert>
      )}

      {data && (
        <Stack spacing={1.5}>
          <Alert severity={bewerteWartung(data).severity}>{bewerteWartung(data).text}</Alert>

          <Box>
            <Typography variant="body2" color="text.secondary">
              Abgeschlossene Datensaetze mit Luecken
            </Typography>
            <Stack direction="row" spacing={1} alignItems="center">
              <Typography variant="body1">{data.unvollstaendig.datensaetze}</Typography>
              {data.unvollstaendig.datensaetze > 0 && (
                <Button size="small" component={Link} to="/berichte/pruefungen">
                  In den Prueflisten ansehen
                </Button>
              )}
            </Stack>
            <Typography variant="caption" color="text.secondary">
              Als abgeschlossen markiert, aber es fehlen Pflichtangaben. Entwuerfe sind hier nicht
              mitgezaehlt.
            </Typography>
          </Box>

          {data.konsistenz.befunde > 0 && (
            <>
              <Divider />
              <Box>
                <Typography variant="body2" color="text.secondary" sx={{ mb: 0.5 }}>
                  Widersprueche in den Daten
                </Typography>
                <Stack spacing={0.5}>
                  {data.konsistenz.items.map((item) => (
                    <Stack
                      key={`${item.exponat_id}-${item.pruefung}`}
                      direction="row"
                      spacing={1}
                      alignItems="baseline"
                      flexWrap="wrap"
                      useFlexGap
                    >
                      <Button
                        size="small"
                        component={Link}
                        to={`/exponate/${item.exponat_id}`}
                        sx={{ minWidth: 0, p: 0 }}
                      >
                        {item.objektnummer ?? `#${item.exponat_id}`}
                      </Button>
                      <Typography variant="body2">{checkLabel(item.pruefung)}</Typography>
                      <Typography variant="caption" color="text.secondary">
                        {item.befund}
                      </Typography>
                    </Stack>
                  ))}
                </Stack>
                {data.konsistenz.abgeschnitten && (
                  <Typography variant="caption" color="text.secondary">
                    Nur die ersten {data.konsistenz.items.length} von {data.konsistenz.befunde} sind
                    aufgelistet.
                  </Typography>
                )}
              </Box>
            </>
          )}

          {!data.beilagen.fehler && (data.beilagen.befunde ?? 0) > 0 && (
            <>
              <Divider />
              <Box>
                <Typography variant="body2" color="text.secondary" sx={{ mb: 0.5 }}>
                  Beilagen
                </Typography>
                <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
                  {Object.entries(data.beilagen.nach_typ ?? {}).map(([typ, anzahl]) => (
                    <Chip key={typ} size="small" label={`${befundText(typ)}: ${anzahl}`} />
                  ))}
                </Stack>
                <Typography variant="caption" color="text.secondary">
                  Bereinigt wird das vom Wartungsskript auf dem Server, nicht hier.
                </Typography>
              </Box>
            </>
          )}

          <Typography variant="caption" color="text.secondary">
            Stand: {new Date(data.geprueft_am).toLocaleString('de-AT')}
          </Typography>
        </Stack>
      )}
    </Paper>
  );
}
