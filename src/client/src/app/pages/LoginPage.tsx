import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, Box, Button, Stack, TextField, Typography } from '@mui/material';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link, useNavigate } from 'react-router-dom';
import { z } from 'zod';

import { useAuth } from '../auth/AuthContext';

const schema = z.object({
  username: z.string().min(1, 'Bitte Benutzer angeben'),
  password: z.string().min(1, 'Bitte Passwort angeben'),
});

type FormValues = z.infer<typeof schema>;

export function LoginPage() {
  const { user, login, logout, loading } = useAuth();
  const navigate = useNavigate();
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
    reset,
  } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: { username: '', password: '' },
  });

  const [error, setError] = useState<string | null>(null);

  const onSubmit = async (values: FormValues) => {
    setError(null);
    try {
      await login(values.username, values.password);
      reset({ username: values.username, password: '' });
      navigate('/exponate');
    } catch (e) {
      if (e instanceof Error) {
        setError(e.message || 'Login fehlgeschlagen');
      } else {
        setError('Login fehlgeschlagen');
      }
    }
  };

  return (
    <Stack spacing={2}>
      <Typography variant="h5">Login</Typography>
      <Typography variant="body2" color="text.secondary">
        Melden Sie sich mit Benutzername und Passwort an. Ihre Sitzung bleibt im Browser aktiv.
      </Typography>

      <Box
        component="form"
        onSubmit={handleSubmit(onSubmit)}
        sx={{
          display: 'grid',
          gap: 1.5,
          maxWidth: 360,
          '& .MuiInputLabel-root': { position: 'static', transform: 'none', marginBottom: 0.75 },
          '& .MuiOutlinedInput-root': { marginTop: 0 },
        }}
      >
        <TextField
          label="Benutzer"
          size="small"
          InputLabelProps={{ shrink: true }}
          {...register('username')}
          error={Boolean(errors.username)}
          helperText={errors.username?.message}
          autoComplete="username"
        />
        <TextField
          label="Passwort"
          type="password"
          size="small"
          InputLabelProps={{ shrink: true }}
          {...register('password')}
          error={Boolean(errors.password)}
          helperText={errors.password?.message}
          autoComplete="current-password"
        />
        <Button type="submit" disabled={isSubmitting}>
          {isSubmitting ? '...' : 'Login'}
        </Button>
        <Button component={Link} to="/passwort-vergessen" size="small">Passwort vergessen?</Button>
        <Button component={Link} to="/bestaetigung-anfordern" size="small">Konto noch nicht bestätigt?</Button>
        {user && (
          <Button variant="outlined" color="secondary" onClick={logout} disabled={loading || isSubmitting}>
            Logout
          </Button>
        )}
      </Box>

      {error && <Alert severity="error">{error}</Alert>}
      {user && (
        <Alert severity="success">
          Angemeldet als <strong>{user.username}</strong> ({user.role})
        </Alert>
      )}
    </Stack>
  );
}
