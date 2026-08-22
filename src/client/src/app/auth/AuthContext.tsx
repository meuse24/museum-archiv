/* eslint-disable react-refresh/only-export-components */
import { createContext, useContext, useEffect, useMemo, useRef, useState } from 'react';

import { apiFetch, resetCsrf, ApiError } from '../../lib/api';
import type { AuthUser } from '../api/types';
import { AuthUserSchema } from '../api/schemas';

type AuthContextValue = {
  user: AuthUser | null;
  loading: boolean;
  error: string | null;
  login: (username: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  refresh: () => Promise<void>;
};

const AuthContext = createContext<AuthContextValue | undefined>(undefined);

function readSessionUser(): AuthUser | null {
  const raw = sessionStorage.getItem('auth_user');
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw);
    if (parsed && typeof parsed === 'object') {
      return parsed as AuthUser;
    }
  } catch {
    return null;
  }
  return null;
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(readSessionUser());
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const initialRefreshStarted = useRef(false);

  useEffect(() => {
    if (user) {
      sessionStorage.setItem('auth_user', JSON.stringify(user));
    } else {
      sessionStorage.removeItem('auth_user');
    }
  }, [user]);

  const refresh = async () => {
    setError(null);
    try {
      const u = await apiFetch<AuthUser>('/auth/me', { schema: AuthUserSchema });
      setUser(u);
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        setUser(null);
        sessionStorage.removeItem('auth_user');
        return;
      }
      setError(e instanceof Error ? e.message : 'Auth Fehler');
    }
  };

  useEffect(() => {
    if (initialRefreshStarted.current) return;
    initialRefreshStarted.current = true;
    refresh().finally(() => setLoading(false));
  }, []);

  const login = async (username: string, password: string) => {
    setError(null);
    try {
      const u = await apiFetch<AuthUser>('/auth/login/', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ username, password }),
        schema: AuthUserSchema,
      });
      setUser(u);
    } catch (e) {
      resetCsrf();
      setUser(null);
      throw e;
    }
  };

  const logout = async () => {
    try {
      await apiFetch('/auth/logout/', { method: 'POST' });
    } catch {
      // ignore
    } finally {
      resetCsrf();
      setUser(null);
      sessionStorage.removeItem('auth_user');
    }
  };

  const value = useMemo<AuthContextValue>(
    () => ({ user, loading, error, login, logout, refresh }),
    [user, loading, error],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth must be used within AuthProvider');
  }
  return ctx;
}
