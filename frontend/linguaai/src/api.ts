const TOKEN_KEY = 'token'

export const API_BASE = ((import.meta.env.VITE_API_URL as string | undefined) ?? '/api/v1').replace(/\/$/, '')

export class ApiError extends Error {
  status: number
  code: string
  details: Record<string, string[] | string>

  constructor(message: string, status: number, code = 'error', details: Record<string, string[] | string> = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.details = details
  }

  fieldErrors(): Record<string, string> {
    const out: Record<string, string> = {}
    for (const [field, value] of Object.entries(this.details)) {
      out[field] = Array.isArray(value) ? (value[0] ?? '') : String(value)
    }
    return out
  }
}

export function getToken(): string | null {
  try {
    return window.localStorage.getItem(TOKEN_KEY)
  } catch {
    return null
  }
}

export function saveToken(token: string | null): void {
  try {
    if (token) {
      window.localStorage.setItem(TOKEN_KEY, token)
    } else {
      window.localStorage.removeItem(TOKEN_KEY)
    }
  } catch {
    // Storage may be unavailable in private browsing contexts.
  }
}

type QueryValue = string | number | boolean | null | undefined

export interface ApiOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  form?: FormData
  query?: Record<string, QueryValue>
  auth?: boolean
  signal?: AbortSignal
}

export interface ApiResult<T> {
  data: T
  meta: Record<string, unknown>
  message?: string
}

export async function api<T>(path: string, options: ApiOptions = {}): Promise<ApiResult<T>> {
  const { method = 'GET', body, form, query, auth = true, signal } = options

  let url = `${API_BASE}${path.startsWith('/') ? path : `/${path}`}`
  if (query) {
    const params = new URLSearchParams()
    for (const [key, value] of Object.entries(query)) {
      if (value !== undefined && value !== null && value !== '') {
        params.set(key, String(value))
      }
    }
    const qs = params.toString()
    if (qs) {
      url += `?${qs}`
    }
  }

  const headers: Record<string, string> = { Accept: 'application/json' }
  const token = auth ? getToken() : null
  if (token) {
    headers.Authorization = `Bearer ${token}`
  }

  let fetchBody: BodyInit | undefined
  if (form) {
    fetchBody = form
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    fetchBody = JSON.stringify(body)
  }

  let response: Response
  try {
    response = await fetch(url, { method, headers, body: fetchBody, signal })
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') {
      throw error
    }
    throw new ApiError(
      'Unable to reach the server. Make sure the backend is running and try again.',
      0,
      'network_error',
    )
  }

  const text = await response.text()
  let payload: Record<string, unknown> | null = null
  if (text) {
    try {
      const parsed: unknown = JSON.parse(text)
      if (parsed && typeof parsed === 'object') {
        payload = parsed as Record<string, unknown>
      }
    } catch {
      payload = null
    }
  }

  if (!response.ok || payload?.success === false) {
    const error = (payload?.error ?? {}) as {
      code?: string
      message?: string
      details?: Record<string, string[] | string>
    }
    const message = error.message || `Request failed with status ${response.status}.`
    if (response.status === 401 && auth) {
      saveToken(null)
      window.dispatchEvent(new Event('lingua:unauthorized'))
    }
    throw new ApiError(message, response.status, error.code || 'http_error', error.details || {})
  }

  return {
    data: payload?.data as T,
    meta: (payload?.meta as Record<string, unknown> | undefined) ?? {},
    message: typeof payload?.message === 'string' ? payload.message : undefined,
  }
}

export function errorMessage(error: unknown, fallback = 'Something went wrong.'): string {
  if (error instanceof ApiError) {
    return error.message
  }
  if (error instanceof Error && error.message) {
    return error.message
  }
  return fallback
}
