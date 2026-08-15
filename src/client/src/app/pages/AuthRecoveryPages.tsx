import { Alert, Box, Button, LinearProgress, Link as MuiLink, Stack, TextField, Typography } from '@mui/material';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';

import { confirmEmailVerification, confirmInitialPassword, confirmPasswordReset, requestEmailVerification, requestPasswordReset } from '../api/auth';
import { ApiError } from '../../lib/api';
import { getPasswordStrength, passwordPolicyError } from './admin/userFormUtils';

function consumeFragmentData(): { token: string; username: string } {
  const params = new URLSearchParams(window.location.hash.replace(/^#/, ''));
  const data = {
    token: params.get('token') ?? '',
    username: params.get('username')?.trim() ?? '',
  };
  if (window.location.hash) window.history.replaceState(null, '', `${window.location.pathname}${window.location.search}`);
  return data;
}

function recoveryErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.status === 429) {
    return 'Zu viele Anfragen. Bitte warten Sie einige Minuten und versuchen Sie es erneut.';
  }
  if (error instanceof ApiError && error.status >= 500) {
    return 'Der Dienst ist vorübergehend nicht erreichbar. Bitte versuchen Sie es später erneut.';
  }
  return 'Die Anfrage konnte nicht gesendet werden. Bitte prüfen Sie die Verbindung und versuchen Sie es erneut.';
}

function isInvalidTokenError(error: unknown): boolean {
  if (!(error instanceof ApiError) || error.status !== 400 || !error.payload || typeof error.payload !== 'object') return false;
  return 'error' in error.payload && (error.payload as { error?: unknown }).error === 'token_invalid';
}

function NeutralRequestPage({ verification = false }: { verification?: boolean }) {
  const [value, setValue] = useState('');
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const submit = async (event: FormEvent) => {
    event.preventDefault(); setBusy(true); setErrorMessage('');
    try {
      if (verification) await requestEmailVerification(value); else await requestPasswordReset(value);
      setSent(true);
    } catch (error) {
      setErrorMessage(recoveryErrorMessage(error));
    } finally { setBusy(false); }
  };
  return <Stack spacing={2} component="form" onSubmit={submit} maxWidth={520}>
    <Typography variant="h5">{verification ? 'Bestätigungs-E-Mail erneut senden' : 'Passwort vergessen'}</Typography>
    {sent ? <Alert severity="success">Falls ein passendes Konto existiert, wurde eine E-Mail versendet.</Alert> : <>
      <Typography color="text.secondary">{verification ? 'E-Mail-Adresse oder Benutzername eingeben.' : 'Hinterlegte E-Mail-Adresse eingeben.'}</Typography>
      {errorMessage && <Alert severity="error">{errorMessage}</Alert>}
      <TextField required type={verification ? 'text' : 'email'} label={verification ? 'E-Mail oder Benutzername' : 'E-Mail-Adresse'} value={value} onChange={(event) => setValue(event.target.value)} autoComplete={verification ? 'username' : 'email'} />
      <Button type="submit" variant="contained" disabled={busy}>E-Mail anfordern</Button>
    </>}
    <MuiLink component={Link} to="/login">Zurück zur Anmeldung</MuiLink>
  </Stack>;
}

export function ForgotPasswordPage() { return <NeutralRequestPage />; }
export function ResendVerificationPage() { return <NeutralRequestPage verification />; }

function PasswordTokenPage({ initial = false }: { initial?: boolean }) {
  const [{ token, username }] = useState(consumeFragmentData);
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [status, setStatus] = useState<'form' | 'success' | 'error'>(token ? 'form' : 'error');
  const [busy, setBusy] = useState(false);
  const [submitError, setSubmitError] = useState('');
  const policy = passwordPolicyError(password, true);
  const strength = getPasswordStrength(password);
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (policy || password !== confirm) return;
    setBusy(true); setSubmitError('');
    try {
      if (initial) await confirmInitialPassword(token, password); else await confirmPasswordReset(token, password);
      setStatus('success');
    } catch (error) {
      if (isInvalidTokenError(error)) setStatus('error');
      else setSubmitError(recoveryErrorMessage(error));
    } finally { setBusy(false); }
  };
  if (status === 'success') return <Stack spacing={2}><Alert severity="success">Passwort wurde gespeichert. Sie können sich jetzt{username ? <> mit dem Benutzernamen <strong>{username}</strong></> : null} anmelden.</Alert><Button component={Link} to="/login" variant="contained">Zur Anmeldung</Button></Stack>;
  if (status === 'error') return <Stack spacing={2}><Alert severity="error">Der Link ist ungültig, abgelaufen oder wurde bereits verwendet.</Alert><Button component={Link} to={initial ? '/bestaetigung-anfordern' : '/passwort-vergessen'}>Neuen Link anfordern</Button></Stack>;
  return <Stack spacing={2} component="form" onSubmit={submit} maxWidth={520}>
    <Typography variant="h5">{initial ? 'Konto einrichten' : 'Neues Passwort setzen'}</Typography>
    {username && (
      <Alert severity="info">
        Ihr Benutzername lautet <strong>{username}</strong>. Mit diesem Benutzernamen und {initial ? 'dem hier festgelegten' : 'dem neu festgelegten'} Passwort
        können Sie sich anschließend anmelden. Bewahren Sie Ihre Zugangsdaten sicher auf und geben Sie sie nicht weiter.
      </Alert>
    )}
    {submitError && <Alert severity="error">{submitError}</Alert>}
    <TextField required type="password" label="Neues Passwort" value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="new-password" error={Boolean(policy)} helperText={policy} />
    <Box><LinearProgress variant="determinate" value={[0, 25, 50, 75, 100][strength.score] ?? 0} /><Typography variant="caption">Passwortstärke: {strength.label}</Typography></Box>
    <TextField required type="password" label="Passwort wiederholen" value={confirm} onChange={(event) => setConfirm(event.target.value)} autoComplete="new-password" error={confirm !== '' && password !== confirm} helperText={confirm !== '' && password !== confirm ? 'Passwörter stimmen nicht überein.' : ''} />
    <Button type="submit" variant="contained" disabled={busy || Boolean(policy) || password !== confirm}>Passwort speichern</Button>
  </Stack>;
}

export function InitialPasswordPage() { return <PasswordTokenPage initial />; }
export function PasswordResetPage() { return <PasswordTokenPage />; }

export function EmailVerificationPage() {
  const [{ token, username }] = useState(consumeFragmentData);
  const [status, setStatus] = useState<'busy' | 'success' | 'invalid' | 'transient'>(token ? 'busy' : 'invalid');
  const started = useRef(false);
  const verify = () => {
    if (!token) return;
    setStatus('busy');
    void confirmEmailVerification(token)
      .then(() => setStatus('success'))
      .catch((error) => setStatus(isInvalidTokenError(error) ? 'invalid' : 'transient'));
  };
  useEffect(() => {
    if (!token || started.current) return;
    started.current = true;
    verify();
    // Der Token bleibt nur im React-State; die URL wurde bereits bereinigt.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [token]);
  if (status === 'busy') return <Typography>E-Mail-Adresse wird bestätigt…</Typography>;
  if (status === 'success') return <Stack spacing={2}><Alert severity="success">E-Mail-Adresse wurde bestätigt.{username ? <> Sie können sich mit dem Benutzernamen <strong>{username}</strong> und Ihrem Passwort anmelden.</> : null}</Alert>{username && <Alert severity="info">Bewahren Sie Ihre Zugangsdaten sicher auf und geben Sie sie nicht weiter.</Alert>}<Button component={Link} to="/login" variant="contained">Zur Anmeldung</Button></Stack>;
  if (status === 'transient') return <Stack spacing={2}><Alert severity="error">Die Bestätigung konnte vorübergehend nicht abgeschlossen werden. Der Link bleibt in dieser Seite erhalten.</Alert><Button onClick={verify}>Erneut versuchen</Button></Stack>;
  return <Stack spacing={2}><Alert severity="error">Der Link ist ungültig, abgelaufen oder wurde bereits verwendet.</Alert><Button component={Link} to="/bestaetigung-anfordern">Neue Bestätigungs-E-Mail anfordern</Button></Stack>;
}
