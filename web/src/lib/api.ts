/**
 * Vékony fetch-burkoló a Symfony API-hoz.
 * - cookie-s session (credentials: same-origin; fejlesztésben a Vite proxyzza a /api-t)
 * - 422 → ApiError a mezőhibákkal ({message, errors: {mező: [üzenet]}}) – mint a Java backendnél
 * - 401 → belépés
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

export async function api<T = unknown>(path: string, init: RequestInit & { json?: unknown } = {}): Promise<T> {
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  let body = init.body
  if (init.json !== undefined) {
    headers.set('Content-Type', 'application/json')
    body = JSON.stringify(init.json)
  }
  const res = await fetch(`/api/v1${path}`, { ...init, headers, body, credentials: 'same-origin' })
  if (res.status === 204) return undefined as T
  const data = await res.json().catch(() => null)
  if (!res.ok) {
    throw new ApiError(res.status, data?.message ?? res.statusText, data?.errors ?? {}, data)
  }
  return data as T
}
