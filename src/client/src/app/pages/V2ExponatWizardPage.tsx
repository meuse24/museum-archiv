import { catalogSelection } from './catalogSelection';
import { invalidateExhibitQueries } from '../api/exhibitCache';
import {
  Alert,
  Box,
  Button,
  Checkbox,
  CircularProgress,
  Divider,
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
import { Link, useParams } from 'react-router-dom';

import { getExponatFormular } from '../api/exponate';
import type { ExponatFormular } from '../api/types';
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
import { MultiSelectField } from '../components/MultiSelectField';
import { effectiveDetailType, flattenEpochs } from './v2WizardUtils';
import { V2DetailFields } from './V2DetailFields';
import {
  buildV2DetailPayload,
  canContinueV2Detail,
  initialV2DetailState,
  MEHRFACHAUSWAHL_HINWEIS,
  v2DetailStateFromRecord,
} from './v2DetailForm';
import { buildBezeichnungsvorschlag } from './bezeichnungsvorschlag';
import { useBezeichnungsQuellen } from './useBezeichnungsQuellen';
import { CATALOG_STALE_TIME } from '../api/catalogs';

const steps = ['Zuordnung', 'Detaildaten', 'Grunddaten'];

type GroundState = {
  bezeichnung: string;
  epocheIds: number[];
  standortId: string;
  raumId: string;
  ablageId: string;
  ablageFach: string;
  herkunftsartId: string;
  herkunftName: string;
  herkunftJahr: string;
  herkunftAkte: string;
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

/**
 * Ausgangszustand einer Neuerfassung: leer.
 *
 * Frueher uebernahm eine Sitzungs-Vorbelegung Standort, Herkunft und Epochen
 * aus der zuletzt gespeicherten Erfassung. Das griff auch dann, wenn jemand
 * schlicht "Neues Exponat" waehlte - und weil die Epoche ein Pflichtfeld ist,
 * sah sie vorbelegt wie "schon erledigt" aus. Ein Foto von 1975 haette so
 * stillschweigend die Epochen des Vorgaengers getragen.
 *
 * Uebernommen wird jetzt ausschliesslich bei der Serienerfassung, und dort
 * liefert der Server die Werte mit dem Duplikat - sichtbar angekuendigt.
 */
const leererGrundzustand: GroundState = {
  bezeichnung: '',
  epocheIds: [],
  standortId: '',
  raumId: '',
  ablageId: '',
  ablageFach: '',
  herkunftsartId: '',
  herkunftName: '',
  herkunftJahr: '',
  herkunftAkte: '',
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
    staleTime: CATALOG_STALE_TIME,
    enabled,
  });
}

function text(value: string | null | undefined): string {
  return value ?? '';
}

function optionalId(value: number | null | undefined): string {
  return value === null || value === undefined ? '' : String(value);
}

function groundFromRecord(loaded: ExponatFormular): GroundState {
  return {
    bezeichnung: text(loaded.bezeichnung),
    epocheIds: loaded.epoche_ids,
    standortId: optionalId(loaded.standort_id),
    raumId: optionalId(loaded.raum_id),
    ablageId: optionalId(loaded.ablage_id),
    ablageFach: text(loaded.ablage_fach),
    herkunftsartId: optionalId(loaded.herkunftsart_id),
    herkunftName: text(loaded.herkunft_name),
    herkunftJahr: optionalId(loaded.herkunft_jahr),
    herkunftAkte: text(loaded.herkunft_akte),
    zustandId: optionalId(loaded.zustand_id),
    zustandsanmerkungIds: loaded.zustandsanmerkung_ids,
    verfuegbarkeitId: optionalId(loaded.verfuegbarkeit_id),
    istVersichert: [true, 1, '1'].includes(loaded.ist_versichert as never),
    modell: text(loaded.modell),
    besonderheit: text(loaded.besonderheit),
    anmerkung: text(loaded.anmerkung),
    // Eine bestehende Bewertung wird nicht vorbelegt: Speichern wuerde sie
    // sonst bei jedem Durchgang erneut in die Historie schreiben.
    wertBetrag: '',
    wertJahr: String(new Date().getFullYear()),
    schaetzerId: '',
    wertAnmerkung: '',
  };
}

/**
 * Dieselbe Maske trägt Erfassung und Bearbeitung: mit :id in der Route wird ein
 * vorhandenes Exponat geladen, ohne :id ein neuer Entwurf angelegt. Die Daten
 * werden vor dem Formular geladen, damit dessen Zustand direkt aus ihnen
 * initialisiert werden kann und nicht nachträglich überschrieben werden muss.
 */
export function V2ExponatWizardPage() {
  const routeId = Number(useParams().id);
  const editId = Number.isInteger(routeId) && routeId > 0 ? routeId : null;
  const existing = useQuery({
    queryKey: ['exponat', 'formular', editId],
    queryFn: () => getExponatFormular(editId as number),
    enabled: editId !== null,
  });

  if (editId === null) {
    return <WizardForm existing={null} />;
  }
  if (existing.isLoading) {
    return <CircularProgress />;
  }
  if (existing.isError || existing.data === undefined) {
    return <Alert severity="error">Das Exponat konnte nicht geladen werden.</Alert>;
  }
  return <WizardForm key={existing.data.id} existing={existing.data} />;
}

function WizardForm({ existing }: { existing: ExponatFormular | null }) {
  const { user } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();
  const editId = existing?.id ?? null;
  const [step, setStep] = useState(existing === null ? 0 : 1);
  const [zuordnungId, setZuordnungId] = useState(existing === null ? '' : String(existing.zuordnung_id));
  const [detailtypId, setDetailtypId] = useState(existing === null ? '' : String(existing.detailtyp_id));
  const [draft, setDraft] = useState<V2Exhibit | null>(existing === null ? null : {
    id: existing.id,
    objektnummer: existing.objektnummer,
    detailtyp_id: existing.detailtyp_id,
    detailtyp_code: existing.detailtyp_code,
    version: existing.version,
    erfassungs_status: existing.erfassungs_status,
  });
  const [detail, setDetail] = useState(existing === null ? initialV2DetailState : v2DetailStateFromRecord(existing.detail, {
    verwendungsgruppeIds: existing.verwendungsgruppe_ids,
    dienstgradIds: existing.dienstgrad_ids,
    ausruestungsartIds: existing.ausruestungsart_ids,
    darstellungIds: existing.darstellung_ids,
  }));
  const [ground, setGround] = useState<GroundState>(() => (existing === null ? leererGrundzustand : groundFromRecord(existing)));
  const [finished, setFinished] = useState<V2Exhibit | null>(null);
  const [submitError, setSubmitError] = useState<string | null>(null);
  // Nur die Serienerfassung uebernimmt Werte vom Vorgaenger - und sagt es.
  const [ausSerie, setAusSerie] = useState(false);
  const isAdmin = user?.role === 'admin';

  /**
   * Fehler doppelt melden: als Meldung im Formular, die beim Ausfuellen
   * stehen bleibt, UND als Overlay oben rechts. Der Speichern-Knopf steht am
   * Seitenende - die Meldung allein am Seitenanfang bliebe beim Absenden
   * ausserhalb des sichtbaren Bereichs.
   */
  const meldeFehler = (fehler: unknown) => {
    const text = errorText(fehler);
    setSubmitError(text);
    toast.error(text, 12000);
  };

  const zuordnungen = useWizardCatalog('zuordnungen');
  const detailtypen = useQuery({
    queryKey: ['wizard-catalog', 'detailtypen', zuordnungId],
    queryFn: () => listWizardChildren('zuordnungen', Number(zuordnungId), 'detailtypen'),
    staleTime: CATALOG_STALE_TIME,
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
    staleTime: CATALOG_STALE_TIME,
    enabled: step === 2 && Boolean(ground.standortId),
  });
  const ablagen = useQuery({
    queryKey: ['wizard-catalog', 'ablagen', ground.raumId],
    queryFn: () => listWizardChildren('raeume', Number(ground.raumId), 'ablagen'),
    staleTime: CATALOG_STALE_TIME,
    enabled: step === 2 && Boolean(ground.raumId),
  });

  const epochOptions = useMemo(() => flattenEpochs(epochen.data ?? []), [epochen.data]);
  // Vorschlag fuer die Bezeichnung aus den Fachfeldern. Bewusst nur auf
  // Knopfdruck: ein Feld, das sich von allein aendert, erzeugt Misstrauen.
  const gewaehlteEpochen = useMemo(
    () => ground.epocheIds
      .map((id) => epochOptions.find((option) => option.id === id)?.label)
      .filter((label): label is string => typeof label === 'string'),
    [ground.epocheIds, epochOptions],
  );
  const bezeichnungsQuellen = useBezeichnungsQuellen(effectiveType ?? null, detail, {
    modell: ground.modell,
    anmerkung: ground.anmerkung,
    epochen: gewaehlteEpochen,
  });
  const bezeichnungsVorschlag = effectiveType
    ? buildBezeichnungsvorschlag(effectiveType.code, bezeichnungsQuellen)
    : '';
  const createMutation = useMutation({
    mutationFn: (id: number) => createV2ExhibitDraft(id),
    onSuccess: (created) => {
      void invalidateExhibitQueries(queryClient);
      setDraft(created);
      setStep(1);
      toast.success(`Entwurf ${created.objektnummer} angelegt`);
    },
    onError: meldeFehler,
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
        herkunft_name: ground.herkunftName.trim() || null,
        herkunft_jahr: ground.herkunftJahr.trim() === '' ? null : Number(ground.herkunftJahr),
        herkunft_akte: ground.herkunftAkte.trim() || null,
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
      void invalidateExhibitQueries(queryClient);
      setDraft(saved);
      setFinished(saved);
      setSubmitError(null);
      toast.success(saved.erfassungs_status === 'abgeschlossen' ? 'Exponat abgeschlossen' : 'Entwurf gespeichert');
    },
    onError: meldeFehler,
  });
  const seriesMutation = useMutation({
    mutationFn: (sourceId: number) => duplicateV2Exhibit(sourceId),
    onSuccess: (copy) => {
      void invalidateExhibitQueries(queryClient);
      setDraft(copy);
      setFinished(null);
      setSubmitError(null);
      setAusSerie(true);
      setDetail({
        ...initialV2DetailState,
        verwendungsgruppeIds: [],
        dienstgradIds: [],
        ausruestungsartIds: [],
        darstellungIds: [],
      });
      setGround({
        ...leererGrundzustand,
        epocheIds: copy.epoche_ids ?? [],
        standortId: copy.standort_id === null || copy.standort_id === undefined ? '' : String(copy.standort_id),
        raumId: copy.raum_id === null || copy.raum_id === undefined ? '' : String(copy.raum_id),
        ablageId: copy.ablage_id === null || copy.ablage_id === undefined ? '' : String(copy.ablage_id),
        ablageFach: copy.ablage_fach ?? '',
        herkunftsartId: copy.herkunftsart_id === null || copy.herkunftsart_id === undefined ? '' : String(copy.herkunftsart_id),
        herkunftName: copy.herkunft_name ?? '',
        herkunftJahr: copy.herkunft_jahr === null || copy.herkunft_jahr === undefined ? '' : String(copy.herkunft_jahr),
        herkunftAkte: copy.herkunft_akte ?? '',
      });
      setStep(1);
      toast.success(`Serienentwurf ${copy.objektnummer} angelegt`);
    },
    onError: meldeFehler,
  });

  if (finished) {
    return (
      <Stack spacing={2}>
        <Alert severity="success">
          {finished.objektnummer} wurde als {finished.erfassungs_status === 'abgeschlossen' ? 'abgeschlossen' : 'Entwurf'} gespeichert.
        </Alert>
        {submitError && <Alert severity="error">{submitError}</Alert>}
        {editId === null && (
          <Button
            variant="contained"
            disabled={seriesMutation.isPending}
            onClick={() => seriesMutation.mutate(finished.id)}
          >
            {seriesMutation.isPending ? <CircularProgress size={20} /> : 'Weiteres gleichartiges Exponat erfassen'}
          </Button>
        )}
        <Button component={Link} to={`/exponate/${finished.id}`} variant={editId === null ? 'outlined' : 'contained'}>
          Zur Detailansicht
        </Button>
        <Button component={Link} to={`/exponate/${finished.id}/beilagen`} variant="outlined">Beilagen verwalten</Button>
        <Button component={Link} to={`/exponate/${finished.id}/werte`} variant="outlined">Bewertungen verwalten</Button>
        <Button component={Link} to="/exponate">Zur Exponatliste</Button>
      </Stack>
    );
  }

  const loading = createMutation.isPending || saveMutation.isPending;
  return (
    <Stack spacing={3}>
      <Box>
        <Typography variant="h5">{editId === null ? 'Exponat erfassen' : 'Exponat bearbeiten'}</Typography>
        <Typography variant="body2" color="text.secondary">
          {editId === null
            ? 'Dreistufige Erfassung für das Datenmodell v2.'
            : `${draft?.objektnummer ?? ''} — Detaildaten und Grunddaten ändern. Der Detailtyp bleibt unverändert.`}
        </Typography>
      </Box>
      <Stepper activeStep={step} alternativeLabel>
        {steps.map((label) => <Step key={label}><StepLabel>{label}</StepLabel></Step>)}
      </Stepper>
      {submitError && <Alert severity="error">{submitError}</Alert>}

      {step === 0 && (
        <Stack spacing={2}>
          <TextField select label="Zuordnung" {...catalogSelection(zuordnungId, zuordnungen.data)} onChange={(event) => {
            setZuordnungId(event.target.value);
            setDetailtypId('');
          }} required>
            {(zuordnungen.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          {(detailtypen.data?.length ?? 0) > 1 && (
            <TextField select label="Detailtyp" {...catalogSelection(detailtypId, detailtypen.data)} onChange={(event) => setDetailtypId(event.target.value)} required>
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

      {/* Kein wirksamer Detailtyp trotz geladener Liste: Beim Bearbeiten kann
          der gespeicherte Typ stillgelegt worden sein. Lieber sagen, was los
          ist, als eine leere Maske zeigen. */}
      {step === 1 && !effectiveType && detailtypen.isSuccess && (
        <Alert severity="warning">
          Der Detailtyp dieses Exponats ist nicht mehr aktiv. Die Detaildaten lassen sich deshalb nicht
          bearbeiten. Ein Administrator kann ihn in der Katalogverwaltung wieder aktivieren.
        </Alert>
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
          {ausSerie && (
            <Alert
              severity="info"
              action={(
                <Button
                  color="inherit"
                  size="small"
                  onClick={() => {
                    setGround((current) => ({
                      ...current,
                      epocheIds: [],
                      standortId: '',
                      raumId: '',
                      ablageId: '',
                      ablageFach: '',
                      herkunftsartId: '',
                      herkunftName: '',
                      herkunftJahr: '',
                      herkunftAkte: '',
                    }));
                    setAusSerie(false);
                  }}
                >
                  Verwerfen
                </Button>
              )}
            >
              Aus dem vorigen Exponat übernommen: Standort, Herkunft und Epochen. Bitte prüfen.
            </Alert>
          )}
          {effectiveType?.code === 'dt_fahrzeug' && <Alert severity="info">Für den Abschluss ist ein Modell oder eine interne Anmerkung erforderlich.</Alert>}
          {(effectiveType?.code === 'dt_papier_sonstiges' || effectiveType?.code === 'dt_sonstiges') && <Alert severity="info">Für den Abschluss ist eine interne Anmerkung als Beschreibung erforderlich.</Alert>}
          <MultiSelectField label="Epochen" value={ground.epocheIds} onChange={(selected) => setGround({ ...ground, epocheIds: ids(selected) })} helperText={MEHRFACHAUSWAHL_HINWEIS} required>
            {epochOptions.map((item) => <MenuItem key={item.id} value={item.id}>{item.label}</MenuItem>)}
          </MultiSelectField>
          <TextField select label="Standort" {...catalogSelection(ground.standortId, standorte.data)} onChange={(event) => setGround({ ...ground, standortId: event.target.value, raumId: '', ablageId: '' })} required>
            {(standorte.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField select label="Raum" {...catalogSelection(ground.raumId, raeume.data, !ground.standortId)} onChange={(event) => setGround({ ...ground, raumId: event.target.value, ablageId: '' })}>
            {(raeume.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField select label="Ablage" {...catalogSelection(ground.ablageId, ablagen.data, !ground.raumId)} onChange={(event) => setGround({ ...ground, ablageId: event.target.value })}>
            {(ablagen.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField label="Fach/Schublade" value={ground.ablageFach} onChange={(event) => setGround({ ...ground, ablageFach: event.target.value })} />
          <TextField select label="Herkunft" {...catalogSelection(ground.herkunftsartId, herkunftsarten.data)} onChange={(event) => setGround({ ...ground, herkunftsartId: event.target.value })} required>
            {(herkunftsarten.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
            <TextField label="Vorbesitzer/Geber" value={ground.herkunftName} onChange={(event) => setGround({ ...ground, herkunftName: event.target.value })} fullWidth />
            <TextField label="Herkunftsjahr" type="number" value={ground.herkunftJahr} onChange={(event) => setGround({ ...ground, herkunftJahr: event.target.value })} inputProps={{ min: 1800, max: 2200 }} />
          </Stack>
          <TextField label="Herkunftsakte" value={ground.herkunftAkte} onChange={(event) => setGround({ ...ground, herkunftAkte: event.target.value })} />
          <TextField select label="Zustand" {...catalogSelection(ground.zustandId, zustaende.data)} onChange={(event) => setGround({ ...ground, zustandId: event.target.value })} required>
            {(zustaende.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <MultiSelectField label="Zustandsanmerkungen" value={ground.zustandsanmerkungIds} onChange={(selected) => setGround({ ...ground, zustandsanmerkungIds: ids(selected) })} helperText={MEHRFACHAUSWAHL_HINWEIS}>
            {(zustandsanmerkungen.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </MultiSelectField>
          <TextField select label="Verfügbarkeit" {...catalogSelection(ground.verfuegbarkeitId, verfuegbarkeiten.data)} onChange={(event) => setGround({ ...ground, verfuegbarkeitId: event.target.value })}>
            {(verfuegbarkeiten.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <FormControlLabel control={<Checkbox checked={ground.istVersichert} onChange={(event) => setGround({ ...ground, istVersichert: event.target.checked })} />} label="Versichert" />
          <TextField label="Modell" value={ground.modell} required={effectiveType?.code === 'dt_fahrzeug' && ground.anmerkung.trim() === ''} onChange={(event) => setGround({ ...ground, modell: event.target.value })} />
          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
            <TextField label="Wert in EUR" type="number" value={ground.wertBetrag} onChange={(event) => setGround({ ...ground, wertBetrag: event.target.value })} inputProps={{ min: 0, step: '0.01' }} />
            <TextField label="Bewertungsjahr" type="number" value={ground.wertJahr} onChange={(event) => setGround({ ...ground, wertJahr: event.target.value })} inputProps={{ min: 1900, max: 2200 }} />
          </Stack>
          <TextField select label="Schätzer" {...catalogSelection(ground.schaetzerId, schaetzer.data)} onChange={(event) => setGround({ ...ground, schaetzerId: event.target.value })}>
            <MenuItem value="">Nicht angegeben</MenuItem>
            {(schaetzer.data ?? []).map((item) => <MenuItem key={item.id} value={item.id}>{item.bezeichnung}</MenuItem>)}
          </TextField>
          <TextField label="Anmerkung zur Bewertung" value={ground.wertAnmerkung} onChange={(event) => setGround({ ...ground, wertAnmerkung: event.target.value })} />
          <TextField
            label="Beschreibung (Text Besucherseite)"
            multiline
            minRows={2}
            value={ground.besonderheit}
            onChange={(event) => setGround({ ...ground, besonderheit: event.target.value })}
            helperText="Wird auf der öffentlichen Besucherseite angezeigt und vorgelesen."
          />
          <TextField
            label="Interne Anmerkung (nicht öffentlich)"
            multiline
            minRows={2}
            required={effectiveType?.code === 'dt_papier_sonstiges' || effectiveType?.code === 'dt_sonstiges' || (effectiveType?.code === 'dt_fahrzeug' && ground.modell.trim() === '')}
            value={ground.anmerkung}
            onChange={(event) => setGround({ ...ground, anmerkung: event.target.value })}
            helperText="Nur für das Museum. Erscheint nicht auf der Besucherseite, aber im Druckblatt und im CSV-Export."
          />
          <Divider textAlign="left">Name des Objekts</Divider>
          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1} alignItems={{ sm: 'flex-start' }}>
            <TextField
              label="Bezeichnung"
              value={ground.bezeichnung}
              onChange={(event) => setGround({ ...ground, bezeichnung: event.target.value })}
              required
              fullWidth
              helperText={
                bezeichnungsVorschlag === ''
                  ? 'Name des Objekts in Listen, Druck und Besucheransicht.'
                  : `Vorschlag aus den Fachdaten: ${bezeichnungsVorschlag}`
              }
            />
            <Button
              variant="outlined"
              disabled={bezeichnungsVorschlag === '' || bezeichnungsVorschlag === ground.bezeichnung}
              onClick={() => setGround({ ...ground, bezeichnung: bezeichnungsVorschlag })}
              sx={{ whiteSpace: 'nowrap', mt: { sm: 1 } }}
            >
              {ground.bezeichnung.trim() === '' ? 'Vorschlag übernehmen' : 'Vorschlag ersetzen'}
            </Button>
          </Stack>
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
