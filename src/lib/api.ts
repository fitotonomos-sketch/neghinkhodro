/**
 * Minimal same-origin JSON client for the PHP API (/api/*).
 * Handles the session cookie and the CSRF token required for write requests.
 */

export class ApiError extends Error {
  status: number;

  constructor(message: string, status: number) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
  }
}

let csrfToken: string | null = null;

export function setCsrfToken(token: string | null | undefined) {
  if (typeof token === 'string' && token) {
    csrfToken = token;
  }
}

export async function getCsrfToken(force = false): Promise<string> {
  if (csrfToken && !force) return csrfToken;
  const response = await fetch('/api/public/csrf', {
    method: 'GET',
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
    cache: 'no-store',
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok || typeof data.token !== 'string') {
    throw new ApiError('دریافت توکن امنیتی ناموفق بود.', response.status || 0);
  }
  csrfToken = data.token;
  return csrfToken;
}

type RequestOptions = {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
  formData?: FormData;
  signal?: AbortSignal;
};

async function sendRequest<T>(path: string, options: RequestOptions, method: string, headers: Record<string, string>): Promise<T> {
  let body: BodyInit | undefined;
  if (options.formData) {
    body = options.formData;
  } else if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(options.body);
  }

  const response = await fetch(`/api${path}`, {
    method,
    credentials: 'same-origin',
    headers,
    body,
    signal: options.signal,
    cache: 'no-store',
  });

  const text = await response.text();
  let data: any = null;
  if (text) {
    try {
      data = JSON.parse(text);
    } catch {
      data = null;
    }
  }

  if (!response.ok) {
    const message = data?.error || `خطای سرور (${response.status})`;
    throw new ApiError(String(message), response.status);
  }

  return (data ?? {}) as T;
}

export async function apiRequest<T = any>(path: string, options: RequestOptions = {}): Promise<T> {
  const method = options.method || 'GET';
  const headers: Record<string, string> = { Accept: 'application/json' };

  if (method !== 'GET') {
    headers['X-CSRF-Token'] = await getCsrfToken();
  }

  try {
    return await sendRequest<T>(path, options, method, headers);
  } catch (error) {
    // Expired CSRF token (for example after the session was renewed): refresh once and retry.
    if (method !== 'GET' && error instanceof ApiError && error.status === 419) {
      headers['X-CSRF-Token'] = await getCsrfToken(true);
      return await sendRequest<T>(path, options, method, headers);
    }
    throw error;
  }
}
