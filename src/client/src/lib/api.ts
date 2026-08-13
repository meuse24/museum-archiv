import { z } from 'zod';

const baseUrl = import.meta.env.BASE_URL.endsWith('/') ? import.meta.env.BASE_URL : `${import.meta.env.BASE_URL}/`;
const API_BASE = `${baseUrl}api/v1`;
const PATH_PARAM = '_path';

type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE' | 'HEAD' | 'OPTIONS';

export class ApiError extends Error {
  status: number;
  payload: unknown;

  constructor(message: string, status: number, payload: unknown) {
    super(message);
    this.status = status;
    this.payload = payload;
  }
}

let csrfToken: string | null = null;

/**
 * Baut eine URL mit PATH_INFO, damit Apache `/resource/index.php?_path=foo/bar` akzeptiert.
 */
export function buildApiUrl(path: string): string {
  const raw = path.startsWith('/') ? path.slice(1) : path;
  const [rawPath, rawQuery] = raw.split('?');
  const parts = rawPath.split('/').filter(Boolean);
  const resource = parts.shift();
  if (!resource) {
    return `${API_BASE}/${raw}`;
  }

  // Wenn explizit index.php im Pfad steckt, unverändert durchreichen
  if (resource === 'index.php' || rawPath.includes('index.php')) {
    return `${API_BASE}/${rawPath}${rawQuery ? `?${rawQuery}` : ''}`;
  }

  const search = new URLSearchParams(rawQuery || '');
  if (parts.length > 0) {
    search.set(PATH_PARAM, parts.join('/'));
  }

  const qs = search.toString();
  return `${API_BASE}/${resource}/index.php${qs ? `?${qs}` : ''}`;
}

const CsrfResponse = z.object({ csrf_token: z.string() });

async function fetchCsrfToken(): Promise<string> {
  const res = await fetch(buildApiUrl('/auth/csrf-token'), { credentials: 'include' });
  const text = await res.text();
  let token = '';
  try {
    const json = JSON.parse(text);
    const parsed = CsrfResponse.safeParse(json);
    token = parsed.success ? parsed.data.csrf_token : '';
  } catch {
    token = '';
  }
  if (!token) {
    throw new ApiError('csrf_token_missing', res.status, text);
  }
  csrfToken = token;
  return token;
}

async function ensureCsrf(): Promise<string> {
  if (csrfToken) return csrfToken;
  return fetchCsrfToken();
}

function methodNeedsCsrf(method: HttpMethod): boolean {
  return !['GET', 'HEAD', 'OPTIONS'].includes(method);
}

type ApiFetchOptions<T = unknown> = {
  method?: HttpMethod;
  headers?: Record<string, string>;
  body?: BodyInit | null;
  skipCsrf?: boolean;
  signal?: AbortSignal;
  schema?: z.ZodType<T>;
  timeoutMs?: number;
};

export async function apiFetch<T = unknown>(path: string, options: ApiFetchOptions<T> = {}): Promise<T> {
  const method: HttpMethod = (options.method || 'GET').toUpperCase() as HttpMethod;
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.headers || {}),
  };

  let body = options.body ?? null;

  // Automatisches CSRF
  if (methodNeedsCsrf(method) && !options.skipCsrf) {
    const token = await ensureCsrf();
    headers['X-CSRF-Token'] = token;
  }

  // JSON-Body automatisch serialisieren, falls ein Objekt übergeben wurde
  if (body && typeof body === 'object' && !(body instanceof FormData)) {
    headers['Content-Type'] = headers['Content-Type'] || 'application/json';
    if (headers['Content-Type'].includes('application/json')) {
      body = JSON.stringify(body);
    }
  }

  // Timeout + Signal kombinieren
  let combinedSignal: AbortSignal | undefined = options.signal;
  let timeoutId: ReturnType<typeof setTimeout> | undefined;
  let timeoutController: AbortController | undefined;
  let timeoutOccurred = false;

  if (options.timeoutMs) {
    timeoutController = new AbortController();

    // Kombiniere externe signal + timeout signal
    if (options.signal) {
      options.signal.addEventListener('abort', () => timeoutController!.abort());
    }

    combinedSignal = timeoutController.signal;
    timeoutId = setTimeout(() => {
      timeoutOccurred = true;
      timeoutController!.abort();
    }, options.timeoutMs);
  }

  try {
    const url = buildApiUrl(path);
    const res = await fetch(url, {
      method,
      headers,
      body,
      credentials: 'include',
      signal: combinedSignal,
      // Der Browser darf zwischenspeichern, muss den Stand aber immer gegen
      // den ETag pruefen. Ohne das liefert er eine noch "frische" Antwort aus
      // seinem Cache aus, ohne den Server zu fragen - ein umbenannter
      // Katalogwert bliebe dann bis zum Ablauf der alten Haltbarkeit
      // unsichtbar, und weder Strg+F5 noch ein Browser-Neustart helfen
      // dagegen, weil beide diesen Cache nicht fuer fetch() umgehen.
      cache: 'no-cache',
    });

    if (timeoutId) clearTimeout(timeoutId);

    // CSRF invalid -> Reset, damit nächster Call neu holt
    if (res.status === 403) {
      csrfToken = null;
    }

    const contentType = res.headers.get('content-type') || '';
    const isJson = contentType.includes('application/json');
    const payload = isJson ? await res.json().catch(() => null) : await res.text();

    if (!res.ok) {
      const message = isJson && payload && typeof payload === 'object' && 'error' in payload ? String(payload.error) : res.statusText;
      if (payload && typeof payload === 'object') {
        const debugPayload = payload as Record<string, unknown>;
        const detail = debugPayload.detail;
        const exception = debugPayload.exception;
        if (detail || exception) {
          console.error('API error detail', {
            path,
            status: res.status,
            message,
            detail,
            exception,
          });
        }
      }
      throw new ApiError(message || 'api_error', res.status, payload);
    }

    // 204 No Content
    if (res.status === 204) {
      return undefined as T;
    }

    if (options.schema) {
      const parsed = options.schema.safeParse(payload);
      if (!parsed.success) {
        throw new ApiError('schema_error', res.status, parsed.error);
      }
      return parsed.data as T;
    }

    return payload as T;
  } catch (error) {
    if (timeoutId) clearTimeout(timeoutId);

    // Unterscheide Timeout von anderem Abort: nur wenn timeoutOccurred flag gesetzt ist
    if (error instanceof Error && error.name === 'AbortError' && timeoutOccurred) {
      throw new ApiError(
        `Request-Timeout: ${path} dauerte länger als ${options.timeoutMs}ms`,
        408,
        { timeout: options.timeoutMs, path }
      );
    }

    throw error;
  }
}

export function resetCsrf() {
  csrfToken = null;
}

// Timeout-Konstanten
export const TIMEOUT_DEFAULT = 30000;   // 30 Sekunden
export const TIMEOUT_LONG = 60000;      // 60 Sekunden
export const TIMEOUT_UPLOAD = 120000;   // 120 Sekunden (2 Minuten)
