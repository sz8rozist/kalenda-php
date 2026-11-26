/** Szolgáltatás (Java ServiceResponse). */
export interface Service {
  id: number
  name: string
  description: string | null
  duration_minutes: number
  price_huf: number | null
  deposit_type: string | null
  deposit_percentage: number | null
  color: string
  buffer_time_before: number
  buffer_time_after: number
  is_active: boolean
  is_group: boolean
  is_rental: boolean
  max_duration_minutes: number | null
  duration_step_minutes: number | null
  image_url: string | null
  appointments_count?: number
}

export interface ServiceAddon {
  id: number
  name: string
  description: string | null
  price_huf: number
  duration_minutes: number
  is_active: boolean
  service_ids: number[]
}

/** Munkatárs vagy (kind = resource) pálya / terem. */
export interface Staff {
  id: number
  name: string
  email: string | null
  phone: string | null
  bio: string | null
  color: string
  is_active: boolean
  kind: 'person' | 'resource'
  photo_url: string | null
  has_account: boolean
  service_ids: number[]
  appointments_count?: number
  upcoming_appointments_count?: number
}

export interface StaffHour {
  day_of_week: number
  start_at: string | null
  end_at: string | null
  is_day_off: boolean
}

export interface StaffRef {
  id: number
  name: string
}

export interface Leave {
  id: number
  staff: StaffRef | null
  date_from: string
  date_to: string
  reason: string | null
  affected_appointments_count: number
}

export interface LeaveRequest {
  id: number
  staff: StaffRef | null
  date_from: string
  date_to: string
  reason: string | null
  status: 'pending' | 'approved' | 'rejected' | 'cancelled'
  response_note: string | null
  decided_at: string | null
  created_at: string | null
}

export interface StaffBreak {
  id: number
  staff_id: number
  day_of_week: number
  start_at: string
  end_at: string
  label: string
}

export interface StaffBreaks {
  staff: StaffRef
  breaks: StaffBreak[]
}

/** Hétfőtől vasárnapig (az API-ban 0 = vasárnap). */
export const WEEK_ORDER = [1, 2, 3, 4, 5, 6, 0] as const
export const DAY_NAMES = ['Vasárnap', 'Hétfő', 'Kedd', 'Szerda', 'Csütörtök', 'Péntek', 'Szombat'] as const

export const PALETTE = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4'] as const

export function formatHuf(value: number | null): string {
  return value === null ? '–' : `${value.toLocaleString('hu-HU')} Ft`
}
