import type { StaffRef } from './offering'

export type AppointmentStatus = 'pending' | 'confirmed' | 'cancelled' | 'completed' | 'no_show'

export const STATUS_LABEL: Record<AppointmentStatus, string> = {
  pending: 'Függőben',
  confirmed: 'Megerősítve',
  cancelled: 'Lemondva',
  completed: 'Teljesítve',
  no_show: 'Nem jelent meg',
}

/** Foglalás a naptár-rácsban (a start / end helyi idő, időzóna nélkül). */
export interface CalendarAppointment {
  id: number
  title: string
  start: string
  end: string
  status: AppointmentStatus
  payment_status: string
  payment_amount_huf: number | null
  color: string
  service_id: number
  staff_id: number
  customer_name: string | null
}

export interface CalendarLeave {
  date_from: string
  date_to: string
  reason: string
  staff: StaffRef | null
}

export interface CalendarClosure {
  date_from: string
  date_to: string
  reason: string
}

export interface CalendarData {
  appointments: CalendarAppointment[]
  leaves: CalendarLeave[]
  closures: CalendarClosure[]
}

export interface Appointment {
  id: number
  starts_at: string
  ends_at: string
  status: AppointmentStatus
  notes: string | null
  total_price_huf: number | null
  addons_price_huf: number
  payment_status: string
  payment_amount_huf: number | null
  paid_at: string | null
  refunded_at: string | null
  refund_amount_huf: number | null
  customer_pass_id: number | null
  group_session_id: number | null
  service: { id: number; name: string; color: string; duration_minutes: number } | null
  staff: { id: number; name: string; color: string } | null
  customer: { id: number; name: string; email: string | null; phone: string | null } | null
  addons?: { name: string; price_huf: number; duration_minutes: number }[]
  created_at: string | null
}

export interface AppointmentDetail {
  appointment: Appointment
  payment: {
    total_huf: number
    paid_huf: number
    due_huf: number
    covered_by_pass: boolean
    deposit_type: string
    deposit_percentage: number | null
    has_register: boolean
    payments: { source: string; method: string; amount_huf: number; paid_at: string | null }[]
  }
  invoicing: { ready: boolean; remaining_huf: number; document_type: string; mode: string }
  manage_token: string
}

export interface Slot {
  time: string
  available: boolean
}

export interface CustomerOption {
  id: number
  name: string
  email: string | null
  phone: string | null
}

export interface PageInfo {
  size: number
  number: number
  totalElements: number
  totalPages: number
}

/** Csoportos alkalom a vállalkozói felületen. */
export interface GroupSession {
  id: number
  starts_at: string
  ends_at: string
  capacity: number
  booked: number
  places_left: number
  price_huf: number | null
  status: string
  notes: string | null
  service: { id: number; name: string; color: string; duration_minutes: number } | null
  staff: { id: number; name: string } | null
  attendees?: GroupAttendee[]
}

export interface GroupAttendee {
  appointment_id: number
  status: AppointmentStatus
  payment_status: string
  customer_id: number | null
  customer_name: string | null
  customer_email: string | null
  customer_phone: string | null
  notes: string | null
}
