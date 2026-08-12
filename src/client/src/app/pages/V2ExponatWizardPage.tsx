import {
  Alert,
  Box,
  Button,
  Checkbox,
  CircularProgress,
  FormControlLabel,
  Link as MuiLink,
  MenuItem,
  Stack,
  Step,
  StepLabel,
  Stepper,
  TextField,
  Typography,
} from '@mui/material';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';

import {
  createV2ExhibitDraft,
  duplicateV2Exhibit,
  listWizardCatalog,
  listWizardChildren,
  updateV2Exhibit,
  type V2Exhibit,
} from '../api/wizard';
import { useAuth } from '../auth/AuthContext';
import { useToast } from '../hooks/useToast';
import { ApiError } from '../../lib/api';
import { effectiveDetailType, flattenEpochs, readWizardDefaults } from './v2WizardUtils';
import { V2DetailFields } from './V2DetailFields';
import { buildV2DetailPayload, canContinueV2Detail, initialV2DetailState } from './v2DetailForm';

const steps = ['Zuordnung', 'Detaildaten', 'Grunddaten'];
const defaults = readWizardDefaults(sessionStorage);

type GroundState = {
  bezeichnung: string;
  epocheIds: number[];
  standortId: string;
  raumId: string;
  ablageId: string;
  ablageFach: string;
  herkunftsartId: string;
  zustandId: string;
  zustandsanmerkungIds: number[];
  verfuegbarkeitId: string;
  istVersichert: boolean;
  modell: string;
  besonderheit: string;
  anmerkung: string;
  wertBetrag: string;
  wertJahr: string;
  schaetzerId: string;
  wertAnmerkung: string;
};

const initialGround: GroundState = {
  bezeichnung: '',
  epocheIds: defaults.epocheIds,
  standortId: defaults.standortId,
  raumId: '',
  ablageId: '',
  ablageFach: '',
  herkunftsartId: defaults.herkunftsartId,
  zustandId: '',
  zustandsanmerkungIds: [],
  verfuegbarkeitId: '',
  istVersichert: false,
  modell: '',
  besonderheit: '',
  anmerkung: '',
  wertBetrag: '',
  wertJahr: String(new Date().getFullYear()),
  schaetzerId: '',
  wertAnmerkung: '',
};

function ids(value: unknown): number[] {
  return (Array.isArray(value) ? value : [value]).map(Number).filter(Number.isInteger);
}

function nullableId(value: string): number | null {
  return value === '' ? null : Number(value);
}

function errorText(error: unknown): string {
  if (error instanceof ApiError && error.payload && typeof error.payload === 'object') {
    const payload = error.payload as { error?: string; fields?: string[] | Record<string, string> };
    if (Array.isArray(payload.fields)) return `Fehlende Angaben: ${payload.fields.join(', ')}`;
    return payload.error ?? error.message;
  }
  return error instanceof Error ? error.message : 'Unbekannter Fehler';
}

function CatalogHelp({ isAdmin }: { isAdmin: boolean }) {
  if (!isAdmin) return null;
  return (
    <Typography variant="caption" color="text.secondary">
      Wert fehlt? <MuiLink component={Link} to="/kataloge">In der Katalogverwaltung anlegen</MuiLink>
    </Typography>
  );
}

function useWizardCatalog(resource: string, enabled = true) {
  return useQuery({
    queryKey: ['wizard-catalog', resource],
    queryFn: () => listWizardCatalog(resource),
    staleTime: Infinity,
    enabled,
  });
}

export function V2ExponatWizardPage() {
  const { user } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();
  const [step, setStep] = useState(0);
  const [zuordnungId, setZuordnungId] = useState('');
  const [detailtypId, setDetailtypId] = useState('');
  const [draft, setDraft] = useState<V2Exhibit | null>(null);
  const [detail, setDetail] = useState(initialV2DetailState);
  const [ground, setGround] = useState<GroundState>(initialGround);
  const [finished, setFinished] = useState<V2Exhibit | null>(null);
  const [submitError, setSubmitError] = useState<string | null>(null);
  const isAdmin = user?.role === 'admin';

  const zuordnungen = useWizardCatalog('zuordnungen');
  const detailtypen = useQuery({
    queryKey: ['wizard-catalog', 'detailtypen', zuordnungId],
    queryFn: () => listWizardChildren('zuordnungen', Number(zuordnungId), 'detailtypen'),
    staleTime: Infinity,
    enabled: Boolean(zuordnungId),
  });
  const effectiveType = effectiveDetailType(detailtypen.data ?? [], detailtypId);
  const epochen = useWizardCatalog('epochen', step === 2);
  const standorte = useWizardCatalog('standorte', step === 2);
  const herkunftsarten = useWizardCatalog('herkunftsarten', step === 2);
  const zustaende = useWizardCatalog('zustaende', step === 2);
  const zustandsanmerkungen = useWizardCatalog('zustandsanmerkungen', step === 2);
  const verfuegbarkeiten = useWizardCatalog('verfuegbarkeiten', step === 2);
  const schaetzer = useWizardCatalog('schaetzer', step === 2);
  const raeume = useQuery({
    queryKey: ['wizard-catalog', 'raeume', ground.standortId],
    queryFn: () => listWizardChildren('standorte', Number(ground.standortId), 'raeume'),
    staleTime: Infinity,
    enabled: step === 2 && Boolean(ground.standortId),
  });
  const ablagen = useQuery({
    queryKey: ['wizard-catalog', 'ablagen', ground.raumId],
    queryFn: () => listWizardChildren('raeume', Number(ground.raumId), 'ablagen'),
    staleTime: Infinity,
    enabled: step === 2 && Boolean(ground.raumId),
  });

  const epochOptions = useMemo(() => flattenEpochs(epochen.data ?? []), [epochen.data]);
  const createMutation = useMutation({
    mutationFn: (id: number) => createV2ExhibitDraft(id),
    onSuccess: (created) => {
      setDraft(created);
      setStep(1);
      toast.success(`Entwurf ${created.objektnummer} angelegt`);
    },
    onError: (error) => setSubmitError(errorText(error)),
  });
  const saveMutation = useMutation({
    mutationFn: ({ complete }: { complete: boolean }) => {
      if (!draft || !effectiveType) throw new Error('Entwurf fehlt');
      return updateV2Exhibit(draft.id, {
        version: draft.version,
        bezeichnung: ground.bezeichnung.trim() || null,
        epoche_ids: ground.epocheIds,
        standort_id: nullableId(ground.standortId),
        raum_id: nullableId(ground.raumId),
        ablage_id: nullableId(ground.ablageId),
        ablage_fach: ground.ablageFach.trim() || null,
        herkunftsart_id: nullableId(ground.herkunftsartId),
        zustand_id: nullableId(ground.zustandId),
        zustandsanmerkung_ids: ground.zustandsanmerkungIds,
        verfuegbarkeit_id: nullableId(ground.verfuegbarkeitId),
        ist_versichert: ground.istVersichert,
        modell: ground.modell.trim() || null,
        besonderheit: ground.besonderheit.trim() || null,
        anmerkung: ground.anmerkung.trim() || null,
        ...(ground.wertBetrag !== '' ? {
          wert: {
            betrag_eur: Number(ground.wertBetrag),
            bewertungsjahr: Number(ground.wertJahr),
            schaetzer_id: nullableId(ground.schaetzerId),
            anmerkung: ground.wertAnmerkung.trim() || null,
          },
        } : {}),
        erfassungs_status: complete ? 'abgeschlossen' : 'entwurf',
        ...buildV2DetailPayload(effectiveType.code, detail),
      });
    },
    onSuccess: (saved) => {
      sessionStorage.setItem('v2_wizard_defaults', JSON.stringify({
        standortId: ground.standortId,
        herkunftsartId: ground.herkunftsartId,
        epocheIds: ground.epocheIds,
      }));
      queryClient.invalidateQueries({ queryKey: ['exponate'] });
      setDraft(saved);
      setFinished(saved);
      setSubmitError(null);
      toast.success(saved.erfassungs_status === 'abgeschlossen' ? 'Exponat abgeschlossen' : 'Entwurf gespeichert');
    },
    onError: (error) => setSubmitError(errorText(error)),
  });
  const seriesMutation = useMutation({
    mutationFn: (sourceId: number) => duplicateV2Exhibit(sourceId),
    onSuccess: (copy) => {
      setDraft(copy);
      setFinished(null);
      setSubmitError(null);
      setDetail({
        ...initialV2DetailState,
        verwendungsgruppeIds: [],
        dienstgradIds: [],
        ausruestungsartIds: [],
        darstellungIds: [],
      });
      setGround({
        ...initialGround,
        epocheIds: copy.epoche_ids ?? [],
        standortId: copy.standort_id === null || copy.standort_id === undefined ? '' : String(copy.standort_id),
        raumId: copy.raum_id === null || copy.raum_id === undefined ? '' : String(copy.raum_id),
        ablageId: copy.ablage_id === null || copy.ablage_id === undefined ? '' : String(copy.ablage_id),
        ablageFach: copy.ablage_fach ?? '',
        herkunftsartId: copy.herkunftsart_id === null || copy.herkunftsart_id === undefined ? '' : String(copy.herkunftsart_id),
      });
      setStep(1);
      toast.success(`Serienentwurf ${copy.objektnummer} angelegt`);
    },
    onError: (error) => setSubmitError(errorText(error)),
  });

  if (finished) {
    return (
      <Stack spacing={2}>
        <Alert severity="success">
          {finished.objektnummer} wurde als {finished.erfassungs_status === 'abgeschlossen' ? 'abgeschlossen' : 'Entwurf'} gespeichert.
        </Alert>
        {submitError && <Alert severity="error">{submitError}</Alert>}
        <Button
          variant="contained"
          disabled={seriesMutation.isPending}
          onClick={() => seriesMutation.mutate(finished.id)}
        >
          {seriesMutation.isPending ? <CircularProgress size={20} /> : 'Weiteres gleichartiges Exponat erfassen'}
        </Button>
        <Button component={Link} to={`/exponate/${finished.id}/beilagen`} variant="outlined">Beilagen verwalten</Button>
        <Button component={Link} to="/">Zur Startseite</Button>
      </Stack>
    );
  }

  const loading = createMutation.isPending || saveMutation.isPending;
  return (
    <Stack spacing={3}>
      <Box>
        <Typography variant="h5">Exponat erfassen</Typography>
        <Typography variant="body2" color="text.secondary">Dreistufige Erfassung für das Datenmodell v2.</Typography>
      </Box>
      <Stepper activeStep={step} alternativeLabel>
        {steps.map((label) => <Step key={label}><StepLabel>{label}</StepLabel></Step>)}
      </Stepper>
      {submitError && <Alert severity="error">{submitError}</Alert>}

      {step === 0 && (
        <Stack spacing={2}>
          <TextField select label="Zuordnung" value={zuordnungId} onChange={(event) => {
            setZuordnungId(event.target.value);
            setDetailtypId('');
          }} required>
            {(zuordnungen.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          {(detailtypen.data?.length ?? 0) > 1 && (
            <TextField select label="Detailtyp" value={detailtypId} onChange={(event) => setDetailtypId(event.target.value)} required>
              {detailtypen.data?.map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
            </TextField>
          )}
          {detailtypen.data?.length === 1 && <Alert severity="info">Detailtyp automatisch: {detailtypen.data[0].bezeichnung}</Alert>}
          <CatalogHelp isAdmin={isAdmin} />
          <Button variant="contained" disabled={!effectiveType || loading} onClick={() => effectiveType && createMutation.mutate(effectiveType.id)}>
            {loading ? <CircularProgress size={20} /> : 'Entwurf anlegen und weiter'}
          </Button>
        </Stack>
      )}

      {step === 1 && effectiveType && (
        <Stack spacing={2}>
          <Alert severity="info">{draft?.objektnummer} · {effectiveType.bezeichnung}</Alert>
          <V2DetailFields detailType={effectiveType} value={detail} onChange={setDetail} />
          <CatalogHelp isAdmin={isAdmin} />
          <Stack direction="row" spacing={1}>
            <Button onClick={() => setStep(0)} disabled={Boolean(draft)}>Zurück</Button>
            <Button variant="contained" onClick={() => setStep(2)} disabled={!canContinueV2Detail(effectiveType.code, detail)}>
              Weiter
            </Button>
          </Stack>
        </Stack>
      )}

      {step === 2 && (
        <Stack spacing={2}>
          {effectiveType?.code === 'dt_fahrzeug' && <Alert severity="info">Für den Abschluss ist ein Modell oder eine interne Anmerkung erforderlich.</Alert>}
          {(effectiveType?.code === 'dt_papier_sonstiges' || effectiveType?.code === 'dt_sonstiges') && <Alert severity="info">Für den Abschluss ist eine interne Anmerkung als Beschreibung erforderlich.</Alert>}
          <TextField label="Bezeichnung" value={ground.bezeichnung} onChange={(event) => setGround({ ...ground, bezeichnung: event.target.value })} required />
          <TextField select label="Epochen" value={ground.epocheIds} onChange={(event) => setGround({ ...ground, epocheIds: ids(event.target.value) })} SelectProps={{ multiple: true }} required>
            {epochOptions.map((item) => <MenuItem key={item.id} value={item.id}>{item.label}</MenuItem>)}
          </TextField>
          <TextField select label="Standort" value={ground.standortId} onChange={(event) => setGround({ ...ground, standortId: event.target.value, raumId: '', ablageId: '' })} required>
            {(standorte.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField select label="Raum" value={ground.raumId} onChange={(event) => setGround({ ...ground, raumId: event.target.value, ablageId: '' })} disabled={!ground.standortId}>
            {(raeume.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField select label="Ablage" value={ground.ablageId} onChange={(event) => setGround({ ...ground, ablageId: event.target.value })} disabled={!ground.raumId}>
            {(ablagen.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField label="Fach/Schublade" value={ground.ablageFach} onChange={(event) => setGround({ ...ground, ablageFach: event.target.value })} />
          <TextField select label="Herkunft" value={ground.herkunftsartId} onChange={(event) => setGround({ ...ground, herkunftsartId: event.target.value })} required>
            {(herkunftsarten.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField select label="Zustand" value={ground.zustandId} onChange={(event) => setGround({ ...ground, zustandId: event.target.value })} required>
            {(zustaende.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField select label="Zustandsanmerkungen" value={ground.zustandsanmerkungIds} onChange={(event) => setGround({ ...ground, zustandsanmerkungIds: ids(event.target.value) })} SelectProps={{ multiple: true }}>
            {(zustandsanmerkungen.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField select label="Verfügbarkeit" value={ground.verfuegbarkeitId} onChange={(event) => setGround({ ...ground, verfuegbarkeitId: event.target.value })}>
            {(verfuegbarkeiten.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <FormControlLabel control={<Checkbox checked={ground.istVersichert} onChange={(event) => setGround({ ...ground, istVersichert: event.target.checked })} />} label="Versichert" />
          <TextField label="Modell" value={ground.modell} required={effectiveType?.code === 'dt_fahrzeug' && ground.anmerkung.trim() === ''} onChange={(event) => setGround({ ...ground, modell: event.target.value })} />
          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
            <TextField label="Wert in EUR" type="number" value={ground.wertBetrag} onChange={(event) => setGround({ ...ground, wertBetrag: event.target.value })} inputProps={{ min: 0, step: '0.01' }} />
            <TextField label="Bewertungsjahr" type="number" value={ground.wertJahr} onChange={(event) => setGround({ ...ground, wertJahr: event.target.value })} inputProps={{ min: 1900, max: 2200 }} />
          </Stack>
          <TextField select label="Schätzer" value={ground.schaetzerId} onChange={(event) => setGround({ ...ground, schaetzerId: event.target.value })}>
            <MenuItem value="">Nicht angegeben</MenuItem>
            {(schaetzer.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField label="Anmerkung zur Bewertung" value={ground.wertAnmerkung} onChange={(event) => setGround({ ...ground, wertAnmerkung: event.target.value })} />
          <TextField label="Besonderheit" multiline minRows={2} value={ground.besonderheit} onChange={(event) => setGround({ ...ground, besonderheit: event.target.value })} />
          <TextField
            label="Interne Anmerkung"
            multiline
            minRows={2}
            required={effectiveType?.code === 'dt_papier_sonstiges' || effectiveType?.code === 'dt_sonstiges' || (effectiveType?.code === 'dt_fahrzeug' && ground.modell.trim() === '')}
            value={ground.anmerkung}
            onChange={(event) => setGround({ ...ground, anmerkung: event.target.value })}
          />
          <CatalogHelp isAdmin={isAdmin} />
          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1}>
            <Button onClick={() => setStep(1)}>Zurück</Button>
            <Button variant="outlined" disabled={loading} onClick={() => saveMutation.mutate({ complete: false })}>Als Entwurf speichern</Button>
            <Button variant="contained" disabled={loading} onClick={() => saveMutation.mutate({ complete: true })}>Speichern & abschließen</Button>
          </Stack>
        </Stack>
      )}
    </Stack>
  );
}
