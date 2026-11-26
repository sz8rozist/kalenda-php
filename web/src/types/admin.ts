import type { PageInfo } from './booking'

/** A platform-admin válaszai (a Java Admin*Response tükre, snake_case mezőkkel). */
export interface AdminDashboard {
  total_users: number
  total_businesses: number
  total_appointments: number
  active_subscriptions: number
  free_plan: number
  basic_plan: number
  professional_plan: number
  appointments_today: number
  appointments_this_month: number
}

export interface AdminBusiness {
  id: number
  name: string
  slug: string
  email: string | null
  city: string | null
  is_active: boolean
  owner: { id: number; name: string; email: string } | null
  plan: string
  appointments_count: number
  staff_count: number
  services_count: number
  created_at: string | null
}

export interface AdminAppointment {
  id: number
  starts_at: string
  status: string
  business: { id: number; name: string } | null
  customer: string | null
  service: string | null
  staff: string | null
  total_price_huf: number | null
}

export type FeedbackStatus = 'new' | 'in_progress' | 'resolved' | 'rejected'

export const FEEDBACK_STATUS_LABEL: Record<FeedbackStatus, string> = {
  new: 'Új',
  in_progress: 'Folyamatban',
  resolved: 'Megoldva',
  rejected: 'Elutasítva',
}

export interface Feedback {
  id: number
  user_id: number
  business_id: number | null
  type: 'bug' | 'feature'
  subject: string
  message: string
  page_url: string | null
  status: FeedbackStatus
  admin_response: string | null
  responded_at: string | null
  created_at: string | null
}

export interface AdminFeedback extends Feedback {
  user: { id: number; name: string; email: string } | null
  business: { id: number; name: string } | null
}

export interface Paged<T> {
  content: T[]
  page: PageInfo
}
