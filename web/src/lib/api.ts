/**
 * Vékony fetch-burkoló a Symfony API-hoz.
 * - cookie-s session (credentials: same-origin; fejlesztésben a Vite proxyzza a /api és /sanctum útvonalakat)
 * - XSRF: az XSRF-TOKEN cookie értéke X-XSRF-TOKEN fejlécben megy a módosító kéréseknél; 419-re új cookie + egy újrapróbálás
 * - 422 → ApiError a mezőhibákkal ({message, errors: {mező: [üzenet]}}) – mint a Java backendnél
 * - 401 → a beállított kezelő (kilépett állapot)
 */
export class ApiError extends Error {
  status: number
  errors: Record<string, string[]>
  body: unknown

  constructor(status: number, message: string, errors: Record<string, string[]> = {}, body: unknown = null) {
    super(message)
    this.status = status
    this.errors = errors
    this.body = body
  }
}

type Init = Omit<RequestInit, 'body'> & { json?: unknown; body?: BodyInit | null; quiet401?: boolean }

let onUnauthenticated: (() => void) | null = null

/** A 401-es válaszok kezelője (az auth store állítja be). */
export function setUnauthenticatedHandler(handler: () => void) {
  onUnauthenticated = handler
}

function xsrfToken(): string {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return match?.[1] ? decodeURIComponent(match[1]) : ''
}

export async function refreshCsrfCookie(): Promise<void> {
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
}

export async function api<T = unknown>(path: string, init: Init = {}, retried = false): Promise<T> {
  const method = (init.method ?? 'GET').toUpperCase()
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')

  let body = init.body
  if (init.json !== undefined) {
    headers.set('Content-Type', 'application/json')
    body = JSON.stringify(init.json)
  }
  if (method !== 'GET' && method !== 'HEAD') {
    if (!xsrfToken()) await refreshCsrfCookie()
    headers.set('X-XSRF-TOKEN', xsrfToken())
  }

  const res = await fetch(`/api/v1${path}`, { ...init, method, headers, body, credentials: 'same-origin' })

  if (res.status === 419 && !retried) {
    await refreshCsrfCookie()
    return api<T>(path, init, true)
  }
  if (res.status === 204) return undefined as T

  const data = await res.json().catch(() => null)
  if (!res.ok) {
    if (res.status === 401 && !init.quiet401) onUnauthenticated?.()
    throw new ApiError(res.status, data?.message ?? res.statusText, data?.errors ?? {}, data)
  }
  return data as T
}
