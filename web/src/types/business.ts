/** A GET /api/v1/businesses/{id} válasza (a Java BusinessDataResponse tükre, snake_case mezőkkel). */
export interface Business {
  id: number
  name: string
  slug: string
  description: string | null
  email: string
  phone: string | null
  address: string | null
  city: string | null
  timezone: string
  is_active: boolean
  is_solo: boolean
  group_sessions_enabled: boolean
  rentals_enabled: boolean
  document_type: string
  booking_url: string
  plan: string
  plan_features: Record<string, number | boolean>
  subscription: {
    plan: string
    status: string
    trial_ends_at: string | null
    trial_days_left: number | null
    locked: boolean
  }
  policy: {
    cancellation_deadline_hours: number
    allow_customer_reschedule: boolean
    no_show_threshold: number | null
    no_show_deposit_percentage: number
  }
  payments: {
    deposit_type: string
    deposit_percentage: number | null
    refund_cutoff_hours: number
    can_accept_online_payments: boolean
    stripe_connected: boolean
    online_payments_enabled: boolean
  }
  created_at: string | null
}

/** Nyitvatartás egy napja (0 = vasárnap … 6 = szombat). */
export interface BusinessHour {
  day_of_week: number
  open_at: string | null
  close_at: string | null
  is_closed: boolean
}

export interface Dashboard {
  counts: { appointments: number; appointments_today: number; confirmed_appointments: number; staff: number; services: number }
  today: unknown[]
  has_analytics: boolean
  has_inventory: boolean
  has_expenses: boolean
  is_solo: boolean
}

export const TIMEZONES = [
  { value: 'Europe/Budapest', label: 'Budapest (CET)' },
  { value: 'Europe/Prague', label: 'Prága' },
  { value: 'Europe/Vienna', label: 'Bécs' },
  { value: 'Europe/Zurich', label: 'Zürich' },
  { value: 'Europe/Berlin', label: 'Berlin' },
] as const
