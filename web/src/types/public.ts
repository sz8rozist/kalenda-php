/** A nyilvános foglalási oldal adatai (GET /public/businesses/{slug}). */
export interface PublicBusiness {
  name: string
  slug: string
  description: string | null
  address: string | null
  city: string | null
  phone: string | null
  email: string | null
  timezone: string
  is_solo: boolean
  booking_url: string
  logo_url: string | null
  cover_url: string | null
  extra_info: string | null
  opening_hours: { day_of_week: number; closed: boolean; open_at: string | null; close_at: string | null }[]
  services: PublicService[]
  staff: PublicStaff[]
  addons_by_service: Record<string, PublicAddon[]>
  has_group_sessions: boolean
  has_rentals: boolean
  has_waitlist: boolean
  pass_types: PublicPassType[]
  has_campaigns: boolean
  has_passes: boolean
  payment_policy: { requires_payment: boolean; deposit_type: string; deposit_percentage: number | null; deposit_label: string | null; refund_policy_text: string }
  cancellation_policy: { deadline_hours: number; allow_reschedule: boolean }
}

export interface PublicService {
  id: number
  name: string
  description: string | null
  duration_minutes: number
  price_huf: number | null
  color: string
  requires_payment: boolean
  deposit_type: string
  deposit_percentage: number | null
  deposit_label: string | null
  image_url: string | null
}

export interface PublicStaff {
  id: number
  name: string
  bio: string | null
  color: string
  service_ids: number[]
  photo_url: string | null
}

export interface PublicAddon {
  service_id: number
  id: number
  name: string
  description: string | null
  price_huf: number
  duration_minutes: number
}

/** Az ügyfél saját foglalása (kezelő / lemondó link). */
export interface PublicAppointment {
  starts_at: string
  ends_at: string
  status: 'pending' | 'confirmed' | 'cancelled' | 'completed' | 'no_show'
  notes: string | null
  total_price_huf: number | null
  service: { id: number; name: string | null; duration_minutes: number | null }
  staff: { id: number; name: string | null }
  customer: { name: string | null; email: string | null }
  addons: { name: string; price_huf: number; duration_minutes: number }[]
  business: { name: string | null; slug: string | null; address: string | null; city: string | null; phone: string | null; email: string | null }
  payment: { required: boolean; status: string; amount_huf: number | null; refunded_at: string | null; refund_amount_huf: number | null }
  can_modify: boolean
  can_cancel: boolean
  policy: {
    deadline_hours: number
    deadline_at: string | null
    deadline_passed: boolean
    allow_reschedule: boolean
    eligible_for_refund: boolean
    refund_cutoff_hours: number
    refund_policy_text: string | null
  }
  kind: 'single' | 'group' | 'rental'
}

export interface PublicBooked {
  appointment: PublicAppointment
  manage_token: string
  requires_payment: boolean
  checkout_url: string | null
  payment_notice: string | null
}

export const PUBLIC_STATUS_LABEL: Record<PublicAppointment['status'], string> = {
  pending: 'Visszaigazolásra vár',
  confirmed: 'Megerősítve',
  cancelled: 'Lemondva',
  completed: 'Teljesítve',
  no_show: 'Nem jelent meg',
}

/** Nyilvános csoportos alkalom (GET /public/businesses/{slug}/group-sessions). */
export interface PublicGroupSession {
  id: number
  starts_at: string
  ends_at: string
  capacity: number
  places_left: number
  full: boolean
  price_huf: number | null
  requires_payment: boolean
  deposit_label: string | null
  notes: string | null
  service: { id: number; name: string; description: string | null; color: string; duration_minutes: number }
  staff_name: string | null
}

/** Bérelhető szolgáltatás a hozzá tartozó pályákkal / termekkel. */
export interface PublicRental {
  id: number
  name: string
  description: string | null
  color: string
  min_minutes: number
  max_minutes: number
  step_minutes: number
  price_per_hour_huf: number | null
  requires_payment: boolean
  deposit_label: string | null
  resources: { id: number; name: string; description: string | null; color: string; photo_url: string | null }[]
}

/** Online megvásárolható bérlet / ajándékutalvány konstrukció. */
export interface PublicPassType {
  id: number
  kind: 'pass' | 'voucher'
  name: string
  service_name: string | null
  sessions_count: number | null
  value_huf: number | null
  price_huf: number
  validity_days: number
}
